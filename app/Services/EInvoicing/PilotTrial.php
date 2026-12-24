<?php

namespace App\Services\EInvoicing;

use App\Models\SuperPdpConnection;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PilotTrial
{
    public const SCOPES = [
        'connect' => 'Vérification SUPER PDP', 'send' => 'Envoi', 'receive' => 'Réception',
        'reply' => 'Réponses aux fournisseurs', 'report' => 'E-reporting',
    ];

    public const STATES = [
        'invited' => 'Invitation en attente', 'missed' => 'Invitation expirée', 'closed' => 'Participation déclinée ou arrêtée',
        'paused' => 'Pilote suspendu', 'active' => 'Essai en cours', 'expired' => 'Essai terminé', 'changed' => 'Profil à vérifier',
    ];

    public static function find(User $user): ?object
    {
        return $user->exists ? DB::table('einvoice_trials')->where('user_id', $user->id)->first() : null;
    }

    public static function state(object $trial, User $user): string
    {
        return match (true) {
            $trial->closed_at !== null => 'closed',
            ! PilotAdmission::matches($user, $trial) => 'changed',
            ! $trial->accepted_at && CarbonImmutable::parse($trial->invited_at)->addDays(14)->lte(now()) => 'missed',
            $trial->ends_at && CarbonImmutable::parse($trial->ends_at)->lte(now()) => 'expired',
            $trial->paused_at !== null => 'paused',
            ! $trial->accepted_at => 'invited',
            default => 'active',
        };
    }

    public static function invite(User $actor, User $member, string $siret): void
    {
        abort_unless($actor->isPrincipalAdmin(), 403);
        try {
            DB::transaction(function () use ($actor, $member, $siret) {
                $user = User::lockForUpdate()->findOrFail($member->id);
                $siren = substr($siret, 0, 9);
                $identity = ['user_id' => $user->id, 'siren' => $siren, 'siret' => $siret];
                if (! PilotAdmission::matches($user, (object) $identity)
                    || in_array((string) $user->id, PartnerAccess::pilotIds(), true)
                    || PartnerAccess::privatePilot($user) || PartnerAccess::publisher($user)
                    || SuperPdpConnection::where('siren', $siren)->orWhere('user_id', $user->id)->exists()
                    || DB::table('einvoice_admissions')->where('siren', $siren)->exists()) {
                    throw new DomainException('Vérifiez le compte professionnel, son e-mail, son SIRET et les raccordements existants.');
                }
                $id = DB::table('einvoice_trials')->insertGetId($identity + ['invited_at' => now(), 'revision' => (string) Str::uuid()]);
                self::log($id, $actor, 'invite');
            });
        } catch (UniqueConstraintViolationException) {
            throw new DomainException('Cette entreprise ou ce compte a déjà reçu son invitation.');
        }
    }

    /** Serialize decisions with the provider jobs. A new decision invalidates old approvals and pending OAuth returns. */
    public static function decide(User $actor, User $member, array $data): void
    {
        $action = $data['action'];
        $personal = in_array($action, ['accept', 'decline', 'leave'], true);
        abort_unless($personal ? $actor->is($member) : $actor->isPrincipalAdmin(), 403);
        app(PartnerAccess::class)->exclusive($member, function () use ($member, $actor, $action, $data) {
            DB::transaction(function () use ($member, $actor, $action, $data) {
                $user = User::lockForUpdate()->findOrFail($member->id);
                $trial = DB::table('einvoice_trials')->where('user_id', $user->id)->lockForUpdate()->first();
                abort_unless($trial, 404);
                $state = self::state($trial, $user);
                $valid = match ($action) {
                    'accept', 'decline' => $state === 'invited',
                    'leave' => in_array($state, ['active', 'paused', 'changed'], true),
                    'pause' => in_array($state, ['active', 'invited', 'changed'], true),
                    'resume' => $state === 'paused',
                    'plan' => $state === 'active',
                    default => false,
                };
                if (! $valid || $trial->revision !== $data['revision']) {
                    throw new DomainException('La situation a changé. Rechargez votre espace pilote.');
                }
                $changes = ['revision' => (string) Str::uuid()];
                if ($action === 'accept') {
                    $changes += ['accepted_at' => now(), 'ends_at' => now()->addDays(30)];
                } elseif ($action === 'plan') {
                    $rights = array_values(array_intersect(array_keys(self::SCOPES), $data['permissions'] ?? []));
                    $limit = (int) $data['limit_cents'];
                    if ($limit < $trial->reserved_cents || ($rights && ! in_array('connect', $rights, true))
                        || (in_array('reply', $rights, true) && ! in_array('receive', $rights, true))
                        || (in_array('report', $rights, true) && ! in_array('send', $rights, true))) {
                        throw new DomainException('Prévoyez la vérification, la réception pour répondre, l’envoi pour déclarer et couvrez les réservations existantes.');
                    }
                    $changes += ['permissions' => json_encode($rights), 'limit_cents' => $limit];
                } elseif ($action === 'resume') {
                    $changes['paused_at'] = null;
                } else {
                    $changes[$action === 'pause' ? 'paused_at' : 'closed_at'] = now();
                    $changes['permissions'] = '[]';
                }
                if (($link = PartnerAccess::link($user)) && $trial->accepted_at) {
                    PartnerGrants::close($actor, $link);
                }
                DB::table('einvoice_trials')->where('id', $trial->id)->update($changes);
                self::log($trial->id, $actor, $action, json_encode(array_intersect_key($changes, array_flip(['revision','permissions','limit_cents']))));
            });
        });
    }

    public static function log(int $id, User $actor, string $action, ?string $detail = null, int $cents = 0): void
    {
        DB::table('einvoice_trial_events')->insert([
            'trial_id' => $id, 'actor_id' => $actor->id, 'action' => $action,
            'detail' => $detail, 'cents' => $cents, 'created_at' => now(),
        ]);
    }

    public static function permits(User $user, string $scope, ?object $trial = null): bool
    {
        $trial ??= self::find($user);
        if (! $trial) {
            return true;
        }

        return config('einvoicing.partner.trial_network') === true && self::state($trial, $user) === 'active'
            && $trial->limit_cents > 0 && in_array($scope, json_decode($trial->permissions, true), true);
    }

    /** Reserve before the external action, never release an uncertain result or re-count the same document. */
    public static function reserve(User $user, string $scope, string $key): void
    {
        if (! self::find($user)) {
            return;
        }
        DB::transaction(function () use ($user, $scope, $key) {
            $trial = DB::table('einvoice_trials')->where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            if (! self::permits($user, $scope, $trial)) {
                throw new DomainException('Cette opération est fermée pour le pilote.');
            }
            $detail = hash('sha256', $key);
            if (DB::table('einvoice_trial_events')->where(['trial_id' => $trial->id, 'action' => $scope, 'detail' => $detail])->exists()) {
                return;
            }
            $pool = DB::table('einvoice_trial_budget')->where('id', 1)->lockForUpdate()->firstOrFail();
            $month = now('Europe/Paris')->format('Y-m');
            $used = $pool->month === $month ? $pool->reserved_cents : 0;
            $cost = $scope === 'connect' ? 200 : 1;
            if ($trial->reserved_cents + $cost > $trial->limit_cents || $used + $cost > PartnerCommerce::rules()['budget']) {
                throw new DomainException('Plafond du pilote atteint. Contactez Prokejem avant de poursuivre.');
            }
            DB::table('einvoice_trial_budget')->where('id', 1)->update(['month' => $month, 'reserved_cents' => $used + $cost]);
            DB::table('einvoice_trials')->where('id', $trial->id)->increment('reserved_cents', $cost);
            self::log($trial->id, $user, $scope, $detail, $cost);
        });
    }
}
