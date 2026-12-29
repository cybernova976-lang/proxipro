<?php

namespace App\Services;

use App\Http\Middleware\TrafficGuard;
use App\Models\User;
use App\Support\RobotSurge;
use App\Support\SecurityAlerts;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Minute-based security notifications, independent of login sessions and page views. */
final class SecurityAlertDelivery
{
    public const SMS_LIMIT = 5;
    public const RESERVED = 2;
    public const COOLDOWN_MINUTES = 30;

    /** One rolling window for both queues, including uncertain hand-offs and legacy records. */
    public static function smsWindow(int $userId): array
    {
        $times = collect();
        $since = now('UTC')->subDay();
        foreach (['security_alert_deliveries', 'principal_notices'] as $table) {
            $times = $times->concat(DB::table($table)->where('user_id', $userId)
                ->whereIn('sms_status', ['sending', 'sent', 'failed', 'uncertain'])
                ->whereRaw('COALESCE(sms_attempted_at, created_at) > ?', [$since])
                ->selectRaw('COALESCE(sms_attempted_at, created_at) AS attempted')->get()->pluck('attempted'));
        }

        return [
            'used' => $times->count(),
            'next' => $times->isEmpty() ? null : Carbon::parse($times->min(), 'UTC')->addDay(),
        ];
    }

    public static function smsUsed(int $userId): int
    {
        return self::smsWindow($userId)['used'];
    }

    public static function smsHold(int $userId, ?string $event = null): ?string
    {
        $limit = match ($event) {
            'login', 'blocked', 'disabled', 'password' => self::SMS_LIMIT,
            'password_seen', 'attempt', 'session', 'disable_request' => self::SMS_LIMIT - 1,
            default => self::SMS_LIMIT - self::RESERVED,
        };
        $used = self::smsUsed($userId);

        return $used >= self::SMS_LIMIT ? 'quota' : ($used >= $limit ? 'reserved' : null);
    }

    public static function run(): void
    {
        // Shared by Railway replicas, manual invocations and scheduler restarts.
        Cache::store('database')->lock('security-alerts:dispatch', 240)->get(function () {
            $now = now('UTC');
            DB::table('security_alert_deliveries')->whereRaw('COALESCE(sms_attempted_at, created_at) < ?', [$now->copy()->subHours(48)])->delete();
            $email = config('admin.principal_admin.email');
            $actor = $email ? User::where('email', $email)->first() : null;
            if (! SecurityAlertContacts::eligible($actor)) {
                return;
            }
            $peak = TrafficGuard::marker();
            // Fold bursts by category and minute. A restarted worker cannot replay an incident.
            foreach (TrafficGuard::LIMITS as $kind => $limit) {
                $path = $peak.'-'.$kind;
                clearstatcache(true, $path);
                $time = @filemtime($path);
                if ($time && $time > $now->timestamp - 180 && $time <= $now->timestamp) {
                    DB::table('account_security_events')->insertOrIgnore([
                        'agent_key' => 'traffic', 'action' => 'traffic_limit', 'method' => $kind,
                        'visit_bucket' => 'limit:'.$kind.':'.intdiv($time, 60), 'outcome' => 'limited',
                        'occurred_at' => Carbon::createFromTimestamp($time, 'UTC'),
                    ]);
                }
            }
            clearstatcache(true, $peak);
            if (is_file($peak) && @filemtime($peak) > $now->timestamp - 180
                && Cache::store('database')->add('security-alerts:traffic-peak', true, 1800)) {
                PrincipalNotices::record($actor, 'attack');
            }
            self::collect($actor, $now);
            $items = DB::table('security_alert_deliveries')->where('user_id', $actor->id)
                ->where('due_at', '<=', $now)->orderBy('due_at')->limit(4)->get();
            foreach ($items as $item) {
                self::deliver($item);
            }
            PrincipalNotices::drain($actor);
        });
    }

