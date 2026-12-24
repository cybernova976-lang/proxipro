<?php

namespace App\Services\EInvoicing;

use App\Support\ProviderSubscriptionPlans;

/** Forecast only. Never used by checkout, document access or invoicing. */
final class InvoiceEconomics
{
    public const BUDGET_MONTHS = 132;
    public const BUDGET_COPIES = 2;

    // Field label, default, min, max and step for the simulation.
    public const INPUTS = [
        'accounts' => ['Abonnés payants', 25, 1, 1000000, 1],
        'volume' => ['Factures par abonné et par mois', 50, 0, 100000, 1],
        'checks' => ['Vérifications par an au total', 25, 0, 10000000, 1],
        'vat' => ['TVA incluse dans le prix (%)', 20, 0, 100, 0.01],
        'size' => ['Mo par dossier et par copie', 1, 0, 1000, 0.01],
        'storage' => ['Stockage en €/Go par mois', 0.15, 0, 100, 0.001],
        'support' => ['Assistance par abonné en €/mois', 1, 0, 10000, 0.01],
        'fixed' => ['Frais fixes du service en €/mois', 30, 0, 1000000, 0.01],
    ];

    public static function defaults(): array
    {
        return array_map(fn ($field) => $field[1], self::INPUTS) + ['pricing' => 'flat'];
    }

    public static function monthlyApi(int $count): float
    {
        return min(10000, $count) * 0.01 + min(90000, max(0, $count - 10000)) * 0.005 + max(0, $count - 100000) * 0.0025;
    }

    private function annualApi(int $count, float $checks, bool $tiers): float
    {
        $monthly = $tiers ? self::monthlyApi($count) : $count * 0.01;

        return max(10, 12 * $monthly + 2 * $checks);
    }

    /** Keep the verification rate per subscriber fixed as the portfolio grows. */
    private function breakEven(array $inputs, float $incomeAfterVariableCosts): ?int
    {
        $low = 0;
        $high = self::INPUTS['accounts'][3] + 1;
        while ($high - $low > 1) {
            $size = intdiv($low + $high, 2);
            $apiCost = $this->annualApi($size * $inputs['volume'], $size * $inputs['checks'] / $inputs['accounts'], $inputs['pricing'] === 'tiers');
            if ($incomeAfterVariableCosts * $size - $inputs['fixed'] >= $apiCost / 12) {
                $high = $size;
            } else {
                $low = $size;
            }
        }

        return $high > self::INPUTS['accounts'][3] ? null : $high;
    }

    public function project(array $inputs, array $plans): array
    {
        $accounts = (int) $inputs['accounts'];
        $volume = (int) $inputs['volume'];
        $api = fn (int $units) => $this->annualApi($units * $accounts, $inputs['checks'], $inputs['pricing'] === 'tiers') / (12 * $accounts);
        // Provision the full estimated lifetime of this month's new files once.
        $perFile = self::BUDGET_COPIES * self::BUDGET_MONTHS * $inputs['size'] / 1000 * $inputs['storage'];
        $overhead = $inputs['support'] + $inputs['fixed'] / $accounts;
        $results = [];
        foreach ($plans as $key => $plan) {
            if (! $plan['enabled']) {
                continue;
            }
            $price = $plan['amount'];
            $months = $plan['months'];
            $revenue = $price / (1 + $inputs['vat'] / 100) / $months;
            $stripe = round($price * 0.015 + 0.25, 2);
            if ($plan['billing'] === ProviderSubscriptionPlans::BILLING_RECURRING) {
                $stripe += round($price * 0.007, 2);
            }
            $stripe /= $months;
            $balance = fn (int $units) => $revenue - $stripe - $overhead - $api($units) - $perFile * $units;
            // Last non-negative volume in the input range. -1 means a deficit even at zero.
            $lo = -1;
            $hi = self::INPUTS['volume'][3] + 1;
            while ($hi - $lo > 1) {
                $mid = intdiv($lo + $hi, 2);
                if ($balance($mid) >= 0) {
                    $lo = $mid;
                } else {
                    $hi = $mid;
                }
            }
            $results[$key] = [
                'plan' => $plan, 'revenue' => $revenue, 'stripe' => $stripe,
                'platform' => $api($volume), 'storage' => $perFile * $volume, 'overhead' => $overhead,
                'balance' => $balance($volume), 'total' => $balance($volume) * $accounts,
                'limit' => $lo, 'stress' => $balance(2 * $volume),
                'customers' => $this->breakEven($inputs, $revenue - $stripe - $inputs['support'] - $perFile * $volume),
            ];
        }

        return $results;
    }
}
