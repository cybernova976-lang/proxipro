<?php

namespace App\Services\EInvoicing;

use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use App\Services\DocumentAccess;
use DomainException;
use Illuminate\Support\Facades\DB;

/** A draft cannot become effective by changing configuration. Every activation is a separate decision. */
final class PartnerGrants
{
    public static function latest(Link $link): ?object
    {
        return DB::table('einvoice_grants')->where('user_id', $link->user_id)
            ->where('connection_id', $link->id)->where('company_id', $link->company_id)
            ->where('siren', $link->siren)->where('client_ref', hash('sha256', $link->client_id))
            ->latest('id')->first();
    }

    public static function available(User $user, Link $link, string $direction): bool
    {
        return self::permitted($user, $link, $direction) && PartnerCommerce::access($user)['included'];
    }

    private static function permitted(User $user, Link $link, string $direction): bool
    {
        return in_array($direction, ['send', 'receive'], true)
            && PilotTrial::permits($user, $direction)
            && config('einvoicing.partner.'.$direction) === true
            && ($direction !== 'receive' || $link->request_reception)
            && PartnerAccess::ready($user, $link) && $user->is_active && ! DocumentAccess::for($user)['readonly'];
    }

    public static function allows(User $user, ?Link $link, string $operation): bool
    {
        if (! $link || ! $link->verified() || $user->id != $link->user_id) {
            return false;
        }
        $grant = self::latest($link);
        if ($grant?->action !== 'activate' || ! $grant->commercial_ref
            || $grant->commercial_ref !== PartnerCommerce::access($user)['reference']) {
            return false;
        }
        if ($grant->scope_siret !== null && $grant->scope_siret !== preg_replace('/\s+/', '', (string) $user->siret)) {
            return false;
        }
        if ($grant->monthly_limit && ! RecurringExchange::approved($grant)) {
            return false;
        }
        $send = $grant->send && self::permitted($user, $link, 'send');
        $receive = $grant->receive && self::permitted($user, $link, 'receive');

        return match ($operation) {
            'send' => $send,
            'receive' => $receive,
            'reply' => $receive && PilotTrial::permits($user, 'reply') && config('einvoicing.partner.reply') === true,
            'report' => $send && PilotTrial::permits($user, 'report') && config('einvoicing.partner.report') === true,
            'sync' => $receive || $send,
            'automatic' => ($receive || $send) && config('einvoicing.partner.auto_sync') === true
                && (! OperationApproval::enforced() || ($grant->allow_sync && RecurringExchange::approved($grant)
                    && (! $receive || in_array('active', $link->addresses ?? [], true)))),
            default => false,
        };
    }

