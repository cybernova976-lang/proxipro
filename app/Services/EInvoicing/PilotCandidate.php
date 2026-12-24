<?php

namespace App\Services\EInvoicing;

use App\Models\PublisherWorkspace;
use App\Models\SuperPdpConnection;
use App\Models\User;
use App\Services\CompanyRegister;
use App\Support\FrenchRegistration;

final class PilotCandidate
{
    /** No authorization, invitations, access changes or partner requests here. */
    public static function assess(string $siret): array
    {
        $siret = preg_replace('/\s+/', '', $siret);
        if (strlen($siret) !== 14 || ! FrenchRegistration::valid($siret)) {
            return ['status' => 'invalid'];
        }
        $entry = CompanyRegister::lookup($siret);
        if ($entry['status'] !== 'active') {
            return ['status' => $entry['status']];
        }
        $company = $entry['company'];
        $profiles = User::whereRaw("REPLACE(siret, ' ', '') = ?", [$siret])
            ->get(['id', 'role', 'account_type', 'is_active', 'email_verified_at', 'business_type', 'professional_form']);
        $admins = $profiles->filter(fn ($user) => $user->isAdmin());
        $spaces = $profiles->reject(fn ($user) => $user->isAdmin());
        $only = $spaces->count() === 1 ? $spaces->first() : null;
        $matches = static fn (User $user) => match ($company['category']) {
            'ei' => $user->isIndividualBusiness() || $user->isAutoEntrepreneur(),
            'entreprise' => $user->isEntreprise() && ! $user->isIndividualBusiness(),
            default => false,
        };
        $separate = $only && $only->is_active && $only->email_verified_at && $only->isProfessionnel();
        $aligned = $separate && $matches($only);
        $publisher = substr((string) PublisherWorkspace::registeredSiret(), 0, 9) === $company['siren'];
        $connected = SuperPdpConnection::where('siren', $company['siren'])->exists();
        $next = match (true) {
            $publisher => 'Ce SIREN correspond à l’éditeur. Consultez le pilote privé existant.',
            $connected => 'Une liaison existe déjà pour ce SIREN. Vérifiez son état avant toute autre démarche.',
            $spaces->isEmpty() => 'Prévoir un espace professionnel distinct avec une adresse privée contrôlée par le représentant.',
            $spaces->count() > 1 => 'Plusieurs profils existent. Confirmez le bon titulaire avant de continuer.',
            ! $separate => 'Vérifier le compte professionnel distinct, son activation et la confirmation de son e-mail.',
            ! $aligned => 'Faire confirmer la forme juridique par le représentant sur son espace professionnel.',
            default => 'Faire confirmer le titulaire et son mandat avant de demander une vérification seule.',
        };

        return [
            'status' => 'active', 'legal' => $company['legal'], 'name' => $company['name'],
            'admin' => $admins->isNotEmpty(), 'separate' => $separate, 'aligned' => $aligned,
            'ei' => $company['category'] === 'ei', 'connected' => $connected,
            'admin_discrepancy' => $company['category'] !== null && $admins->contains(fn ($admin) => ! $matches($admin)),
            'next' => $next,
        ];
    }
}
