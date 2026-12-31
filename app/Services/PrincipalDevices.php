<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use MaxMind\Db\Reader;

final class PrincipalDevices
{
    public const COOKIE = 'pk_principal_device';

    public const SESSION = 'principal_access';

    private const UNKNOWN_BROWSER = 'Autre navigateur';

    private const UNKNOWN_OS = 'Système inconnu';

    public static function ip(Request $request): string
    {
        $ip = config('admin.railway_edge') ? $request->header('X-Real-IP') : null;

        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : (string) $request->ip();
    }

    public static function country(string $ip): ?string
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }
        try {
            $reader = new Reader(resource_path('geo/country.mmdb'));
            $row = $reader->get($ip);
            $country = $row['country']['iso_code'] ?? $row['country_code'] ?? null;

            return is_string($country) && preg_match('/^[A-Z]{2}$/D', $country) ? $country : null;
        } catch (\Throwable) {
            return null;
        } finally {
            if (isset($reader)) {
                $reader->close();
            }
        }
    }

    public static function context(Request $request): array
    {
        $ip = self::ip($request);
        $bytes = inet_pton($ip);
        $network = match (strlen((string) $bytes)) {
            4 => inet_ntop(substr($bytes, 0, 3)."\0").'/24',
            16 => inet_ntop(substr($bytes, 0, 6).str_repeat("\0", 10)).'/48',
            default => 'Indéterminé',
        };

        return ['browser' => self::browser($request), 'network' => $network, 'country' => self::country($ip)];
    }

    private static function browser(Request $request): string
    {
        $ua = substr((string) $request->userAgent(), 0, 500);
        $platform = match (true) {
            str_contains($ua, 'Android') => 'Android',
            preg_match('/iPhone|iPad|iPod/', $ua) === 1 => 'iOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Macintosh') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => self::UNKNOWN_OS,
        };
        $browser = match (true) {
            str_contains($ua, 'Edg') => 'Edge',
            str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($ua, 'OPR/') => 'Opera',
            preg_match('/Firefox|FxiOS/', $ua) === 1 => 'Firefox',
            preg_match('/Chrome|CriOS/', $ua) === 1 => 'Chrome',
            str_contains($ua, 'Safari') => 'Safari',
            default => self::UNKNOWN_BROWSER,
        };

        return $browser.' · '.$platform;
    }

    private static function find(User $actor, Request $request): ?object
    {
        $token = (string) $request->cookie(self::COOKIE);

        return $token ? DB::table('principal_devices')->where('user_id', $actor->id)
            ->where('fingerprint', hash('sha256', $token))->lockForUpdate()->first() : null;
    }

    public static function inspect(User $actor, Request $request): PrincipalDeviceCheck
    {
        $ip = self::ip($request);
        $info = self::context($request);

        return new PrincipalDeviceCheck(
            self::find($actor, $request),
            $info,
            hash_hmac('sha256', $ip, config('app.key')),
            filter_var($ip, FILTER_VALIDATE_IP) && (! config('admin.railway_edge') || $request->header('X-Real-IP') === $ip),
            ! str_starts_with($info['browser'], self::UNKNOWN_BROWSER) && ! str_ends_with($info['browser'], self::UNKNOWN_OS),
        );
    }

    public static function open(
        User $actor, Request $request, string $method, bool $trust, int $generation,
        bool $setup = false, ?string $warning = null, ?string $reason = null, ?PrincipalDeviceCheck $check = null,
    ): void
    {
        $now = now('UTC');
        $check ??= self::inspect($actor, $request);
        $device = $check->device;
        $info = $check->context;
        $reasons = $check->alertReasons();
        $trusted = $check->challengeReason() === null;
        if ($method === 'recovery') {
            $trusted = false;
            $trust = false;
            $reason = 'recovery';
        }
        $deviceId = $device->id ?? (string) Str::uuid();
        $token = Str::random(64);
        $data = $info + ['ip_hash' => $check->ipHash, 'updated_at' => $now, 'fingerprint' => hash('sha256', $token),
            'trusted_until' => $trust ? $now->copy()->addDays(30) : ($trusted ? $device->trusted_until : null)];
        if ($device) {
            DB::table('principal_sessions')->where('device_id', $deviceId)->whereNull('closed_at')->update(['closed_at' => $now]);
            DB::table('principal_devices')->where('id', $deviceId)->update($data);
        } else {
            DB::table('principal_devices')->insert($data + ['id' => $deviceId, 'user_id' => $actor->id, 'created_at' => $now]);
        }
        self::issueCookie($request, $token);
        $session = (string) Str::uuid();
        DB::table('principal_sessions')->insert($info + [
            'id' => $session, 'device_id' => $deviceId, 'method' => $method, 'user_id' => $actor->id,
            'verification_reason' => $setup ? 'setup' : $reason,
            'started_at' => $now, 'last_seen_at' => $now,
        ]);
        if (! $device) {
            $request->attributes->set(TrafficIncidentJournal::DEVICE, true);
        }
        $request->session()->put(self::SESSION, ['id' => $session, 'generation' => $generation]);
        if ($reason === 'failures') {
            $reasons[] = 'Échecs de vérification récents';
        }
        if ($reasons || $method === 'recovery') {
            $event = $setup ? 'factor' : ($reason === 'ip_changed' ? 'recognized_ip' : 'login');
            PrincipalNotices::record($actor, $event, $info + ['method' => $method, 'reasons' => $reasons]);
            PrincipalNotices::combine($actor, $warning, $request, $info['browser']);
        }
    }

    private static function issueCookie(Request $request, string $token): void
    {
        Cookie::queue(cookie(self::COOKIE, $token, 60 * 24 * 30, '/', null, app()->isProduction() || $request->isSecure(), true, false, 'lax'));
    }

    /** After fresh verification in settings, never promote a previously issued token. */
    public static function trustCurrent(User $actor, Request $request, string $deviceId): void
    {
        $check = self::inspect($actor, $request);
        abort_unless($check->device?->id === $deviceId, 403);
        $token = Str::random(64);
        $now = now('UTC');
        DB::table('principal_devices')->where('user_id', $actor->id)->where('id', $deviceId)
            ->update($check->context + [
                'fingerprint' => hash('sha256', $token), 'ip_hash' => $check->ipHash,
                'trusted_until' => $now->copy()->addDays(30), 'updated_at' => $now,
            ]);
        self::issueCookie($request, $token);
    }

    public static function valid(Request $request, User $actor): bool
    {
        $access = $request->session()->get(self::SESSION);
        if (! $access) {
            return false;
        }
        $session = DB::table('principal_sessions as s')->join('principal_factors as f', 'f.user_id', '=', 's.user_id')
            ->join('principal_devices as d', 'd.id', '=', 's.device_id')->whereColumn('d.user_id', 's.user_id')
            ->where('s.user_id', $actor->id)->where('s.id', $access['id'])->whereNull('s.closed_at')
            ->where('f.generation', $access['generation'])
            ->where('f.reset_required', false)->where('s.last_seen_at', '>', now('UTC')->subSeconds(SessionInactivity::TIMEOUT_SECONDS))
            ->first(['s.last_seen_at', 's.browser', 'd.fingerprint']);
        // The session cookie alone cannot restore access on another browser.
        if ($session && (! hash_equals($session->fingerprint, hash('sha256', (string) $request->cookie(self::COOKIE)))
                || $session->browser !== self::browser($request))) {
            self::close($actor, $access['id']);
            PrincipalNotices::warn($actor, 'session');

            return false;
        }
        if ($session && $session->last_seen_at < now('UTC')->subMinute()->toDateTimeString()) {
            DB::table('principal_sessions')->where('id', $access['id'])->update(['last_seen_at' => now('UTC')]);
        }

        return (bool) $session;
    }

    public static function close(User $actor, string $id): void
    {
        DB::table('principal_sessions')->where('user_id', $actor->id)->where('id', $id)
            ->whereNull('closed_at')->update(['closed_at' => now('UTC')]);
    }

    public static function revokeAll(User $actor, bool $reset = false): void
    {
        if ($reset) {
            DB::table('principal_passkeys')->where('user_id', $actor->id)->delete();
        }
        DB::table('principal_factors')->where('user_id', $actor->id)
            ->increment('generation', 1, ['reset_required' => $reset]);
        DB::table('principal_devices')->where('user_id', $actor->id)->delete();
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $actor->id)->delete();
        }
    }
}
