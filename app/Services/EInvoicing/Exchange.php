<?php

namespace App\Services\EInvoicing;

use App\Models\ElectronicDocument as Document;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Throwable;

final class Exchange
{
    public const REASONS = [
        'DOUBLE_FACT' => 'Prestation ou livraison déjà facturée', 'DEST_ERR' => 'Mauvais destinataire',
        'MONTANTTOTAL_ERR' => 'Montant incorrect', 'TRANSAC_INC' => 'Opération inconnue',
        'TX_TVA_ERR' => 'Taux de TVA incorrect', 'CMD_ERR' => 'Bon de commande incorrect',
    ];

    public function __construct(private SuperPdp $api, private Archive $archive) {}

    public function directory(User $user): array
    {
        return $this->api->connect($user)->directory(config('einvoicing.sandbox.buyer'));
    }

    private function connect(User $user, Document $doc): ?SuperPdp
    {
        if ((int) $doc->user_id !== (int) $user->id || $doc->scope === 'member') {
            throw new DomainException('Les documents personnels restent dans votre espace.');
        }
        if ($doc->scope === 'demo') {
            return null;
        }
        if ($doc->scope !== Archive::sandboxScope() || ! SuperPdp::enabled($user)) {
            throw new DomainException('Le compte de test a changé.');
        }
        if ($doc->direction === 'out' && ($doc->metadata['seller'] !== config('einvoicing.sandbox.seller')
            || ($doc->slot === 'sale' && $doc->metadata['buyer'] !== config('einvoicing.sandbox.buyer')))) {
            throw new DomainException('Les entreprises de test ont changé.');
        }

        return $this->api->connect($user);
    }

    /** Available actions depend only on persisted state, never on a posted invoice or amount. */
    public static function actions(Document $document): array
    {
        if ($document->scope === 'member') {
            return [];
        }
        if ($document->direction === 'in') {
            return in_array($document->state, ['incoming', 'fr:202', 'fr:203', 'fr:204', 'api:received'], true)
                ? ['approve' => 'Approuver', 'refuse' => 'Refuser'] : [];
        }
        if ($document->circuit === 'consumer') {
            return match ($document->state) {
                'prepared' => ['report' => 'Transmettre la vente fictive'],
                'report' => ['collection' => 'Déclarer le règlement fictif'],
                default => [],
            };
        }
        if ($document->state === 'prepared') {
            return ['submit' => 'Déposer la facture fictive'];
        }
        if (in_array($document->state, ['fr:200', 'fr:201', 'fr:202', 'fr:203', 'fr:204', 'fr:205', 'fr:211', 'api:sent'], true)) {
            return ['payment' => 'Déclarer le règlement fictif'] + ($document->scope === 'demo'
                ? ['reject' => 'Simuler un rejet', 'decline' => 'Simuler un refus'] : []);
        }

        return [];
    }

    public function perform(User $user, Document $document, string $action, ?string $reason): void
    {
        $state = $document->state;
        if (! isset(self::actions($document)[$action]) || ($action === 'refuse' && ! isset(self::REASONS[$reason]))) {
            throw new DomainException('Action indisponible. Vérifiez le statut du document et le motif éventuel.');
        }
        $api = $this->connect($user, $document);
        $data = $document->metadata;
        $proof = ['action' => $action, 'scope' => $document->scope, 'reference' => $document->reference];
        $code = match ($action) {
            'submit' => $api ? 'api:uploaded' : 'fr:200', 'approve' => 'fr:205', 'decline', 'refuse' => 'fr:210',
            'reject' => 'fr:213', 'payment' => 'fr:212', 'report' => 'report', 'collection' => 'collection',
        };
        $payload = match ($action) {
            'report' => $data['reporting']['transaction'], 'collection' => $data['reporting']['payment'],
            'payment' => $data['reporting']['event'], 'refuse' => [['reason' => $reason]], default => [],
        };
        if (in_array($action, ['report', 'collection'], true)) {
            $api?->checkReporting();
            $payload['external_id'] = $document->reference.'-'.$action;
        }
        if ($api && $action === 'payment') {
            $api->checkReporting();
            if (! $this->checkSale($document, $api->invoice($document->remote_id, 'out'))) {
                throw new DomainException('Attendez la confirmation du contenu de la facture avant de déclarer le règlement fictif.');
            }
        }
        if ($action === 'submit') {
            $file = $document->bytes();
            $addresses = $api ? $api->directory($data['buyer']) : ['0225:'.$data['buyer']];
            if (! in_array($data['address'], $addresses, true)) {
                throw new DomainException('L’adresse sélectionnée n’est plus active. Dépôt bloqué.');
            }
            $proof['address'] = $data['address'];
            if ($api) {
                $proof['validation'] = $api->validateFile($file);
            }
        }
        // Persist intent BEFORE calling the partner. Never retry a POST with an unknown outcome.
        DB::transaction(function () use ($document, $state, $action, $proof, $payload) {
            $locked = Document::lockForUpdate()->findOrFail($document->id);
            if ($locked->state !== $state || ! Archive::log($locked, 'intent-'.$action, 'request', $proof + ['payload' => $payload])) {
                throw new DomainException('Demande déjà enregistrée. Consultez le journal.');
            }
            $locked->update(['state' => 'pending']);
        });
        try {
            $response = $api ? match ($action) {
                'submit' => $api->submit($file, $document->reference),
                'report', 'collection' => $api->report($payload, $action === 'collection'),
                default => $api->event($document->remote_id, $code, $payload),
            } : ['simulation' => true, 'code' => $code];
            DB::transaction(function () use ($document, $action, $response, $code, $api) {
                $locked = Document::lockForUpdate()->findOrFail($document->id);
                $remote = $api && $action === 'submit' ? $response['id'] : $locked->remote_id;
                Archive::log($locked, 'result-'.$action, $code, $response);
                $locked->update(['state' => $code, 'remote_id' => $remote]);
            });
        } catch (Throwable) {
            DB::transaction(function () use ($document, $action) {
                $locked = Document::lockForUpdate()->findOrFail($document->id);
                if ($locked->state === 'pending') {
                    Archive::log($locked, 'unknown-'.$action, 'uncertain', ['action' => $action]);
                    $locked->update(['state' => 'uncertain']);
                }
            });
            throw new DomainException('Réponse non confirmée. Vérifiez le journal et le compte de test avant toute autre opération.');
        }
    }

