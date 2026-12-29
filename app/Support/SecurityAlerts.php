<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Rebuild the most recent incident of each kind from the 48-hour security log. */
final class SecurityAlerts
{
    public const LIMITS = [
        'account' => [5, 'Refus répétés sur un compte'],
        'refusals' => [10, 'Nombre élevé de refus de connexion'],
        'google' => [3, 'Erreurs techniques Google répétées'],
        'mismatch' => [3, 'Retours Google incohérents'],
        'expired' => [5, 'Sessions Google perdues à répétition'],
        'sms' => [5, 'Codes de vérification refusés à répétition'],
    ];

    public static function recent(CarbonInterface $now, ?int $accountId = null, ?CarbonInterface $since = null): array
    {
        // Include credential submissions regardless of the declared browser.
        // Ordinary crawling and cancelled consent never trigger an incident.
        // A scheduled check must see the ten minutes preceding its checkpoint.
        $start = $since ? $since->copy()->subMinutes(10) : $now->copy()->subHours(48);
        $rows = DB::table('account_security_events')
            ->whereBetween('occurred_at', [$start, $now])
            ->when($accountId, fn ($query) => $query->where('user_id', $accountId))
            ->whereIn('action', ['login', 'sms_check'])
            ->whereIn('outcome', ['invalid', 'limited', 'state_mismatch', 'expired', 'failed', 'provider_error', 'missing_email'])
            ->select('occurred_at', 'action', 'method', 'outcome', 'user_id', 'agent_key')
            ->orderBy('occurred_at')->orderBy('id')->cursor();

        $alerts = self::detect($rows, $accountId, $since);
        if (! $accountId && ($surge = RobotSurge::latest($now, $since))) {
            $alerts[RobotSurge::KIND] = $surge;
            return collect($alerts)->sortByDesc('time')->all();
        }

        return $alerts;
    }

    /** Evaluate one chronological stream at a time so test events cannot affect real incidents. */
    public static function detect(iterable $rows, ?int $accountId = null, ?CarbonInterface $since = null): array
    {
        $windows = $alerts = [];
        foreach ($rows as $event) {
            $types = match (true) {
                $event->action === 'sms_check' && in_array($event->outcome, ['invalid', 'limited'], true) => ['sms'],
                $event->action !== 'login' => [],
                in_array($event->outcome, ['invalid', 'limited'], true) => $event->user_id ? ['account', 'refusals'] : ['refusals'],
                $event->method !== 'google' => [],
                $event->outcome === 'state_mismatch' => ['mismatch'],
                $event->outcome === 'expired' => ['expired'],
                default => ['google'],
            };
            $time = strtotime($event->occurred_at.' UTC');
            foreach ($types as $type) {
                [$limit, $title] = self::LIMITS[$type];
                $owner = $type === 'account' ? $event->user_id : $accountId;
                $key = $type.':'.$owner;
                $windows[$key][] = $time;
                if (count($windows[$key]) > $limit) {
                    array_shift($windows[$key]);
                }
                if (count($windows[$key]) === $limit && $time - $windows[$key][0] <= 600
                    && (! $since || $time >= $since->getTimestamp())) {
                    $alerts[$type] = [
                        'title' => $title, 'limit' => $limit, 'time' => $time, 'account' => $owner,
                        'agent' => $event->agent_key,
                        'action' => $type === 'sms' ? 'sms_check' : 'login',
                        'method' => $event->method === 'google' && ! in_array($type, ['account', 'refusals'], true) ? 'google' : null,
                    ];
                }
            }
        }
        return collect($alerts)->sortByDesc('time')->all();
    }

    public static function badge(): int
    {
        try {
            return Cache::remember('admin.security.alert-count', 30, fn () => count(self::recent(now('UTC'))));
        } catch (\Throwable $e) {
            report($e);
            return 0;
        }
    }
}
