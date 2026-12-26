<?php

namespace App\Services;

use App\Models\User;
use App\Support\SecurityAlerts;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** One console-only exercise, consumed by the ordinary minute scheduler. */
final class SecurityAlertSimulation
{
    public const KIND = 'test_account';

    private static function key(User $actor): string
    {
        return 'security-alerts:simulation:'.$actor->id;
    }

    public static function request(): void
    {
        $email = config('admin.principal_admin.email');
        $actor = $email ? User::where('email', $email)->first() : null;
        if (! SecurityAlertContacts::eligible($actor) || ! self::ready($actor)) {
            throw new DomainException('Le compte principal doit être déconnecté, avec e-mail et SMS vérifiés et un quota disponible.');
        }

        $cache = Cache::store('database');
        $key = self::key($actor);
        $now = now('UTC');
        if (! $cache->add($key.':limit', true, SecurityAlertDelivery::COOLDOWN_MINUTES * 60)) {
            throw new DomainException('Un test a déjà été demandé au cours des 30 dernières minutes.');
        }
        // Only times are retained. The virtual account has no credentials, profile or audit rows.
        $cache->put($key, array_fill(0, 4, $now->toDateTimeString()), 300);
    }

    private static function ready(User $actor): bool
    {
        $panel = SecurityAlertContacts::panel($actor);

        return $panel['ready'] && $panel['mode'] === 'both' && $panel['sms'] && ! $panel['challenge']
            && $panel['used'] < SecurityAlertDelivery::SMS_LIMIT - SecurityAlertDelivery::RESERVED
            && config('session.driver') === 'database'
            && ! DB::connection(config('session.connection'))->table(config('session.table'))
                ->where('user_id', $actor->id)
                ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->timestamp)
                ->exists();
    }

    /** Called under the dispatch lock, only if no real incident needs to be queued. */
    public static function next(User $actor, Carbon $now, Carbon $since): array
    {
        $cache = Cache::store('database');
        $key = self::key($actor);
        $times = $cache->get($key);
        if (! $times) {
            return [];
        }
        if (! self::ready($actor)) {
            $cache->forget($key);

            return [];
        }

        $events = array_map(static fn (string $time) => (object) [
            'user_id' => -1, 'action' => 'login', 'method' => 'password',
            'outcome' => 'invalid', 'occurred_at' => $time, 'agent_key' => null,
        ], $times);
        $alerts = SecurityAlerts::detect($events, null, $since);
        // A first pass must stay silent. Leave the fifth refusal for the next scheduled pass.
        if (count($times) === 4 && ! $alerts) {
            $times[] = $now->toDateTimeString();
            $cache->put($key, $times, 240);

            return [];
        }
        $cache->forget($key);

        return count($times) === 5 && isset($alerts['account']) ? [self::KIND => $alerts['account']] : [];
    }
}
