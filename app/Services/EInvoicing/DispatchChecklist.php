<?php

namespace App\Services\EInvoicing;

use App\Models\ElectronicDocument as Document;
use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use App\Services\DocumentAccess;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class DispatchChecklist
{
    /** No new lookup or validation bill. The last directory result expires after ten minutes. */
    public static function inspect(User $user, Document $doc, ?Link $link, ?array $review, bool $sending): array
    {
        $error = null;
        try {
            app(PartnerDelivery::class)->preflight($user, $doc);
        } catch (DomainException $e) {
            $error = $e->getMessage();
        } catch (ModelNotFoundException|DecryptException $e) {
            $error = 'Original indisponible. Gardez cette copie et contactez l’assistance avec la référence du dossier.';
        }
        $profile = $user->is_active && ! $user->isAdmin() && $user->email_verified_at
            && PartnerAccess::siren($user) && ! DocumentAccess::for($user)['readonly'];
        $verified = PartnerAccess::verified($user, $link);
        $access = match (true) {
            $sending => null,
            ! $verified => 'Terminez le raccordement ou consultez votre demande de participation.',
            PartnerAccess::verificationOnly($user) => 'Entreprise en vérification seule. Aucun envoi réel autorisé.',
            config('einvoicing.partner.send') !== true => 'Dépôt fermé sur Prokejem. Conservez votre copie en attendant son ouverture.',
            ! PartnerCommerce::access($user)['included'] => 'Consultez les fonctions incluses dans votre formule.',
            default => 'L’autorisation d’envoi de cette entreprise reste à confirmer par Prokejem.',
        };
        $address = $doc->metadata['address'] ?? '';
        $active = $review && isset($review['entries'][$address]);
        $canReview = $profile && $verified && $sending && ! $error;

        return [
            'canReview' => $canReview,
            'items' => [
                'Compte professionnel' => $profile ? null : 'Vérifiez votre e-mail, votre SIRET et votre accès en écriture.',
                'Identité et entreprise' => $verified ? null : 'Consultez « Mon entreprise » pour reprendre la vérification.',
                'Facture et client' => $error,
                'Droit de dépôt' => $access,
                'Adresse du client' => $active && $canReview ? null : (! $canReview
                    ? 'Contrôle dans l’annuaire disponible après validation des étapes précédentes.'
                    : ($review ? 'Choisissez une adresse active ou contactez le client.' : 'Interrogez l’annuaire avant de confirmer l’envoi.')),
            ],
        ];
    }
}
