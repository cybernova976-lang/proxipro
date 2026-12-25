<?php

namespace App\Services\EInvoicing;

use App\Models\User;
use App\Support\ProviderSubscriptionPlans;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PartnerCommerce
{
    /** No inherited opt-in for a new plan. The default alert threshold is internal, not a fee. */
    public static function rules(): array
    {
        $row = DB::table('einvoice_commercial_rules')->latest('id')->first();

        return [
            'id' => $row?->id ?? 0, 'budget' => $row?->budget_cents ?? 1000,
            'updated' => $row?->created_at, 'actor' => $row?->actor_id,
            'plans' => $row ? json_decode($row->plans, true, flags: JSON_THROW_ON_ERROR) : [],
        ];
    }

    public static function offers(array $rules): array
    {
        $inputs = InvoiceEconomics::defaults();
        $offers = [];
        foreach (ProviderSubscriptionPlans::catalog() as $key => $plan) {
            if (! $plan['enabled']) {
                continue;
            }
            $inputs['volume'] = $rules['plans'][$key]['volume'] ?? InvoiceEconomics::INPUTS['volume'][1];
            $projection = (new InvoiceEconomics)->project($inputs, [$key => $plan])[$key];
            $offers[$key] = $projection + [
                'included' => ! empty($rules['plans'][$key]['revision']), 'volume' => $inputs['volume'],
                'threshold' => $rules['plans'][$key]['threshold'] ?? max(1, $projection['limit']),
            ];
        }

        return $offers;
    }

    /** Initial rollout only. An explicit admin rule, even an opt-out, always wins. */
    public static function includeCurrentPlans(): bool
    {
        $current = self::rules();
        if ($current['id'] || ! config('einvoicing.controlled')) {
            return false;
        }
        $plans = [];
        $offers = self::offers($current);
        foreach (['monthly', 'pass_3m', 'pass_6m'] as $key) {
            if (! isset($offers[$key]) || $offers[$key]['limit'] < 50) {
                throw new DomainException('Catalogue ou seuil de rentabilité à vérifier.');
            }
            $plans[$key] = ['revision' => (string) Str::uuid(), 'volume' => 50, 'threshold' => 50];
        }

        return DB::table('einvoice_commercial_rules')->insertOrIgnore([
            'actor_id' => null, 'previous' => 0, 'created_at' => now(),
            'budget_cents' => $current['budget'], 'plans' => json_encode($plans, JSON_THROW_ON_ERROR),
        ]) === 1;
    }

    public static function save(User $actor, array $data): void
    {
        abort_unless($actor->isPrincipalAdmin(), 403);
        $current = self::rules();
        $offers = self::offers($current);
        $conflict = new DomainException('Les règles ou les offres ont changé. Actualisez le tableau avant de réessayer.');
        if ((int) $data['previous'] !== $current['id'] || array_keys($data['plans']) !== array_keys($offers)) {
            throw $conflict;
        }
        $plans = [];
        foreach ($data['plans'] as $key => $choice) {
            $enabled = (bool) ($choice['included'] ?? false);
            $plans[$key] = [
                'volume' => (int) $choice['volume'],
                'threshold' => (int) ($choice['threshold'] ?? $offers[$key]['threshold']),
                'revision' => $enabled ? ($current['plans'][$key]['revision'] ?? (string) Str::uuid()) : null,
            ];
        }

        try {
            DB::table('einvoice_commercial_rules')->insert([
                'actor_id' => $actor->id, 'previous' => $current['id'], 'created_at' => now(),
                'budget_cents' => (int) round(100 * $data['budget']),
                'plans' => json_encode($plans, JSON_THROW_ON_ERROR),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw $conflict;
        }
    }

    /** Never infer exchange rights from the document trial or the status of another account. */
    public static function access(User $user, ?array $rules = null): array
    {
        if ($consent = PartnerAccess::privateConsent($user)) {
            return [
                'key' => 'private', 'label' => 'Espace privé · production contrôlée', 'included' => true, 'grace' => false,
                'reference' => hash('sha256', 'private|'.$user->id.'|'.$consent),
            ];
        }
        $trial = PilotTrial::find($user);
        if ($trial?->accepted_at && PilotTrial::state($trial, $user) === 'active') {
            $included = PilotTrial::permits($user, 'connect', $trial);

            return [
                'key' => 'pilot', 'label' => 'Pilote invité · 30 jours', 'included' => $included, 'grace' => false,
                'reference' => $included ? hash('sha256', 'pilot|'.$trial->revision.'|'.$trial->siret) : null,
            ];
        }
        $subscription = $user->proSubscription()->first();
        $key = $subscription?->plan;
        $plan = ProviderSubscriptionPlans::catalog()[$key] ?? null;
        $revision = ($rules ?? self::rules())['plans'][$key]['revision'] ?? null;
        $active = $subscription && $subscription->isActive() && ! $subscription->startsLater();
        $included = $active && ($plan['enabled'] ?? false) && filled($revision);
        $label = match (true) {
            ! $active => 'Sans formule Premium active',
            ! $plan => 'Ancienne formule à vérifier',
            default => $plan['label'],
        };

        return [
            'key' => $active ? $key : null, 'label' => $label, 'included' => $included, 'grace' => $active && $subscription->inPaymentGrace(),
            'reference' => $included ? hash('sha256', $key.'|'.$revision.'|'.$subscription->id) : null,
        ];
    }
}