    public function decide(User $actor, User $user, array $data): void
    {
        $actor = $actor->fresh();
        abort_unless($actor?->is_active && $actor->isPrincipalAdmin() && $actor->id != $user->id, 403);
        app(PartnerAccess::class)->exclusive($user, function () use ($actor, $user, $data) {
            DB::transaction(function () use ($actor, $user, $data) {
                $user = User::lockForUpdate()->findOrFail($user->id);
                $link = PartnerAccess::link($user);
                $action = $data['action'];
                if (! $link || $link->id !== (int) $data['connection'] || $link->siren !== $data['siren']
                    || ! in_array((string) $user->id, PartnerAccess::pilotIds(), true)
                    || ! in_array($action, ['draft', 'activate', 'close'], true)
                    || ! filter_var($data['confirm'] ?? null, FILTER_VALIDATE_BOOLEAN)) {
                    throw new DomainException('Vérifiez le SIREN, le compte sélectionné et votre confirmation.');
                }
                $last = self::latest($link);
                if (($last->id ?? 0) != (int) $data['previous']) {
                    throw new DomainException('Une décision plus récente existe. Actualisez la page.');
                }
                if ($action === 'close') {
                    if (! $last || ! in_array($last->action, ['draft', 'activate'], true)) {
                        throw new DomainException('Les deux sens sont déjà fermés.');
                    }
                    self::close($actor, $link);

                    return;
                }
                $send = in_array('send', $data['directions'], true);
                $receive = in_array('receive', $data['directions'], true);
                if ((! $send && ! $receive) || ! PartnerAccess::verified($user, $link) || $last?->action === 'activate') {
                    throw new DomainException('Vérifiez le raccordement, sélectionnez un sens et fermez toute autorisation précédente.');
                }
                if ($action === 'activate' && ($last?->action !== 'draft'
                    || $send !== (bool) $last->send || $receive !== (bool) $last->receive
                    || ($send && ! self::available($user, $link, 'send'))
                    || ($receive && ! self::available($user, $link, 'receive')))) {
                    throw new DomainException('Ouverture refusée. Vérifiez le plan, les autorisations du professionnel et les limites du serveur.');
                }
                $opening = $action === 'activate' && config('einvoicing.controlled');
                $limit = (int) ($data['monthly_limit'] ?? 50);
                $daily = (int) ($data['daily_limit'] ?? 30);
                $direct = $opening && $send && ($data['dispatch'] ?? 'manual') === 'direct';
                $sync = $opening && ! empty($data['allow_sync']);
                $reports = $opening && $send && ! empty($data['allow_reports']);
                if ($daily < 1 || $daily > 10000 || $limit < 1 || $limit > 10000
                    || (($direct || $sync || $reports) && ! filter_var($data['consent_costs'] ?? false, FILTER_VALIDATE_BOOLEAN))) {
                    throw new DomainException('Confirmez les opérations récurrentes et leurs plafonds avant ouverture.');
                }
                $grantId = self::record($actor, $link, $action, $send, $receive, $opening ? [
                    'scope_siret' => preg_replace('/\s+/', '', $user->siret),
                    'allow_sync' => $sync, 'allow_reports' => $reports, 'monthly_limit' => $limit,
                ] : []);
                if ($direct) {
                    DB::table('einvoice_trust_events')->insert([
                        'user_id' => $user->id, 'actor_id' => $actor->id, 'grant_id' => $grantId,
                        'siret' => preg_replace('/\s+/', '', $user->siret), 'trusted' => true,
                        'daily_limit' => $daily, 'created_at' => now(),
                    ]);
                }
                if ($opening) {
                    $link->update(['auto_sync' => false, 'auto_grant_id' => null]);
                    $user->notify(new \App\Notifications\EInvoiceNotice('Accès aux échanges ouvert · vérifiez vos options', pilot: true));
                }
            });
        });
    }

    /** Caller holds the same per-company lock as the exchange jobs. */
    public static function close(User $actor, Link $link): void
    {
        $link->update(['auto_sync' => false, 'auto_grant_id' => null]);
        DB::table('einvoice_report_tasks')->where('user_id', $link->user_id)
            ->whereIn('state', ['active', 'review'])->update(['state' => 'stopped', 'updated_at' => now()]);
        if (in_array(self::latest($link)?->action, ['draft', 'activate'], true)) {
            self::record($actor, $link, 'close', false, false);
        }
    }

    private static function record(User $actor, Link $link, string $action, bool $send, bool $receive, array $options = []): int
    {
        $ref = $action === 'activate' ? PartnerCommerce::access(User::findOrFail($link->user_id))['reference'] : null;
        if ($action === 'activate' && ! $ref) {
            throw new DomainException('La formule ne couvre pas les échanges électroniques.');
        }
        return DB::table('einvoice_grants')->insertGetId($options + [
            'commercial_ref' => $ref,
            'user_id' => $link->user_id, 'actor_id' => $actor->id, 'connection_id' => $link->id,
            'company_id' => $link->company_id, 'siren' => $link->siren, 'client_ref' => hash('sha256', $link->client_id),
            'action' => $action, 'send' => $send, 'receive' => $receive, 'created_at' => now(),
        ]);
    }
}
