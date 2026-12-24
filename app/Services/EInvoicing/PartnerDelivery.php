<?php

namespace App\Services\EInvoicing;

use App\Models\ElectronicDocument as Document;
use App\Models\ProInvoice;
use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use App\Services\DocumentAccess;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use DomainException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Only verified, domestic B2B documents can enter the delegated transport. */
final class PartnerDelivery
{
    public function __construct(private PartnerAccess $access, private Cii $cii) {}

    private function parties(User $user, ProInvoice $invoice, array $route): array
    {
        $seller = Cii::siren($invoice->seller_snapshot['siret'] ?? null);
        $buyer = Cii::siren($invoice->client_registration_number);
        if (! $seller || ! $buyer || $buyer === $seller || $seller !== PartnerAccess::siren($user)
            || $invoice->user_id != $user->id || ! $invoice->exists || $invoice->client_type !== 'business'
            || ($route['route'] ?? null) !== 'invoice' || ! empty($route['public'])
            || Routing::diagnose($invoice, $route['destination'], false, $route['operation'])['route'] !== 'invoice') {
            throw new DomainException('Vérifiez les deux SIREN et le circuit. Seules les factures entre entreprises françaises sont prises en charge.');
        }
        $this->cii->check($invoice);

        return [$seller, $buyer];
    }

    public function lookup(User $user, ProInvoice $invoice, array $route): array
    {
        [, $buyer] = $this->parties($user, $invoice, $route);

        $operation = ['lookup', ['SIREN du client' => $buyer, 'Référence' => $invoice->invoice_number], $invoice->id];
        return $this->access->operate($user, 'send', $operation, function (PendingRequest $api, Link $link) use ($invoice, $buyer) {
            $entries = PartnerDirectory::recipients($api, $buyer);
            PartnerDirectory::remember($link, $invoice, $entries);

            return $entries;
        });
    }

    private function source(User $user, Document $doc, bool $lock = false): ProInvoice
    {
        if ($doc->user_id != $user->id || $doc->scope !== 'member' || $doc->circuit !== 'invoice'
            || $doc->direction !== 'out' || ! $doc->pro_invoice_id || $doc->state !== 'prepared' || $doc->remote_id) {
            throw new DomainException('Ce dossier n’est plus disponible pour un envoi. Consultez le journal.');
        }
        $meta = $doc->metadata;
        $query = $user->proInvoices();
        $invoice = ($lock ? $query->lockForUpdate() : $query)->findOrFail($doc->pro_invoice_id);
        [$seller, $buyer] = $this->parties($user, $invoice, $meta['route']);
        if ($meta['seller'] !== $seller || $meta['buyer'] !== $buyer || $meta['number'] !== $invoice->invoice_number
            || ! $meta['address'] || ! $this->cii->matchesArchive($doc, $invoice)) {
            throw new DomainException('La facture ou les données archivées ont changé. Envoi bloqué. Vérifiez le dossier.');
        }

        return $invoice;
    }

    /** Read-only checks shared by the workspace, the directory lookup and the final dispatch. */
    public function preflight(User $user, Document $doc): string
    {
        if (! $user->email_verified_at || ! $user->is_active || $user->isAdmin() || DocumentAccess::for($user)['readonly']) {
            throw new DomainException('Vérifiez votre e-mail et votre accès professionnel avant de continuer.');
        }
        try {
            $this->source($user, $doc);
        } catch (ModelNotFoundException) {
            throw new DomainException('Facture source indisponible. Vérifiez le dossier.');
        }
        $doc->verifyOriginalEvent();
        if (! $doc->verifiedXml()) {
            throw new DomainException('Le fichier XML de cette facture est absent. Vérifiez le dossier.');
        }

        return $doc->bytes();
    }

    /** Preview contains no token. Its binding is kept on the server until explicit confirmation. */
    public function review(User $user, Document $doc): array
    {
        $this->preflight($user, $doc);

        $operation = OperationApproval::document('review', $doc);
        return $this->access->operate($user, 'send', $operation, fn (PendingRequest $api, Link $link) => [
            'user' => $user->id, 'company' => $link->company_id, 'link' => $link->id, 'reference' => $doc->reference,
            'digest' => $doc->digest, 'until' => now()->addMinutes(10)->timestamp,
            'entries' => PartnerDirectory::recipients($api, $doc->metadata['buyer']),
        ]);
    }

    public function replaceAddress(User $user, Document $doc, string $address): Document
    {
        $invoice = $this->source($user, $doc);
        $entries = $this->lookup($user, $invoice, $doc->metadata['route']);
        if (! isset($entries[$address]) || $address === $doc->metadata['address']) {
            throw new DomainException('Choisissez une autre adresse active du client.');
        }

        return app(Archive::class)->reroute($user, $doc, $invoice, $address);
    }

