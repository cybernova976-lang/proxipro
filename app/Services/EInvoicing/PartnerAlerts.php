<?php

namespace App\Services\EInvoicing;

use App\Models\User;
use App\Notifications\EInvoiceCostAlert;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class PartnerAlerts
{
    /** A budget warning never starts or stops an exchange. Monitor the current and last month. */
    public static function review(int $budgetCents, ?array $selected = null): array
    {
        $today = now('Europe/Paris');
        $alerts = [];
        $add = static function ($key, $title, $detail, $month = null, $siren = null) use (&$alerts) {
            $alerts[$key] = compact('title', 'detail', 'month', 'siren');
        };
        $money = static fn ($value) => number_format($value, 2, ',', ' ').' € HT';
        $months = [$today->format('Y-m'), $today->copy()->startOfMonth()->subMonth()->format('Y-m')];
        $totals = [];
        foreach ($months as $i => $month) {
            $meter = ($selected['month'] ?? null) === $month ? $selected : PartnerMeter::month($month);
            if ($i === 0) {
                foreach (PartnerVolume::warnings($meter) as $id => $volume) {
                    $level = $volume['level'];
                    $add("volume-$month-$id-$level", $level === 100 ? 'Volume à réexaminer' : 'Volume proche du seuil',
                        $volume['count'].' factures sur un seuil de '.$volume['threshold'].'. Examinez les besoins du professionnel.',
                        $month, $volume['siren']);
                }
            }
            $statement = $meter['statement'];
            $totals[] = $meter['cost'];
            $exposure = max($meter['cost'], $meter['estimate']);
            if (round($exposure * 100) >= $budgetCents) {
                $add("budget-$month", 'Seuil de dépenses atteint',
                    $money($exposure).' sur un seuil de '.$money($budgetCents / 100).'. Vérifiez les deux sources avant de conclure.', $month);
            }
            if (! $statement['imported']) {
                if ($i === 1 && $today->day >= 5 && $exposure > 0) {
                    $add("missing-$month", 'Relevé manquant', 'Importez le relevé du mois passé pour confirmer les volumes.', $month);
                }

                continue;
            }
            $previous = DB::table('einvoice_usage')->where('month', '<', $month)
                ->where('kyb_count', '>', 0)->distinct()->pluck('siren', 'company_id');
            foreach ($statement['details'] as $id => $row) {
                if ($row['checks'] > 1 || ($row['checks'] === 1 && $previous->get($id) === $row['siren'])) {
                    $add("checks-$month-$id", 'Vérifications répétées',
                        ($row['checks'] > 1 ? $row['checks'].' vérifications sur le relevé.' : 'Une vérification figurait déjà sur un mois précédent.')
                        .' Contrôlez les reprises avant toute nouvelle tentative.', $month, $row['siren']);
                }
            }
            if (abs($meter['difference']) >= 0.005 || $statement['units'] !== $meter['units']
                || $statement['checks'] !== $meter['checks']->count()) {
                $add("gap-$month", 'Écart avec le relevé',
                    'Relevé estimé à '.$money($meter['cost']).', activité locale à '.$money($meter['estimate']).'. Vérifiez la période et la date de l’export.', $month);
            } else {
                // A transfer of costs between two companies can leave the entire contract total unchanged.
                $links = DB::table('super_pdp_connections')->whereNotNull('company_id')
                    ->whereColumn('verified_siren', 'siren')->get(['user_id', 'company_id', 'siren']);
                foreach ($links as $link) {
                    $local = PartnerMeter::company($meter, $link->user_id, $link->company_id, $link->siren);
                    $line = $statement['details']->get($link->company_id);
                    if (($line && $line['siren'] !== $link->siren) || ($line['units'] ?? 0) !== $local['units']
                        || ($line['checks'] ?? 0) !== $local['checks']) {
                        $add("allocation-$month-".$link->company_id, 'Répartition à vérifier',
                            'Le total du contrat concorde mais les compteurs de cette entreprise diffèrent. Vérifiez le SIREN et la période.',
                            $month, $link->siren);
                    }
                }
            }
        }
        if ($totals[1] > 0 && $totals[0] >= max(2 * $totals[1], $totals[1] + 2)) {
            $add('rise-'.$months[0], 'Forte hausse mensuelle',
                $money($totals[0]).' contre '.$money($totals[1]).' le mois précédent. Comparez les volumes et les vérifications.', $months[0]);
        }

        $issues = DB::table('users as u')->whereIn('u.id', PartnerAccess::pilotIds())
            ->leftJoin('einvoice_onboardings as o', 'u.id', '=', 'o.user_id')
            ->leftJoin('super_pdp_connections as c', 'u.id', '=', 'c.user_id')
            ->where(fn ($q) => $q->where('o.stage', 'interrupted')
                ->orWhere(fn ($q) => $q->where('o.stage', 'check_failed')->where('o.updated_at', '<', now()->subMinutes(2)))
                ->orWhere('c.company_status', 'failed')->orWhere('c.identity_status', 'failed')
                ->orWhere(fn ($q) => $q->where('o.stage', 'started')
                    ->where('o.updated_at', '<', now()->subMinutes(PartnerOnboarding::MINUTES))))
            ->get(['u.id', 'o.stage', 'c.siren', 'o.siren as attempted', 'c.company_status', 'c.identity_status']);
        foreach ($issues as $row) {
            $failed = in_array('failed', [$row->company_status, $row->identity_status], true);
            $title = $failed ? 'Vérification refusée' : PartnerOnboarding::LABELS[$row->stage === 'started' ? 'expired' : $row->stage];
            $add('link-'.$row->id.'-'.$title, $title, 'Contrôlez le dossier et le dernier retour avant de réessayer.', null,
                $failed ? $row->siren : $row->attempted);
        }
        ksort($alerts);

        return $alerts;
    }

    public static function monitor(): void
    {
        $meter = PartnerMeter::month(now('Europe/Paris')->format('Y-m'));
        $alerts = self::review(PartnerCommerce::rules()['budget'], $meter);
        PartnerVolume::notify($meter);
        $cache = Cache::store('database');
        $key = 'einvoices:monitor:costs';
        if (! $alerts) {
            $cache->forget($key);

            return;
        }
        $email = config('admin.principal_admin.email');
        $admin = filled($email) ? User::where('email', $email)->first() : null;
        if (! $admin?->isPrincipalAdmin()) {
            throw new \DomainException('Administrateur principal indisponible pour le suivi des frais.');
        }

        // One grouped notification for new incidents. Removing one does not notify again.
        $state = $cache->get($key);
        $ids = array_keys($alerts);
        if (($state['admin'] ?? null) !== $admin->id || array_diff($ids, $state['ids']) || $state['until'] <= now()->timestamp) {
            $admin->notify(new EInvoiceCostAlert);
            $state = ['admin' => $admin->id, 'until' => now()->addDay()->timestamp];
        }
        $state['ids'] = $ids;
        $cache->put($key, $state, now()->addDay());
    }
}
