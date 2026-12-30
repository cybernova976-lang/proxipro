<?php

namespace App\Services;

use App\Models\User;
use App\Support\AutomatedTraffic;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class MemberSignals
{
    public const LABELS = [
        'profile' => 'Fiches publiques consultées',
        'ad' => 'Annonces consultées',
        'search' => 'Recherches de membres',
        'contact' => 'Nouvelles conversations',
        'proposal' => 'Nouvelles propositions',
        'watch_on' => 'Observation activée',
        'watch_off' => 'Observation arrêtée',
        'signup_block' => 'Inscriptions freinées',
        'signup_trap' => 'Champ invisible rempli',
        'signup_repeat' => 'Formulaire déjà utilisé',
        'signup_invalid' => 'Formulaire invalide ou expiré',
        'signup_pattern' => 'Inscription rapide et répétée',
        'agent' => 'Client automatisé déclaré',
        'profile_limit' => 'Consultations de profils limitées',
        'ad_limit' => 'Consultations d’annonces limitées',
        'search_limit' => 'Recherches de membres limitées',
        'contact_limit' => 'Prises de contact limitées',
        'proposal_limit' => 'Propositions limitées',
    ];

    // Distinct kinds, never a count of retries. Observation itself is not a signal.
    public const SIGNALS = [
        'signup_pattern', 'agent', 'profile_limit', 'ad_limit', 'search_limit', 'contact_limit', 'proposal_limit',
    ];

    public const SIGNUP_BLOCKS = ['signup_block', 'signup_trap', 'signup_repeat', 'signup_invalid'];

    public static function record(?int $id, string $kind): void
    {
        if (! isset(self::LABELS[$kind])) {
            throw new \InvalidArgumentException('Unknown account event');
        }

        $now = now('UTC');
        try {
            DB::table('account_guard_minutes')->upsert([[
                'bucket' => ($id ?? 0).':'.$kind.':'.$now->format('YmdHi'),
                'user_id' => $id,
                'kind' => $kind,
                'hits' => 1,
                'last_at' => $now,
            ]], ['bucket'], ['last_at', 'hits' => DB::raw('account_guard_minutes.hits + 1')]);
        } catch (QueryException $error) {
            // Only explicit changes to observation require an atomic audit entry.
            if (in_array($kind, ['watch_on', 'watch_off'], true)) {
                throw $error;
            }
            report($error);
        }
    }

    /** Successful, sensitive actions only. Never log the destination or text. */
    public static function activity(Request $request, string $kind): void
    {
        $member = $request->user();
        if (! $member || $member->isAdmin()) {
            return;
        }

        if (AutomatedTraffic::forRequest($request)) {
            self::record($member->id, 'agent');
        }
        try {
            if (self::watch($member->id)) {
                self::record($member->id, $kind);
            }
        } catch (QueryException $error) {
            report($error);
        }
    }

    public static function watch(int $id): ?object
    {
        return DB::table('account_observations')->where('user_id', $id)
            ->where('expires_at', '>', now('UTC'))->first();
    }

    public static function observe(User $member, bool $enabled, ?int $actorId): void
    {
        DB::transaction(function () use ($member, $enabled, $actorId) {
            $target = User::whereKey($member->id)->lockForUpdate()->firstOrFail();
            abort_if($target->isAdmin(), 403);
            if ((bool) self::watch($target->id) === $enabled) {
                return;
            }

            $watch = DB::table('account_observations');
            if ($enabled) {
                $now = now('UTC');
                $watch->updateOrInsert(['user_id' => $target->id], [
                    'started_at' => $now, 'expires_at' => $now->copy()->addDays(30), 'started_by' => $actorId,
                ]);
            } else {
                $watch->where('user_id', $target->id)->delete();
            }
            self::record($target->id, $enabled ? 'watch_on' : 'watch_off');
        });
    }

    public static function prune(): void
    {
        DB::table('account_guard_minutes')->where('last_at', '<', now('UTC')->subHours(48))->delete();
        DB::table('account_observations')->where('expires_at', '<=', now('UTC'))->delete();
    }
}
