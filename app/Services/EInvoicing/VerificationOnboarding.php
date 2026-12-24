<?php

namespace App\Services\EInvoicing;

use App\Mail\PublisherInvitation;
use App\Models\BlockedEmail;
use App\Models\PublisherWorkspace;
use App\Models\SuperPdpConnection;
use App\Models\User;
use App\Models\VerificationWorkspace as Workspace;
use App\Services\CompanyRegister;
use App\Support\FrenchRegistration;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** An operator prepares one private invitation. Only its recipient can create a separate account. */
final class VerificationOnboarding
{
    private function confirmEligible(string $siret, ?string $login = null): void
    {
        if (strlen($siret) !== 14 || ! FrenchRegistration::valid($siret)
            || substr($siret, 0, 9) === substr((string) PublisherWorkspace::registeredSiret(), 0, 9)
            || SuperPdpConnection::where('siren', substr($siret, 0, 9))->exists()) {
            throw new DomainException('SIRET non admissible ou entreprise déjà reliée.');
        }
        // Only the single incumbent administrator can coexist with this new private profile.
        $profiles = User::withTrashed()->whereRaw("REPLACE(siret, ' ', '') = ?", [$siret])
            ->get(['id', 'role', 'is_active', 'deleted_at']);
        $admin = $profiles->first();
        if ($profiles->count() !== 1 || ! $admin->isAdmin() || $admin->trashed() || ! $admin->is_active) {
            throw new DomainException('Le profil existant doit être vérifié. Aucun compte ne sera remplacé.');
        }
        if ($login === null) {
            return;
        }
        if (! filter_var($login, FILTER_VALIDATE_EMAIL) || strlen($login) > 254 || BlockedEmail::isBlocked($login)
            || User::withTrashed()->whereRaw('LOWER(TRIM(email)) = ?', [$login])->exists()) {
            throw new DomainException('Adresse indisponible. Aucun compte existant ne sera repris.');
        }
    }

    private function identity(string $siret): array
    {
        $entry = CompanyRegister::lookup($siret, true);
        if ($entry['status'] !== 'active') {
            throw new DomainException('Identité de l’entreprise individuelle non confirmée. Réessayez depuis la commande de préparation.');
        }

        return $entry['company'];
    }

    public function reserve(string $siret): Workspace
    {
        $existing = Workspace::where('siret', $siret)->first();
        if ($existing) {
            return $existing;
        }
        $this->confirmEligible($siret);

        return Workspace::forceCreate([
            'siret' => $siret, 'siren' => substr($siret, 0, 9), 'identity' => $this->identity($siret),
        ]);
    }

    public function invite(Workspace $space, string $address, bool $resend): void
    {
        $login = BlockedEmail::normalize($address);
        if (! in_array($space->selection(), config('einvoicing.partner.pilot_ids', []), true)
            || ! PartnerAccess::configured()) {
            throw new DomainException('La réservation doit être sélectionnée en vérification seule sur le serveur.');
        }
        if (app()->isProduction() && (! str_starts_with(config('app.url'), 'https://')
            || config('mail.mailers.'.config('mail.default').'.transport') !== 'smtp')) {
            throw new DomainException('Vérifiez la messagerie et le domaine de Prokejem.');
        }
        $code = (string) random_int(10000000, 99999999);
        $identity = $this->identity($space->siret);
        DB::transaction(function () use ($space, $identity, $login, $resend, $code) {
            $row = Workspace::lockForUpdate()->findOrFail($space->id);
            if ($row->user_id || $row->activated_at || $identity !== $row->identity
                || ($row->invited_email !== null && (! $resend || $row->invited_email !== $login))) {
                throw new DomainException('Invitation déjà attribuée ou entreprise modifiée. Vérifiez le dossier.');
            }
            $this->confirmEligible($row->siret, $login);
            $row->forceFill(['invited_email' => $login, 'code_hash' => Hash::make($code),
                'expires_at' => now()->addDay(), 'failures' => 0])->save();
        });
        try {
            if (! Mail::to($login)->send(new PublisherInvitation($code, $identity['company_name'], $space->id, $space->siret))) {
                throw new DomainException;
            }
        } catch (Throwable) {
            throw new DomainException('Envoi non confirmé. Vérifiez la réception avant de renouveler le code.');
        }
    }

    public function activate(string $id, string $email, #[\SensitiveParameter] string $code,
        #[\SensitiveParameter] string $password, ?string $ip, string $status): ?User
    {
        return DB::transaction(function () use ($id, $email, $code, $password, $ip, $status) {
            $space = Workspace::lockForUpdate()->find($id);
            if (! $space || $space->user_id || $space->activated_at || ! $space->code_hash
                || ! $space->expires_at?->isFuture() || $space->failures >= 5
                || ! in_array($status, ['ei', 'micro'], true)
                || ! in_array($space->selection(), config('einvoicing.partner.pilot_ids', []), true)
                || BlockedEmail::normalize($email) !== $space->invited_email) {
                return null;
            }
            if (! Hash::check($code, $space->code_hash)) {
                $space->increment('failures');

                return null;
            }
            $this->confirmEligible($space->siret, $space->invited_email);
            $company = $space->identity;
            if ($company['siret'] !== $space->siret || $space->siren !== substr($space->siret, 0, 9)) {
                throw new DomainException('L’établissement a changé.');
            }
            $user = User::forceCreate([
                'name' => $company['company_name'], 'email' => $space->invited_email, 'email_verified_at' => now(),
                'password' => Hash::make($password), 'role' => 'user', 'is_active' => true,
                'account_type' => 'professionnel', 'business_type' => $status === 'micro' ? 'auto_entrepreneur' : 'entreprise',
                'professional_form' => $status === 'ei' ? 'ei' : null,
                'user_type' => 'particulier', 'is_service_provider' => false, 'profile_public' => false,
                'show_email' => false, 'show_phone' => false, 'newsletter_subscribed' => false,
                'pro_terms_accepted_at' => now(), 'pro_terms_ip' => $ip, 'pro_terms_version' => config('legal.pro_terms_version'),
            ] + $company);
            $user->acceptCurrentTerms($ip, 'pilot');
            $space->forceFill(['user_id' => $user->id, 'activated_at' => now(), 'code_hash' => null,
                'expires_at' => null])->save();

            return $user;
        });
    }
}
