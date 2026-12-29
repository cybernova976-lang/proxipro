<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

final class CloudflareIncidentJournal
{
    private const LIMIT = 500;

    public const SERVICES = [
        'custom' => 'Règle personnalisée', 'managed' => 'Pare-feu géré',
        'rate' => 'Limitation de trafic', 'bot' => 'Protection contre les robots',
        'ddos' => 'Protection DDoS', 'other' => 'Protection Cloudflare',
    ];

    public const AREAS = [
        'admin' => 'Administration', 'auth' => 'Connexion et inscription',
        'config' => 'Adresses techniques', 'tools' => 'Prokejem Outils',
        'site' => 'Autres pages du site',
    ];

    // Keep requests separate from Laravel traffic. A challenge is not an attack
    // and a successful challenge may be followed by an application request.
    private const QUERY = <<<'GRAPHQL'
        query SecurityJournal($zone: string, $filter: FirewallEventsAdaptiveFilter_InputObject) {
          viewer {
            zones(filter: {zoneTag: $zone}) {
              firewallEventsAdaptive(filter: $filter, limit: 500, orderBy: [datetime_DESC]) {
                datetime rayName action source ruleId clientRequestHTTPHost clientRequestPath
              }
            }
          }
        }
        GRAPHQL;

    public static function configured(): bool
    {
        return filled(config('services.cloudflare_security.token'))
            && preg_match('/^[a-f0-9]{32}$/iD', (string) config('services.cloudflare_security.zone')) === 1;
    }