    private static function collect(User $actor, Carbon $now): void
    {
        DB::transaction(function () use ($actor, $now) {
            DB::table('security_alert_preferences')->insertOrIgnore(['user_id' => $actor->id]);
            $settings = DB::table('security_alert_preferences')->where('user_id', $actor->id);
            $row = $settings->lockForUpdate()->first();
            // Overlap one minute to cover late commits. Never replay the old journal on activation.
            $since = $row->checked_at
                ? Carbon::parse($row->checked_at, 'UTC')->subMinute()->max($now->copy()->subHours(48))
                : $now->copy()->subMinutes(10);
            $alerts = SecurityAlerts::recent($now, null, $since);
            if ($alerts) {
                // Compare the incident time, not the next scheduler run. A paused
                // worker must not replay activity already covered by an earlier digest.
                $lookback = isset($alerts[RobotSurge::KIND]) ? RobotSurge::COOLDOWN_MINUTES : self::COOLDOWN_MINUTES;
                $recent = DB::table('security_alert_deliveries')->where('user_id', $actor->id)
                    ->where('created_at', '>=', $since->copy()->subMinutes($lookback))
                    ->get(['kinds', 'created_at']);
                foreach ($recent as $previous) {
                    foreach (json_decode($previous->kinds, true, flags: JSON_THROW_ON_ERROR) as $kind) {
                        $delay = $kind === RobotSurge::KIND ? RobotSurge::COOLDOWN_MINUTES : self::COOLDOWN_MINUTES;
                        $until = Carbon::parse($previous->created_at, 'UTC')->addMinutes($delay)->timestamp;
                        if (isset($alerts[$kind]) && $alerts[$kind]['time'] < $until) {
                            unset($alerts[$kind]);
                        }
                    }
                }
            }
            if (! $alerts) {
                $alerts = SecurityAlertSimulation::next($actor, $now, $since);
            }
            if ($alerts) {
                // Crawling alone never consumes SMS credits or the account-security quota.
                $sms = array_keys($alerts) !== [RobotSurge::KIND] && in_array($row->mode, ['both', 'sms'], true)
                    && SecurityAlertContacts::verified($actor, $row);
                DB::table('security_alert_deliveries')->insert([
                    'user_id' => $actor->id, 'kinds' => json_encode(array_keys($alerts), JSON_THROW_ON_ERROR),
                    'push_status' => isset($alerts[SecurityAlertSimulation::KIND]) ? 'off' : SecurityPush::initialStatus($actor->id),
                    'occurred_at' => Carbon::createFromTimestamp(max(array_column($alerts, 'time')), 'UTC'),
                    'phone_ref' => $sms ? $row->phone_ref : null,
                    'sms_status' => $sms ? 'pending' : 'off',
                    'mail_status' => $sms && $row->mode === 'sms' && ! isset($alerts[RobotSurge::KIND]) ? 'standby' : 'pending',
                    'created_at' => $now, 'updated_at' => $now, 'due_at' => $now,
                ]);
            }
            $settings->update(['checked_at' => $now]);
        });
    }

    private static function deliver(object $item): void
    {
        $actor = User::find($item->user_id);
        $delivery = DB::table('security_alert_deliveries')->where('id', $item->id);
        $now = now('UTC');
        if (! SecurityAlertContacts::eligible($actor)) {
            $delivery->update(['due_at' => null, 'mail_status' => 'cancelled', 'updated_at' => $now]);
            return;
        }

        $kinds = json_decode($item->kinds, true, flags: JSON_THROW_ON_ERROR);
        // A crash after hand-off can leave an unknown result. Do not send a second paid SMS.
        if ($item->sms_status === 'sending') {
            $item->sms_status = 'uncertain';
        } elseif ($item->sms_status === 'pending') {
            $row = DB::table('security_alert_preferences')->where('user_id', $actor->id)->first();
            if (! SmsSender::enabled() || ! SecurityAlertContacts::verified($actor, $row)
                || $row->mode === 'mail' || $row->phone_ref !== $item->phone_ref) {
                $item->sms_status = 'off';
            } elseif ($hold = self::smsHold($actor->id)) {
                $item->sms_status = $hold;
            } else {
                $delivery->update(['sms_status' => 'sending', 'sms_attempted_at' => $now, 'updated_at' => $now]);
                try {
                    app(SmsSender::class)->send(SecurityAlertContacts::phone($actor), self::sms($kinds, $item->occurred_at));
                    $item->sms_status = 'sent';
                } catch (Throwable) {
                    $item->sms_status = 'failed';
                }
            }
        }
        if ($item->mail_status === 'standby') {
            $item->mail_status = $item->sms_status === 'sent' ? 'off' : 'pending';
        }
        $delivery->update(['sms_status' => $item->sms_status, 'mail_status' => $item->mail_status, 'updated_at' => $now]);

        $due = null;
        if ($item->mail_status === 'sending') {
            $item->mail_status = 'uncertain';
        } elseif ($item->mail_status === 'pending') {
            $delivery->update(['mail_status' => 'sending', 'mail_attempts' => ++$item->mail_attempts]);
            try {
                SecurityAlertContacts::sendMail($actor, $kinds, $item->occurred_at);
                $item->mail_status = 'sent';
            } catch (Throwable) {
                // Never log provider responses, e-mail addresses, numbers or message contents.
                if ($item->mail_attempts < 3) {
                    $due = $now->copy()->addMinutes($item->mail_attempts === 1 ? 2 : 10);
                } else {
                    $item->mail_status = 'failed';
                }
            }
        }
        $delivery->update(['mail_status' => $item->mail_status, 'due_at' => $due, 'updated_at' => now('UTC')]);
    }

    private static function sms(array $kinds, string $at): string
    {
        $kinds = array_values(array_diff($kinds, [RobotSurge::KIND]));
        if ($kinds === [SecurityAlertSimulation::KIND]) {
            return 'Prokejem - TEST AUTOMATIQUE. 5 refus de connexion simules sur un compte de test. Aucun incident reel. Aucune action requise.';
        }
        $reason = count($kinds) > 1 ? 'Plusieurs alertes de connexion' : match ($kinds[0]) {
            'account' => 'Refus repetes sur un compte',
            'refusals' => 'Nombre eleve de refus de connexion',
            'sms' => 'Refus repetes de codes SMS',
            default => 'Incidents de connexion Google',
        };
        $time = Carbon::parse($at, 'UTC')->timezone('Indian/Mayotte')->format('d/m H:i');

        return "Prokejem - Securite. $reason le $time (Mayotte). Consultez Activite et securite dans votre administration.";
    }
}