    public function receive(User $user): int
    {
        $api = $this->api->connect($user);
        $cursor = (int) Document::where('user_id', $user->id)->where('scope', Archive::sandboxScope())
            ->where('direction', 'in')->max('remote_id');
        $count = 0;
        foreach ($api->invoices('in', $cursor) as $row) {
            if (! $api->owns($row, 'in') || $row['id'] <= $cursor) {
                throw new DomainException('Réception interrompue. Vérifiez le compte de test.');
            }
            $invoice = $api->invoice($row['id'], 'in');
            [$file, $format] = $api->download($row['id']);
            $this->archive->receive($user, $invoice, $file, $format);
            $cursor = $row['id'];
            $count++;
        }

        return $count;
    }

    public function refresh(User $user, Document $document): void
    {
        $api = $this->connect($user, $document);
        if (! $api || $document->circuit === 'consumer') {
            throw new DomainException('Aucune facture distante à synchroniser.');
        }
        $id = $document->remote_id;
        if (! $id && in_array($document->state, ['uncertain', 'pending'], true)) {
            $id = $api->uniqueDeposit($document->reference);
        }
        if (! $id) {
            throw new DomainException('Aucun dépôt retrouvé dans les premières pages du compte. Aucun renvoi automatique.');
        }
        $remote = $api->invoice($id, $document->direction);
        $matched = $document->direction === 'out' && $this->checkSale($document, $remote);
        $cursor = (int) $document->events()->max('remote_id');
        $events = $api->events($id, $cursor);
        DB::transaction(function () use ($events, $document, $remote, $id, $matched) {
            $locked = Document::lockForUpdate()->findOrFail($document->id);
            if ($locked->remote_id && (int) $locked->remote_id !== $id) {
                throw new DomainException('Un autre dépôt est déjà associé à ce dossier.');
            }
            if (! $locked->remote_id) {
                Archive::log($locked, 'result-submit', 'api:uploaded', $remote);
                $locked->update(['state' => 'api:uploaded', 'remote_id' => $id]);
            }
            if ($matched) {
                Archive::log($locked, 'matched-sale', 'matched', [
                    'invoice_id' => $id, 'reference' => $locked->reference, 'sha256' => $locked->digest,
                ]);
            }
            foreach (collect($events)->sortBy('id') as $event) {
                $code = $event['status_code'] ?? '';
                if (($event['invoice_id'] ?? null) !== $id || ! is_int($event['id'] ?? null) || $event['id'] < 1
                    || ! is_string($code) || blank($code) || strlen($code) > 64) {
                    throw new DomainException('Événement de test inattendu.');
                }
                if (Archive::log($locked, 'event-'.$event['id'], $code, $event, $event['id'])
                    && $this->shouldDisplay($locked, $code)) {
                    $locked->update(['state' => $code]);
                }
            }
        });
    }

    /** The first acknowledgment may precede the partner's extraction of the invoice. */
    private function checkSale(Document $document, array $remote): bool
    {
        if (($remote['external_id'] ?? null) !== $document->reference || ($remote['processing_rule'] ?? 'B2B') !== 'B2B') {
            throw new DomainException('La référence du dépôt ne correspond pas à cette facture de test.');
        }
        $invoice = $remote['en_invoice'] ?? null;
        if ($invoice === null) {
            return false;
        }
        $meta = $document->metadata;
        $pair = SandboxPair::configured();
        $total = data_get($invoice, 'totals.total_with_vat');
        if (! is_array($invoice) || ($invoice['number'] ?? null) !== $meta['number']
            || ($invoice['currency_code'] ?? null) !== $meta['currency']
            || ! is_numeric($total) || ! preg_match('/^\d{1,12}(?:\.\d{1,2}0*)?$/D', (string) $total)
            || number_format((float) $total, 2, '.', '') !== (string) $meta['total']
            || ($pair ? ! $pair->matches($invoice)
                : data_get($invoice, 'seller.legal_registration_identifier.value') !== $meta['seller']
                    || data_get($invoice, 'buyer.legal_registration_identifier.value') !== $meta['buyer']
                    || data_get($invoice, 'buyer.electronic_address.value') !== substr($meta['address'], 5))) {
            throw new DomainException('Les entreprises, le numéro ou le montant du dépôt ne correspondent pas à la facture fictive.');
        }

        return true;
    }

    /** Keep every event. An old transport notification must not reopen an approved or settled invoice. */
    private function shouldDisplay(Document $document, string $code): bool
    {
        $previous = $document->state;
        if (! isset(Document::STATES[$code]) || in_array($previous, ['fr:210', 'fr:213', 'fr:501'], true)) {
            return false;
        }
        if (in_array($code, Document::ALERTS, true)) {
            return true;
        }
        if ($previous === 'fr:212' || ($previous === 'fr:205' && ! in_array($code, ['fr:211', 'fr:212'], true))) {
            return false;
        }
        if (str_starts_with($code, 'api:') && (str_starts_with($previous, 'fr:') || $document->direction === 'in')) {
            return false;
        }

        return $document->direction !== 'in' || ! in_array($code, ['fr:200', 'fr:201'], true);
    }
}
