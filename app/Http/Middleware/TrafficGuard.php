<?php

namespace App\Http\Middleware;

use App\Services\TrafficIncidentJournal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fast per-instance limits before cookies, sessions and routing. Fixed number of
 * short-lived buckets so hostile paths / addresses cannot fill the database.
 */
final class TrafficGuard
{
    private const WINDOW = 30;

    public const LIMITS = ['all' => 240, 'auth_write' => 30, 'login_read' => 40, 'probe' => 8];

    public static function marker(): string
    {
        return storage_path('framework/cache/traffic-peak');
    }

    public static function networkKey(Request $request): string
    {
        // Only Railway's edge can supply the client IP here. Ignore arbitrary forwarded chains.
        $ip = config('admin.railway_edge') ? $request->header('X-Real-IP') : null;
        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            $ip = (string) $request->server('REMOTE_ADDR');
        }
        $bytes = filter_var($ip, FILTER_VALIDATE_IP) ? inet_pton($ip) : '';
        return hash_hmac('sha256', substr($bytes, 0, 8), config('app.key'));
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('admin.guard_traffic', app()->isProduction()) || $request->is('up')) {
            return $next($request);
        }

        $key = self::networkKey($request);
        // The same limits apply even if a client changes its declared name on each request.
        $type = match (true) {
            (bool) preg_match('~(?:^|/)(?:\.git|\.env(?:\.[^/]*)?|wp-login\.php|xmlrpc\.php|wp-admin|phpmyadmin)(?:/|$)~i', $request->decodedPath()) => 'probe',
            $request->isMethodSafe() && $request->is('login', 'register', 'auth/google', 'auth/google/callback') => 'login_read',
            ! $request->isMethodSafe() && $request->is('login', 'register', 'password/*', 'securite/verification', 'securite/cle/*', 'verification/*') => 'auth_write',
            default => 'all',
        };
        $now = now()->timestamp;
        $retry = self::WINDOW - $now % self::WINDOW;
        $denial = $this->denial($key, $type, $now, $retry);
        if ($denial !== null) {
            $headers = ['Retry-After' => $retry, 'Cache-Control' => 'no-store'];
            $message = 'Trop de requêtes. Réessayez dans '.$retry.' s.';

            $response = $request->expectsJson()
                ? response()->json(['message' => $message], 429, $headers)
                : response($message, 429, $headers);
        } else {
            $response = $type === 'probe' ? response('', 404) : $next($request);
        }

        try {
            TrafficIncidentJournal::observe($request, $response, $key, $type, $denial);
        } catch (\Throwable) {
            // A local monitoring failure must never change the response or disable a limit.
        }

        return $response;
    }

    private function denial(string $key, string $type, int $now, int &$retry): ?string
    {
        $path = storage_path('framework/cache/traffic-'.substr($key, 0, 2));
        $handle = @fopen($path, 'c+');
        if (! $handle) {
            // The shared account and route limits still apply when local storage is unavailable.
            return null;
        }
        try {
            if (! flock($handle, LOCK_EX)) {
                return null;
            }
            $window = intdiv($now, self::WINDOW);
            $data = json_decode(stream_get_contents($handle, 65536), true);
            $counts = ($data[0] ?? null) === $window ? $data[1] : [];
            // Only repeatedly requested, nonexistent technical paths can incur
            // an extended limit. Never extend it to login, payments or ordinary pages.
            $strikes = $data[2] ?? [];
            if (($data[0] ?? null) !== $window) {
                $strikes = array_filter($strikes, static fn ($v) => $v[0] > $now - 1800);
            }
            if ($type === 'probe' && ($strikes[$key][2] ?? 0) > $now) {
                $retry = $strikes[$key][2] - $now;

                return 'extended';
            }
            if (! isset($counts[$key]) && count($counts) >= 256) {
                return 'all';
            }
            $values = array_pad($counts[$key] ?? [], count(self::LIMITS), 0);
            $index = array_search($type, array_keys(self::LIMITS), true);
            if ($values[0] >= self::LIMITS['all'] * 2 || $values[$index] >= self::LIMITS[$type] * 2) {
                return $values[0] >= self::LIMITS['all'] * 2 ? 'all' : $type;
            }
            // Only a fixed set of aggregate markers. No database or outbound calls under load.
            foreach (array_unique([0, $index]) as $slot) {
                $kind = array_keys(self::LIMITS)[$slot];
                $limit = self::LIMITS[$kind];
                $count = ++$values[$slot];
                if ($count === $limit + 1) {
                    @touch(self::marker().'-'.$kind, $now);
                }
                if ($count === $limit * 2) {
                    @touch(self::marker(), $now);
                }
            }
            if ($type === 'probe' && $values[$index] === self::LIMITS['probe'] + 1
                && (isset($strikes[$key]) || count($strikes) < 256)) {
                $level = min(3, ($strikes[$key][1] ?? 0) + 1);
                $retry = [1 => $retry, 2 => 120, 3 => 600][$level];
                $strikes[$key] = [$now, $level, $level > 1 ? $now + $retry : 0];
            }
            $counts[$key] = $values;
            rewind($handle);
            ftruncate($handle, 0);
            fwrite($handle, json_encode([$window, $counts, $strikes]));
            fflush($handle);

            return $values[0] > self::LIMITS['all'] ? 'all' : ($values[$index] > self::LIMITS[$type] ? $type : null);
        } finally {
            fclose($handle);
        }
    }
}
