<?php

namespace App\Services\EInvoicing;

use App\Models\PublisherWorkspace;
use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use App\Models\VerificationWorkspace;
use App\Notifications\EInvoiceNotice;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Local selection only. An admission never replaces the network switches or a direction-specific grant. */
final class PilotAdmission
{
    public static function current(User $user): ?object
    {
        return DB::table('einvoice_admissions')->where('user_id', $user->id)->first();
    }

    private static function protectedCompany(string $siren): bool
    {
        return $siren === substr((string) PublisherWorkspace::registeredSiret(), 0, 9)
            || VerificationWorkspace::where('siren', $siren)->exists()
            || PublisherWorkspace::where('siret', 'like', $siren.'%')->exists();
    }

    public static function matches(User $user, ?object $row): bool
    {
        return $row && $user->is_active && $user->email_verified_at && ! $user->isAdmin()
            && $row->user_id == $user->id && $row->siren === PartnerAccess::siren($user)
            && $row->siret === preg_replace('/\s+/', '', (string) $user->siret)
            && ! self::protectedCompany($row->siren);
    }

    public static function eligible(User $user): bool
    {
        $row = self::current($user);

        return $row?->connection_id && self::matches($user, $row)
            && Link::where('user_id', $user->id)->whereKey($row->connection_id)
                ->where('siren', $row->siren)->whereNull('disabled_at')->exists();
    }

    public static function decide(User $actor, User $candidate, array $data): void
    {
        if (! $actor->isPrincipalAdmin() || $actor->is($candidate)) {
            throw new DomainException('Décision réservée à l’administrateur principal.');
        }

        app(PartnerAccess::class)->exclusive($candidate, function () use ($candidate, $data, $actor) {
            try {
                DB::transaction(function () use ($candidate, $data, $actor) {
                    $user = User::lockForUpdate()->findOrFail($candidate->id);
                    $siren = PartnerAccess::siren($user);
                    $siret = preg_replace('/\s+/', '', (string) $user->siret);
                    $action = $data['action'];
                    $ref = $data['previous'];
                    $row = self::current($user);
                    if (! $siren || $siret !== $data['siret'] || PartnerAccess::privatePilot($user)
                        || PartnerAccess::publisher($user) || in_array((string) $user->id, PartnerAccess::staticIds(), true)) {
                        throw new DomainException('Ce compte ou son SIRET ne peut pas être modifié ici.');
                    }
                    if (in_array($action, ['select', 'decline'], true)) {
                        $request = PartnerOnboarding::current($user);
                        if ($row || $request?->stage !== 'requested' || $request->application_ref !== $ref
                            || ! PartnerOnboarding::canApply($user)) {
                            throw new DomainException('La demande a changé. Actualisez les candidatures.');
                        }
                        if ($action === 'select') {
                            if (self::protectedCompany($siren) || Link::where('siren', $siren)->exists()
                                || User::whereIn('id', PartnerAccess::staticIds())->whereRaw("substr(replace(siret, ' ', ''), 1, 9) = ?", [$siren])->exists()) {
                                throw new DomainException('Cette entreprise possède déjà un espace réservé ou une connexion. Vérifiez le SIRET.');
                            }
                            DB::table('einvoice_admissions')->insert([
                                'user_id' => $user->id, 'siren' => $siren, 'siret' => $siret, 'application_ref' => $ref,
                                'version' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now(),
                            ]);
                        }
                        $selected = $action === 'select';
                        PartnerOnboarding::save($user, $selected ? 'selected' : 'declined');
                        $user->notify(new EInvoiceNotice($selected ? 'Accès pilote en vérification seule' : 'Candidature au pilote non retenue', pilot: true));
                    } else {
                        $link = PartnerAccess::link($user);
                        if (! $row || $row->version !== $ref || ! self::matches($user, $row)
                            || ! $link || (int) $link->id !== (int) ($data['connection'] ?? 0)
                            || ($action === 'prepare' && (! PartnerAccess::verified($user, $link) || self::eligible($user)))
                            || ($action === 'restrict' && ! $row->connection_id)
                            || ! in_array($action, ['prepare', 'restrict'], true)) {
                            throw new DomainException('Vérifiez la dernière décision, la connexion et l’identité de l’entreprise.');
                        }
                        PartnerGrants::close($actor, $link);
                        DB::table('einvoice_admissions')->where('user_id', $user->id)->update([
                            'connection_id' => $action === 'prepare' ? $link->id : null,
                            'version' => (string) Str::uuid(), 'updated_at' => now(),
                        ]);
                        $ref = $row->application_ref;
                    }
                    DB::table('einvoice_admission_events')->insert([
                        'user_id' => $user->id, 'actor_id' => $actor->id, 'action' => $action,
                        'application_ref' => $ref, 'created_at' => now(),
                    ]);
                });
            } catch (UniqueConstraintViolationException) {
                throw new DomainException('Ce SIREN est déjà réservé. Vérifiez les comptes associés.');
            }
        });
    }
}
