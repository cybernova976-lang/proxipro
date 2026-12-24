<?php

namespace App\Services\EInvoicing;

use App\Mail\PublisherInvitation;
use App\Models\BlockedEmail;
use App\Models\PublisherWorkspace as Workspace;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class PublisherOnboarding
{
    private function ensureUnused(string $siret, ?string $email): void
    {
        if ($email && (BlockedEmail::isBlocked($email) || User::withTrashed()->whereRaw('LOWER(TRIM(email)) = ?', [$email])->exists())) {
            throw new DomainException('Adresse indisponible. Aucun compte existant ne sera repris.');
        }
        foreach (User::withTrashed()->whereNotNull('siret')->select('id', 'siret')->lazyById() as $user) {
            if (preg_replace('/\D/', '', $user->siret) === $siret) {
                throw new DomainException('Ce SIRET est déjà associé à un compte. Aucun rattachement automatique.');
            }
        }
    }

    /** A reservation is not a login. Only the recipient can create a new account. */
    public function reserve(): Workspace
    {
        $identity = Workspace::identity();
        $existing = Workspace::where('siret', $identity['siret'])->first();
        if ($existing) {
            return $existing;
        }
        $this->ensureUnused($identity['siret'], null);

        return Workspace::forceCreate($identity);
    }

    public function invite(Workspace $space, string $address, bool $resend): void
    {
        $email = BlockedEmail::normalize($address);
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            throw new DomainException('Adresse d’invitation invalide.');
        }
        if (app()->isProduction() && (! str_starts_with(config('app.url'), 'https://')
            || config('mail.mailers.'.config('mail.default').'.transport') !== 'smtp')) {
            throw new DomainException('Vérifiez le serveur de messagerie et l’adresse HTTPS de Prokejem.');
        }
        $code = (string) random_int(10000000, 99999999);
        DB::transaction(function () use ($space, $email, $resend, $code) {
            $row = Workspace::lockForUpdate()->findOrFail($space->id);
            if ($row->activated_at || $row->user_id || $row->siret !== Workspace::registeredSiret()
                || ($row->invited_email !== null && (! $resend || $row->invited_email !== $email))) {
                throw new DomainException('Espace déjà attribué. Un nouvel envoi est réservé à l’invitation initiale en attente.');
            }
            $this->ensureUnused($row->siret, $email);
            $row->forceFill(['invited_email' => $email, 'code_hash' => Hash::make($code),
                'expires_at' => now()->addDay(), 'failures' => 0])->save();
        });
        try {
            if (! Mail::to($email)->send(new PublisherInvitation($code, $space->company_name))) {
                throw new DomainException;
            }
        } catch (Throwable) {
            throw new DomainException('Envoi non confirmé. Vérifiez la messagerie avant de renouveler l’invitation.');
        }
    }

    public function activate(string $email, #[\SensitiveParameter] string $code, #[\SensitiveParameter] string $password, ?string $ip): ?User
    {
        return DB::transaction(function () use ($email, $code, $password, $ip) {
            $space = Workspace::where('siret', Workspace::registeredSiret())->lockForUpdate()->first();
            if (! $space || $space->user_id || $space->activated_at || ! $space->code_hash
                || ! $space->expires_at?->isFuture() || $space->failures >= 5
                || $space->invited_email !== BlockedEmail::normalize($email)) {
                return null;
            }
            if (! Hash::check($code, $space->code_hash)) {
                $space->increment('failures');

                return null;
            }
            if ($space->only(array_keys(Workspace::identity())) !== Workspace::identity()) {
                throw new DomainException('Les informations du siège ont changé.');
            }
            $this->ensureUnused($space->siret, $space->invited_email);
            $user = User::forceCreate(Workspace::identity() + [
                'name' => $space->company_name, 'email' => $space->invited_email, 'email_verified_at' => now(),
                'password' => Hash::make($password), 'role' => 'user', 'is_active' => true,
                'account_type' => 'professionnel', 'business_type' => 'entreprise',
                'user_type' => 'particulier', 'is_service_provider' => false, 'profile_public' => false,
                'show_email' => false, 'show_phone' => false, 'newsletter_subscribed' => false,
                'pro_terms_accepted_at' => now(), 'pro_terms_ip' => $ip, 'pro_terms_version' => config('legal.pro_terms_version'),
            ]);
            $user->acceptCurrentTerms($ip, 'publisher');
            $space->forceFill(['user_id' => $user->id, 'activated_at' => now(), 'code_hash' => null, 'expires_at' => null])->save();

            return $user;
        });
    }
}