    /**
     * Keep all rule signals available for review. Charge a block to its first signal
     * only, even when two services report it on opposite sides of an hour boundary.
     * Distinct submissions in the same second each have their own request key.
     */
    public static function readings(CarbonInterface $end, bool $blocksOnly = false): Builder
    {
        $signals = DB::table('security_cloudflare_events')
            ->where('occurred_at', '>=', $end->toImmutable()->subWeek())
            ->where('occurred_at', '<', $end)
            ->when($blocksOnly, fn ($query) => $query->where('action', 'block'))
            ->select('id', 'occurred_at', 'action', 'area', 'service', 'reviewed_at')
            ->selectRaw("CASE WHEN action = 'block' AND request_key IS NULL THEN 1 ELSE 0 END AS legacy,
                CASE WHEN ROW_NUMBER() OVER (PARTITION BY COALESCE(request_key, fingerprint)
                    ORDER BY occurred_at, id) = 1 THEN 1 ELSE 0 END AS credited");

        return DB::query()->fromSub($signals, 'signals');
    }

    public function sync(bool $refreshDay = false): string
    {
        $now = now('UTC')->startOfSecond();
        $cutoff = $now->copy()->subDays(7);
        DB::table('security_cloudflare_events')->where('occurred_at', '<', $cutoff)->delete();
        if (! self::configured()) {
            return 'unconfigured';
        }

        $state = DB::table('security_cloudflare_sync')->find(1);
        $this->record(['attempted_at' => $now]);
        // Read closed intervals only. Overlap allows for late analytics events.
        $end = $now->copy()->subMinutes(2);
        $start = $state?->through
            ? Carbon::parse($state->through, 'UTC')->subMinutes(15)->max($cutoff)
            : $cutoff;
        if ($refreshDay) {
            $start = $start->min($now->copy()->subDay());
        }
        $partial = false;
        // First run and recovery are bounded to seven requests, newest first.
        for ($to = $end->copy(); $to->gt($start); $to = $from) {
            $from = $to->copy()->subDay()->max($start);
            try {
                $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(9)
                    ->withToken(config('services.cloudflare_security.token'))
                    ->post('https://api.cloudflare.com/client/v4/graphql', [
                        'query' => self::QUERY,
                        'variables' => [
                            'zone' => config('services.cloudflare_security.zone'),
                            'filter' => [
                                'datetime_geq' => $from->toIso8601ZuluString(),
                                'datetime_leq' => $to->toIso8601ZuluString(),
                            ],
                        ],
                    ]);
            } catch (\Throwable) {
                // No exception text, URLs, credentials or response body in logs.
                return $this->failed('network');
            }

            if (! $response->successful()) {
                return $this->failed(match ($response->status()) {
                    401, 403 => 'denied', 429 => 'limited', default => 'network',
                });
            }
            $data = $response->json();
            $zones = $data['data']['viewer']['zones'] ?? null;
            $events = $zones[0]['firewallEventsAdaptive'] ?? null;
            if (! empty($data['errors']) || ! is_array($zones) || count($zones) !== 1
                || ! is_array($events) || ! array_is_list($events)) {
                return $this->failed($zones === [] ? 'denied' : 'response');
            }
            $result = $this->store($events, $cutoff, $now);
            $partial = $partial || count($events) >= self::LIMIT || $result['invalid'] > 0;
        }

        $this->record([
            'succeeded_at' => $now, 'through' => $end, 'error' => null,
            'incomplete_until' => $partial ? $now->copy()->addWeek() : $state?->incomplete_until,
        ]);

        return $partial ? 'partial' : 'ok';
    }

    /** Import the same Cloudflare event format without keeping the original file. */
    public function import(array $events): array
    {
        $now = now('UTC');
        $result = $this->store($events, $now->copy()->subDays(7), $now);
        if ($result['accepted']) {
            $this->record(['imported_at' => $now]);
        }

        return $result;
    }

    private function store(array $events, Carbon $cutoff, Carbon $now): array
    {
        $rows = [];
        $invalid = 0;
        foreach ($events as $event) {
            if (! is_array($event)) {
                $invalid++;
                continue;
            }
            foreach (['datetime', 'rayName', 'action', 'source', 'clientRequestHTTPHost', 'clientRequestPath'] as $field) {
                if (! is_string($event[$field] ?? null)) {
                    $invalid++;
                    continue 2;
                }
            }
            if (! preg_match('/^[a-fA-F0-9]{16,32}$/D', $event['rayName'])
                || ! preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d+)?(?:Z|[+-]\d\d:\d\d)$/D', $event['datetime'])
                || ! is_string($event['ruleId'] ?? '')) {
                $invalid++;
                continue;
            }
            if (! in_array(strtolower($event['clientRequestHTTPHost']), ['prokejem.fr', 'www.prokejem.fr'], true)) {
                continue;
            }
            try {
                $at = Carbon::parse($event['datetime'])->utc();
            } catch (\Throwable) {
                $invalid++;
                continue;
            }
            if ($at->lt($cutoff) || $at->gt($now)) {
                continue;
            }
            $action = match (strtolower($event['action'])) {
                'block', 'connectionclose', 'force_connection_close' => 'block',
                'challenge', 'managed_challenge', 'js_challenge' => 'challenge',
                default => null, // Skip, log, allow and challenge outcomes aren't new interventions.
            };
            if (! $action) {
                continue;
            }
            $service = match (strtolower($event['source'])) {
                'firewallcustom', 'firewallrules', 'firewallrulescustom' => 'custom',
                'firewallmanaged', 'waf' => 'managed',
                'ratelimit', 'ratelimiting' => 'rate',
                'botfight', 'botmanagement', 'bic' => 'bot',
                'l7ddos', 'ddos' => 'ddos',
                default => 'other',
            };
            $path = strtolower(explode('?', $event['clientRequestPath'], 2)[0]);
            $area = match (true) {
                preg_match('~^/admin(?:/|$)~', $path) === 1 => 'admin',
                preg_match('~^/(?:login|register|password|auth)(?:/|$)~', $path) === 1 => 'auth',
                preg_match('~^/(?:\.env(?:\.[^/]*)?|\.git|wp-login\.php|wp-config\.php|wp-admin|xmlrpc\.php|phpmyadmin|composer\.json|composer\.lock|artisan)(?:/|$)~', $path) === 1 => 'config',
                preg_match('~^/outils(?:/|$)~', $path) === 1 => 'tools',
                default => 'site',
            };
            $fingerprint = hash_hmac('sha256', implode('|', [
                'cloudflare', strtolower($event['rayName']), $event['action'], $event['source'], $event['ruleId'] ?? '',
            ]), config('app.key'));
            $rows[$fingerprint] = [
                'fingerprint' => $fingerprint, 'occurred_at' => $at->toDateTimeString(),
                // Multiple rules may report the same blocked request. Keep the event journal intact.
                'request_key' => $action === 'block'
                    ? hash_hmac('sha256', 'blocked|'.strtolower($event['rayName']), config('app.key')) : null,
                'action' => $action, 'service' => $service, 'area' => $area,
            ];
        }

        $added = 0;
        foreach (array_chunk($rows, 150) as $chunk) {
            $inserted = DB::table('security_cloudflare_events')->insertOrIgnore($chunk);
            $added += $inserted;
            if ($inserted < count($chunk)) {
                // Re-reading an old event can complete its key without reopening a reviewed incident.
                $legacy = DB::table('security_cloudflare_events')->where('action', 'block')->whereNull('request_key')
                    ->whereIn('fingerprint', array_column($chunk, 'fingerprint'))->pluck('fingerprint');
                if ($legacy->isNotEmpty()) {
                    $matches = $legacy->map(static fn ($key) => $rows[$key])->all();
                    DB::table('security_cloudflare_events')->upsert($matches, ['fingerprint'], ['request_key']);
                }
            }
        }

        return ['added' => $added, 'accepted' => count($rows), 'invalid' => $invalid];
    }

    private function record(array $values): void
    {
        DB::table('security_cloudflare_sync')->upsert([['id' => 1] + $values], ['id'], array_keys($values));
    }

    private function failed(string $error): string
    {
        $this->record(['error' => $error]);

        return $error;
    }
}
