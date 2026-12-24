<?php

namespace App\Services\EInvoicing;

use App\Models\PublisherWorkspace;
use App\Models\SuperPdpConnection;
use App\Models\User;
use App\Models\VerificationWorkspace;
use App\Services\CompanyRegister;
use App\Support\FrenchRegistration;

final class PilotCandidate
{
    /** Compare local identities and connection records. Never fetch invoice or token contents. */
    public static function isolation(VerificationWorkspace $space): array
    {
        $selected = in_array($space->selection(), config('einvoicing.partner.pilot_ids', []), true);
        $main = PublisherWorkspace::where('siret', PublisherWorkspace::registeredSiret())->first();
        $first = $main?->user_id ? User::find($main->user_id) : null;
        $second = $space->user_id ? User::find($space->user_id) : null;
        $a = $first ? PartnerAccess::link($first) : null;
        $b = $second ? PartnerAccess::link($second) : null;
        $primary = $first && PartnerAccess::verified($first, $a);
        $active = $second && $space->matches($second);
        $verified = $active && PartnerAccess::verified($second, $b);
        $limited = $active && PartnerAccess::verificationOnly($second) && ! $b?->request_reception && ! $b?->auto_sync;
        $isolated = $primary && $verified && $first->id !== $second->id && $a->id !== $b->id
            && $a->company_id !== $b->company_id && $a->siren !== $b->siren
            && ! PartnerAccess::verified($first, $b) && ! PartnerAccess::verified($second, $a);
        $next = match (true) {
            ! $selected => 'Réservation hors de la sélection du serveur. Aucun accès à SUPER PDP.',
            ! $space->activated_at && ! $space->invited_email => 'Espace réservé. Invitation à envoyer au représentant.',
            ! $space->activated_at && (! $space->expires_at?->isFuture() || $space->failures >= 5) => 'Code expiré ou bloqué. Renouveler à la même adresse.',
            ! $space->activated_at => 'Invitation en attente. Seul le destinataire peut activer son espace privé.',
            ! $active || ! $limited || ! PartnerAccess::enabled($second) => 'Vérification suspendue. Contrôlez le profil privé et sa sélection.',
            ! $b => 'Espace activé. Le représentant peut maintenant autoriser la liaison chez SUPER PDP.',
            ! $verified => 'Vérification de la liaison à terminer dans l’espace de l’entreprise.',
            ! $isolated => 'Vérification de la séparation des deux liaisons à reprendre.',
            default => 'Deux entreprises distinctes confirmées. Ce pilote reste en vérification seule.',
        };

        return compact('selected', 'active', 'primary', 'verified', 'limited', 'isolated', 'next');
    }

    public static function alignedForm(User $user, bool $individual): bool
    {
        return $individual
            ? ($user->isIndividualBusiness() || $user->isAutoEntrepreneur())
            : ($user->isEntreprise() && ! $user->isIndividualBusiness());
    }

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
        $matches = static fn (User $user) => in_array($company['category'], ['ei', 'entreprise'], true)
            && self::alignedForm($user, $company['category'] === 'ei');
        $separate = $only && $only->is_active && $only->email_verified_at && $only->isProfessionnel();
        $aligned = $separate && $matches($only);
        $publisher = substr((string) PublisherWorkspace::registeredSiret(), 0, 9) === $company['siren'];
        $connected = SuperPdpConnection::where('siren', $company['siren'])->exists();
        $workspace = VerificationWorkspace::where('siret', $siret)->first();
        $check = $workspace ? self::isolation($workspace) : null;
        $next = match (true) {
            $publisher => 'Ce SIREN correspond à l’éditeur. Consultez le pilote privé existant.',
            $check !== null => $check['next'],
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
            'next' => $next, 'check' => $check,
        ];
    }
}
