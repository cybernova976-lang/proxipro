<?php

namespace App\Services\EInvoicing;

use App\Models\ElectronicDocument as Document;
use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PartnerDashboard
{
    /** No network access and no reading of the contents of invoices or credentials. */
    public static function overview(array $ids, string $month, string $search): array
    {
        $pilots = User::whereIn('id', $ids)->when($search !== '', function ($query) use ($search) {
            $number = preg_replace('/\s+/', '', $search);
            $query->where(function ($query) use ($number, $search) {
                $query->whereLike('company_name', '%'.$search.'%');
                if (ctype_digit($number)) {
                    $query->orWhereRaw("replace(siret, ' ', '') LIKE ?", [$number.'%']);
                }
            });
        })->orderBy('id')->paginate(10, ['*'], 'pilots');
        $pageIds = $pilots->getCollection()->pluck('id');
        $requests = DB::table('einvoice_onboardings as o')->join('users as u', 'u.id', '=', 'o.user_id')
            ->where('o.stage', 'requested')->whereNotIn('o.user_id', $ids)
            ->where('u.account_type', 'professionnel')->where('u.is_active', true)
            ->whereRaw("substr(replace(u.siret, ' ', ''), 1, 9) = o.siren")
            ->orderBy('o.updated_at')->paginate(8, ['o.user_id', 'o.siren', 'o.updated_at', 'o.goal', 'o.assistance', 'o.application_ref', 'u.company_name', 'u.siret'], 'requests');
        $meter = PartnerMeter::month($month);
        $usage = $meter['statement'];
        $rules = PartnerCommerce::rules();
        $alerts = PartnerAlerts::review($rules['budget'], $meter);
        $offers = PartnerCommerce::offers($rules);
        $links = Link::whereIn('user_id', $pageIds)->get(['id', 'user_id', 'siren', 'verified_siren', 'company_id',
            'client_id', 'checked_at', 'disabled_at', 'failures', 'request_reception', 'identity_status', 'company_status',
            'auto_sync', 'synced_at', 'addresses'])->keyBy('user_id');
        $counts = self::activity($pageIds, $month);
        $companies = $pilots->getCollection()->mapWithKeys(function (User $user) use ($links, $usage, $counts, $meter, $rules, $offers) {
            $link = $links->get($user->id);
            $journey = PartnerOnboarding::current($user);
            $admission = PilotAdmission::current($user);
            $commercial = PartnerCommerce::access($user, $rules);
            $siren = PartnerAccess::siren($user);
            $verified = PartnerAccess::verified($user, $link);
            $eligible = PartnerAccess::enabled($user);
            $only = PartnerAccess::verificationOnly($user);
            $grant = $link ? PartnerGrants::latest($link) : null;
            $cost = $usage['details']->get($link?->company_id);
            if (! $link || ! $siren || ($cost['siren'] ?? null) !== $siren || $link->verified_siren !== $siren) {
                $cost = null;
            }
            $local = $siren && $link?->verified_siren === $siren && $link->company_id
                ? PartnerMeter::company($meter, $user->id, $link->company_id, $siren) : null;
            $stage = match (true) {
                ! $eligible => 'Accès indisponible',
                (bool) $link?->disabled_at => 'Autorisation à renouveler',
                $link && ($link->siren !== $siren || $link->client_id !== config('einvoicing.partner.client_id')) => 'Raccordement à vérifier',
                ! $link && $journey?->stage === 'requested' => 'Connexion possible',
                ! $link => PartnerOnboarding::LABELS[$journey?->stage] ?? 'Connexion à commencer',
                $journey?->stage === 'check_failed' => PartnerOnboarding::LABELS['check_failed'],
                $verified => 'Entreprise vérifiée',
                default => 'Vérifications en cours',
            };
            $address = null;
            if ($verified) {
                $lines = $link->addresses;
                $address = match (true) {
                    $lines === null => 'Annuaire à contrôler',
                    in_array('error', $lines, true) => 'Adresse à corriger',
                    in_array('active', $lines, true) => 'Adresse active',
                    $lines === [] => 'Aucune adresse de réception',
                    default => 'Adresse en attente',
                };
            }
            $open = $available = [];
            foreach (['send', 'receive'] as $direction) {
                $open[$direction] = PartnerGrants::allows($user, $link, $direction);
                $available[$direction] = $verified && PartnerGrants::available($user, $link, $direction);
            }
            $reports = DB::table('einvoice_report_tasks')->where('user_id', $user->id)
                ->whereIn('state', ['active', 'review'])->selectRaw('state, count(*) as total')->groupBy('state')->pluck('total', 'state');
            $activity = $counts->get($user->id);
            $volume = PartnerVolume::evaluate($activity->out + $activity->in, $commercial, $offers);
            $history = DB::table('einvoice_grants')->where('user_id', $user->id)->latest('id')->limit(5)
                ->get(['action', 'created_at', 'actor_id', 'send', 'receive', 'siren']);

            return [$user->id => compact('siren', 'link', 'stage', 'admission', 'journey', 'verified', 'grant', 'address', 'open',
                'available', 'history', 'only', 'activity', 'reports', 'cost', 'local', 'commercial', 'volume')];
        });

        return compact('pilots', 'requests', 'usage', 'companies', 'month', 'search', 'meter', 'rules', 'alerts', 'offers');
    }

    public static function activity(Collection $ids, string $month): Collection
    {
        $from = CarbonImmutable::parse($month.'-01', 'Europe/Paris')->startOfMonth();
        $until = $from->addMonth()->utc();
        $from = $from->utc();
        $all = Document::whereIn('user_id', $ids)->where('scope', 'member');
        $result = $ids->mapWithKeys(fn ($id) => [$id => (object) ['out' => 0, 'in' => 0, 'issues' => 0]]);
        foreach (['out' => 'result-submit', 'in' => 'original'] as $direction => $event) {
            $rows = (clone $all)->where('remote_id', '>', 0)->where('direction', $direction)
                ->whereHas('events', fn ($query) => $query->where('token', $event)
                    ->where('created_at', '>=', $from)->where('created_at', '<', $until))
                ->groupBy('user_id')->selectRaw('user_id, COUNT(*) AS volume')->get();
            foreach ($rows as $row) {
                $result->get($row->user_id)->$direction = $row->volume;
            }
        }
        $incidents = (clone $all)->where(fn ($query) => PilotHealth::alerts($query))
            ->groupBy('user_id')->selectRaw('user_id, COUNT(*) AS volume')->get();
        foreach ($incidents as $row) {
            $result->get($row->user_id)->issues = $row->volume;
        }

        return $result;
    }
}
