<?php

namespace App\Services\EInvoicing;

use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use App\Notifications\EInvoiceNotice;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Permissions for scheduled work are tied to the exact grant, establishment and paid entitlement. */
final class RecurringExchange
{
    public const BATCH = 5;

    public static function approved(?object $grant): bool
    {
        if (! config('einvoicing.controlled') || ! $grant || $grant->action !== 'activate'
            || ! $grant->monthly_limit || ! $grant->scope_siret || ! $grant->actor_id) {
            return false;
        }
        $principal = User::find($grant->actor_id);

        return $principal && $principal->is_active && $principal->isPrincipalAdmin() && $principal->id != $grant->user_id;
    }

    public static function polling(User $user, Link $link): bool
    {
        return $link->auto_sync && $link->auto_grant_id
            && $link->auto_grant_id == PartnerGrants::latest($link)?->id
            && PartnerGrants::allows($user, $link, 'automatic');
    }

    public static function reporting(User $user, ?Link $link): bool
    {
        if (! $link || ! config('einvoicing.partner.auto_sync') || ! PartnerGrants::allows($user, $link, 'report')) {
            return false;
        }
        $grant = PartnerGrants::latest($link);

        return $grant?->allow_reports && self::approved($grant);
    }

    public static function validate(User $user, Link $link, array $operation): void
    {
        if (($operation[0] ?? '') === 'sync' && ! isset($operation['task']) && self::polling($user, $link)) {
            return;
        }
        if (in_array($operation[0] ?? '', ['report', 'report_status'], true) && isset($operation['task'])
            && self::reporting($user, $link)
            && ReportSchedule::authorized($user, $link, (int) $operation['task'], (int) ($operation[1]['Dossier'] ?? 0))) {
            return;
        }
        throw new DomainException('Autorisation récurrente absente ou expirée. Vérifiez la connexion et les accords.');
    }

    public static function usage(?string $siren = null): int
    {
        return DB::table('einvoice_auto_usage')->where('month', now('Europe/Paris')->format('Y-m'))
            ->when($siren !== null, fn ($q) => $q->where('siren', $siren))->count();
    }

    /** One estimated cent per distinct autonomous operation. Never release an uncertain reservation. */
    public static function reserve(User $user, Link $link, string $direction, string $key): bool
    {
        $grant = PartnerGrants::latest($link);
        if (! self::approved($grant) || $grant->user_id != $user->id || ! in_array($direction, ['receive', 'report', 'send'], true)) {
            throw new DomainException('Vérifiez les limites de cette autorisation.');
        }
        $month = now('Europe/Paris')->format('Y-m');
        $operation = hash('sha256', implode('|', [$link->company_id, $direction, $key]));
        $allowed = DB::transaction(function () use ($grant, $month, $operation, $direction) {
            // Serialize different companies competing for the last unit of the same network budget.
            DB::table('einvoice_trial_budget')->where('id', 1)->lockForUpdate()->firstOrFail();
            if (DB::table('einvoice_auto_usage')->where('operation', $operation)->exists()) {
                return true;
            }
            if (self::usage($grant->siren) >= $grant->monthly_limit || self::usage() >= PartnerCommerce::rules()['budget']) {
                return false;
            }
            DB::table('einvoice_auto_usage')->insert([
                'month' => $month, 'grant_id' => $grant->id, 'siren' => $grant->siren,
                'direction' => $direction, 'operation' => $operation, 'created_at' => now(),
            ]);

            return true;
        });
        if (! $allowed) {
            InvoiceAlerts::admin('cost', 'cost', key: 'ceiling-'.$month.'-'.$grant->siren);
            if (\Illuminate\Support\Facades\Cache::store('database')->add('fx:auto-cap:'.$month.':'.$grant->id, 1, now()->addMonth())) {
                $user->notify(new EInvoiceNotice('Plafond mensuel atteint · demandez une validation individuelle', pilot: true));
            }
        }

        return $allowed;
    }
}
