<?php

namespace App\Services\EInvoicing;

use App\Models\User;
use App\Notifications\EInvoiceNotice;
use Illuminate\Support\Facades\Cache;

/** Advisory only. These thresholds never affect delivery, subscriptions or checkout. */
final class PartnerVolume
{
    public static function evaluate(int $count, array $access, array $offers): array
    {
        $threshold = $access['included'] ? ($offers[$access['key']]['threshold'] ?? null) : null;
        $level = match (true) {
            ! $threshold => 0,
            $count >= $threshold => 100,
            $count * 5 >= $threshold * 4 => 80,
            default => 0,
        };

        return compact('count', 'threshold', 'level');
    }

    public static function personal(User $user): array
    {
        $month = now('Europe/Paris')->format('Y-m');
        $activity = PartnerDashboard::activity(collect([$user->id]), $month)->get($user->id);
        $rules = PartnerCommerce::rules();
        $access = PartnerCommerce::access($user, $rules);
        $volume = self::evaluate($activity->out + $activity->in, $access, $access['included'] ? PartnerCommerce::offers($rules) : []);

        return $volume + compact('month', 'activity');
    }

    /** Only selected accounts with actual production acknowledgements can receive a notice. */
    public static function warnings(array $meter): array
    {
        $ids = array_intersect(PartnerAccess::pilotIds(), $meter['volumes']->keys()->all());
        if (! $ids) {
            return [];
        }
        $rules = PartnerCommerce::rules();
        $offers = PartnerCommerce::offers($rules);
        $rows = [];
        foreach (User::whereIn('id', $ids)->where('is_active', true)->lazyById() as $user) {
            $access = PartnerCommerce::access($user, $rules);
            $volume = self::evaluate((int) $meter['volumes']->get($user->id), $access, $offers);
            if ($volume['level']) {
                $rows[$user->id] = $volume + ['siren' => PartnerAccess::siren($user)];
            }
        }

        return $rows;
    }

    public static function notify(array $meter): void
    {
        $cache = Cache::store('database');
        foreach (self::warnings($meter) as $id => $row) {
            $key = 'einvoices:volume:'.$meter['month'].':'.$id;
            $cache->lock($key.':sending', 30)->get(function () use ($key, $cache, $id, $row) {
                if ($cache->get($key, 0) >= $row['level']) {
                    return;
                }
                $user = User::find($id);
                if (! $user?->is_active || $user->isAdmin() || PartnerAccess::verificationOnly($user)) {
                    return;
                }
                $user->notify(new EInvoiceNotice($row['level'] === 100 ? 'Seuil mensuel atteint' : 'Vous approchez du seuil mensuel', volume: true));
                $cache->put($key, $row['level'], now()->addDays(35));
            });
        }
    }
}