    public function send(User $user, Document $doc, array $review): void
    {
        if (config('einvoicing.partner.send') !== true || ($review['user'] ?? null) !== $user->id
            || ($review['reference'] ?? null) !== $doc->reference || ($review['digest'] ?? null) !== $doc->digest
            || ($review['until'] ?? 0) <= now()->timestamp || ! isset($review['entries'][$doc->metadata['address']])) {
            throw new DomainException('Envoi indisponible ou confirmation expirée. Vérifiez à nouveau le destinataire.');
        }
        $pdf = $this->preflight($user, $doc);
        $operation = OperationApproval::document('send', $doc, [], $review['entries'][$doc->metadata['address']]);
        $this->access->operate($user, 'send', $operation, function (PendingRequest $api, Link $link) use ($user, $doc, $review, $pdf) {
            if ($review['company'] !== $link->company_id || $review['link'] !== $link->id) {
                throw new DomainException('L’autorisation a changé. Vérifiez de nouveau le destinataire.');
            }
            $address = $doc->metadata['address'];
            $entries = PartnerDirectory::recipients($api, $doc->metadata['buyer']);
            if (! isset($entries[$address]) || $entries[$address] !== $review['entries'][$address]) {
                throw new DomainException('Le destinataire a changé dans l’annuaire. Aucun dépôt. Vérifiez à nouveau son adresse.');
            }
            // The partner receives the original even during validation. Reserve before the first upload.
            PilotTrial::reserve($user, 'send', (string) $doc->id);
            $report = PartnerApi::data((clone $api)->attach('file', $pdf, 'factur-x.pdf', ['Content-Type' => 'application/pdf'])
                ->post('validation_reports'));
            if (! is_array($report['data'] ?? null) || count($report['data']) !== 1 || data_get($report, 'data.0.is_valid') !== true) {
                throw new DomainException('SUPER PDP n’a pas validé le fichier. Aucun dépôt. Vérifiez le contenu de la facture.');
            }

            // Recheck the latest persisted data under lock after the network round-trips.
            DB::transaction(function () use ($user, $doc, $address, $report, $link) {
                $owner = User::lockForUpdate()->findOrFail($user->id);
                $current = Document::lockForUpdate()->findOrFail($doc->id);
                $this->source($owner, $current, true);
                if (! PartnerGrants::allows($owner, $link, 'send') || DocumentAccess::for($owner)['readonly']
                    || $current->digest !== $doc->digest || $current->reference !== $doc->reference
                    || ! Archive::log($current, 'intent-submit', 'request', [
                        'company' => $link->company_id, 'reference' => $doc->reference, 'sha256' => $doc->digest,
                        'address' => $address, 'validation' => $report, 'confirmed_by' => $owner->id,
                    ])) {
                    throw new DomainException('Dossier modifié ou dépôt déjà demandé. Vérifiez le journal.');
                }
                PilotTrial::reserve($owner, 'send', (string) $doc->id);
                $current->update(['state' => 'pending']);
            });
            try {
                // Intentionally no retries. An HTTP timeout does not prove that the upload failed.
                $receipt = PartnerApi::data((clone $api)->withBody($pdf, 'application/pdf')
                    ->post('invoices?processing_rule=B2B&external_id='.rawurlencode($doc->reference)));
                $this->acknowledge($doc, $link, $receipt);
            } catch (Throwable) {
                DB::transaction(function () use ($doc) {
                    $locked = Document::lockForUpdate()->findOrFail($doc->id);
                    if ($locked->state === 'pending') {
                        Archive::log($locked, 'unknown-submit', 'uncertain', ['reference' => $doc->reference]);
                        $locked->update(['state' => 'uncertain']);
                    }
                });
                throw new DomainException('Retour non confirmé. Vérifiez le dépôt chez SUPER PDP. Aucun renvoi automatique.');
            }
        });
    }

    public function acknowledge(Document $doc, Link $link, array $receipt): void
    {
        if (($receipt['company_id'] ?? null) !== $link->company_id || ($receipt['direction'] ?? null) !== 'out'
            || ($receipt['external_id'] ?? null) !== $doc->reference || ! is_int($receipt['id'] ?? null) || $receipt['id'] < 1
            || ($receipt['processing_rule'] ?? 'B2B') !== ($doc->circuit === 'international' ? 'B2BInt' : 'B2B')) {
            throw new DomainException('Accusé de dépôt incompatible avec ce dossier.');
        }
        DB::transaction(function () use ($doc, $receipt) {
            $locked = Document::lockForUpdate()->findOrFail($doc->id);
            if (! in_array($locked->state, ['pending', 'uncertain'], true) || $locked->remote_id) {
                throw new DomainException('Dossier déjà traité.');
            }
            Archive::log($locked, 'result-submit', 'api:uploaded', $receipt);
            $locked->update(['remote_id' => $receipt['id'], 'state' => 'api:uploaded']);
        });
    }

    /** Reconcile an ambiguous POST by reference only, without resubmitting its body. */
    public function reconcile(User $user, Document $doc): void
    {
        if ($doc->user_id != $user->id || $doc->scope !== 'member' || $doc->direction !== 'out'
            || ! in_array($doc->state, ['pending', 'uncertain'], true) || $doc->remote_id) {
            throw new DomainException('Aucun dépôt à vérifier.');
        }
        $intent = $doc->events()->where('token', 'intent-submit')->firstOrFail()->proof;
        $operation = OperationApproval::document('reconcile', $doc, [], $intent);
        $this->access->operate($user, 'send', $operation, function (PendingRequest $api, Link $link) use ($intent, $doc) {
            if ($intent['company'] !== $link->company_id || $intent['reference'] !== $doc->reference
                || $intent['sha256'] !== $doc->digest || $doc->metadata['seller'] !== $link->siren) {
                throw new DomainException('Ce dépôt dépend d’une autre autorisation.');
            }
            $page = PartnerApi::data((clone $api)->get('invoices', [
                'direction' => 'out', 'order' => 'desc', 'limit' => 1000,
            ]));
            $matches = collect($page['data'] ?? [])->whereStrict('external_id', $doc->reference);
            if ($matches->count() === 1) {
                $this->acknowledge($doc, $link, $matches->first());

                return;
            }
            throw new DomainException('Impossible d’identifier un dépôt unique parmi les 1 000 derniers envois. Vérifiez la référence chez SUPER PDP. Le renvoi reste bloqué.');
        });
    }
}
