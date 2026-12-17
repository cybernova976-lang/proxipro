<?php

namespace App\Services;

use App\Models\ProInvoice;
use App\Models\ProQuote;
use App\Models\User;
use App\Support\PlatformFeatures;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Shared creation and issue rules for the document trial and existing Premium plans. */
class CommercialDocumentAllowance
{
    public const QUOTE = 'quote';

    public const INVOICE = 'invoice';

    /** Phrase neutre quand l'abonnement Premium n'est pas encore ouvert à la souscription. */
    public const SUBSCRIPTIONS_CLOSED = 'L’abonnement n’est pas encore ouvert.';

    /** Texte du filigrane en diagonale sur les PDF de la version gratuite. */
    public const FREE_WATERMARK = 'PROKEJEM · VERSION GRATUITE';

    /** Ligne ajoutée au pied de page des PDF de la version gratuite. */
    public const FREE_FOOTER = 'Document créé avec la version gratuite de Prokejem — prokejem.fr';

    public function for(User $user, string $type): array
    {
        $access = DocumentAccess::for($user);

        return $access + ['type' => $type, 'can_create' => ! $access['readonly']];
    }

    public function canCreate(User $user, string $type): bool
    {
        return ! DocumentAccess::for($user)['readonly'];
    }

    /** Nombre de documents créés dans l’espace Pro hors avoirs et imports depuis Outils. */
    public function used(User $user, string $type): int
    {
        return $this->countedDocuments($user, $type)->count();
    }

    public function canIssue(User $user, ProQuote|ProInvoice $document): bool
    {
        return ! DocumentAccess::for($user)['readonly'];
    }

    /**
     * LA règle du filigrane « version gratuite » : c'est le seul endroit à modifier
     * pour la changer. Les vues PDF, les formulaires et les fiches l'interrogent.
     *
     *  - Avec un document : son PDF porte-t-il le filigrane aujourd'hui ? Oui si son
     *    auteur n'a pas de Premium actif au moment du rendu ET si le document n'a
     *    pas été émis pendant une période Premium (un document émis sous Premium
     *    reste propre pour toujours). Un avoir suit la même règle. Un brouillon ne
     *    porte que son filigrane « BROUILLON » : jamais deux filigranes superposés.
     *  - Sans document : un document que ce membre émettrait maintenant le
     *    porterait-il ? C'est la question des formulaires de création.
     */
    public function carriesFreeWatermark(User $owner, ProQuote|ProInvoice|null $document = null): bool
    {
        if ($document !== null && ($document->status === 'draft' || $document->issued_with_premium || $document->tool_document_id)) {
            return false;
        }

        return ! $owner->hasActiveProSubscription();
    }

    /**
     * Attribut à enregistrer en même temps que le numéro définitif d'un document :
     * il retient que l'émission a eu lieu pendant une période Premium.
     *
     * @return array{issued_with_premium: bool}
     */
    public function issueStamp(User $owner): array
    {
        return ['issued_with_premium' => $owner->hasActiveProSubscription()];
    }

    public function subscriptionsOpen(): bool
    {
        return PlatformFeatures::proSubscriptionsEnabled();
    }

    public function limitReachedMessage(string $type): string
    {
        return 'Votre essai est terminé. Vos devis et factures restent en lecture seule. '
            .($this->subscriptionsOpen() ? 'Choisissez votre abonnement pour continuer.' : self::SUBSCRIPTIONS_CLOSED);
    }

    public function issueRefusedMessage(string $type): string
    {
        return $this->limitReachedMessage($type);
    }

    private function countedDocuments(User $user, string $type): HasMany|Builder
    {
        return $type === self::QUOTE
            ? $user->proQuotes()->whereNull('tool_document_id')
            : $user->proInvoices()->whereNull('tool_document_id')->where('kind', '!=', ProInvoice::KIND_CREDIT_NOTE);
    }
}
