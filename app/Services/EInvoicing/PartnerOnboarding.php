<?php

namespace App\Services\EInvoicing;

use App\Models\User;
use App\Notifications\EInvoicePilotAlert;
use App\Services\DocumentAccess;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Local milestones only. OAuth credentials and provider messages never enter this table. */
final class PartnerOnboarding
{
    public const MINUTES = 15;

    public const GOALS = ['send' => 'Envoyer des factures', 'receive' => 'Recevoir des factures', 'both' => 'Envoyer et recevoir'];

    public const LABELS = [
        'requested' => 'Demande de participation',
        'selected' => 'Accès en vérification seule',
        'declined' => 'Candidature non retenue',
        'started' => 'Retour de SUPER PDP attendu',
        'expired' => 'Lien expiré',
        'cancelled' => 'Autorisation interrompue',
        'interrupted' => 'Connexion à reprendre',
        'linked' => 'Connexion enregistrée',
        'check_failed' => 'Dernier contrôle interrompu',
    ];

    public static function current(User $user): ?object
    {
        $row = DB::table('einvoice_onboardings')->where('user_id', $user->id)
            ->where('siren', PartnerAccess::siren($user))->first();
        if ($row) {
            $row->until = Carbon::parse($row->updated_at)->addMinutes(self::MINUTES);
            if ($row->stage === 'started' && $row->until->isPast()) {
                $row->stage = 'expired';
            }
        }

        return $row;
    }

    public static function canApply(User $user): bool
    {
        return $user->is_active && ! $user->isAdmin() && $user->email_verified_at && PartnerAccess::siren($user)
            && ! in_array((string) $user->id, PartnerAccess::pilotIds(), true)
            && ! PartnerAccess::link($user) && ! PartnerAccess::privatePilot($user) && ! PartnerAccess::publisher($user)
            && ! DocumentAccess::for($user)['readonly'];
    }

    public static function apply(User $user, bool $withdraw, ?string $goal = null, bool $assistance = false): void
    {
        DB::transaction(function () use ($user, $withdraw, $goal, $assistance) {
            $profile = User::lockForUpdate()->findOrFail($user->id);
            self::updateApplication($profile, $withdraw, $goal, $assistance);
        });
    }

    private static function updateApplication(User $user, bool $withdraw, ?string $goal, bool $assistance): void
    {
        if (! self::canApply($user)) {
            throw new DomainException('Vérifiez votre e-mail et votre profil professionnel avant de demander un accès.');
        }
        if ($withdraw) {
            DB::table('einvoice_onboardings')->where('user_id', $user->id)->where('stage', 'requested')->delete();
        } elseif (self::current($user)?->stage !== 'requested') {
            self::save($user, 'requested');
            DB::table('einvoice_onboardings')->where('user_id', $user->id)->update([
                'goal' => $goal, 'assistance' => $assistance, 'application_ref' => (string) Str::uuid(),
            ]);
            $principal = config('admin.principal_admin.email');
            if (filled($principal)) {
                User::where('email', $principal)->first()?->notify(new EInvoicePilotAlert(application: true));
            }
        }
    }

    public static function save(User $user, string $stage): ?string
    {
        $id = $stage === 'started' ? (string) Str::uuid() : null;
        DB::table('einvoice_onboardings')->upsert([[
            'user_id' => $user->id, 'siren' => PartnerAccess::siren($user), 'stage' => $stage,
            'updated_at' => now(), 'attempt' => $id,
        ]], ['user_id']);

        return $id;
    }

    /** Reject superseded attempts, including those from another browser. */
    public static function consume(User $user, ?string $attempt, string $stage): bool
    {
        return $attempt && DB::table('einvoice_onboardings')->where('user_id', $user->id)
            ->where('stage', 'started')->where('attempt', $attempt)
            ->update(['stage' => $stage, 'attempt' => null, 'updated_at' => now()]) === 1;
    }

    public static function clear(User $user): void
    {
        DB::table('einvoice_onboardings')->where('user_id', $user->id)->delete();
    }
}
