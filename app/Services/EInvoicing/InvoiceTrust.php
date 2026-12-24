<?php

namespace App\Services\EInvoicing;

use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/** A company-specific exception limited to domestic outgoing invoices and their directory checks. */
final class InvoiceTrust
{
    public const ACTIONS = ['lookup', 'review', 'send'];

    public static function latest(int $owner, int $grant): ?object
    {
        return DB::table('einvoice_trust_events')->where('user_id', $owner)->where('grant_id', $grant)->latest('id')->first();
    }

    public static function active(User $user, ?Link $link, string $action): ?object
    {
        if (! config('einvoicing.controlled') || ! $link || ! in_array($action, self::ACTIONS, true)
            || ! PartnerGrants::allows($user, $link, 'send')) {
            return null;
        }
        $grant = PartnerGrants::latest($link);
        $event = self::latest($user->id, $grant->id);
        if (! $event?->trusted || $event->siret !== preg_replace('/\s+/', '', $user->siret)
            || ! ($actor = User::find($event->actor_id)) || ! $actor->is_active || ! $actor->isPrincipalAdmin()) {
            return null;
        }

        return $event;
    }

    public static function change(User $admin, User $owner, array $data): void
    {
        abort_unless($admin->is_active && $admin->isPrincipalAdmin() && $admin->id !== $owner->id, 403);
        app(PartnerAccess::class)->exclusive($owner, function () use ($admin, $owner, $data) {
            DB::transaction(function () use ($admin, $owner, $data) {
                $user = User::lockForUpdate()->findOrFail($owner->id);
                $link = PartnerAccess::link($user);
                $grant = $link ? PartnerGrants::latest($link) : null;
                $enable = $data['mode'] === 'trusted';
                $last = self::latest($user->id, $data['grant']);
                if (! $grant || $grant->id != $data['grant'] || ($last?->id ?? 0) != $data['previous']
                    || (bool) ($last?->trusted) === $enable || ($enable && (
                        ! config('einvoicing.controlled') || ! PartnerGrants::allows($user, $link, 'send')
                        || $link->siren !== ($data['siren'] ?? '') || ! filter_var($data['confirm'] ?? null, FILTER_VALIDATE_BOOLEAN)
                    ))) {
                    throw new DomainException('Vérifiez le SIREN, les droits d’envoi et la dernière décision pour cette entreprise.');
                }
                DB::table('einvoice_trust_events')->insert([
                    'user_id' => $user->id, 'actor_id' => $admin->id, 'grant_id' => $grant->id,
                    'siret' => $enable ? preg_replace('/\s+/', '', $user->siret) : $last->siret,
                    'trusted' => $enable, 'created_at' => now(),
                ]);
                // Never execute waiting requests on a mode change, or resurrect an old one-off approval.
                DB::table('einvoice_approvals')->where('user_id', $user->id)->whereIn('action', self::ACTIONS)
                    ->whereIn('state', ['approved', 'pending'])->where('expires_at', '>', now())
                    ->update(['state' => 'withdrawn', 'actor_id' => $admin->id, 'decided_at' => now(), 'expires_at' => now()]);
            });
        });
    }
}
