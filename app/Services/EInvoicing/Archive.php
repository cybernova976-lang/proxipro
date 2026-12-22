<?php

namespace App\Services\EInvoicing;

use App\Models\ElectronicDocument as Document;
use App\Models\ProInvoice;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Archive
{
    public function __construct(private FacturX $generator) {}

    public function member(User $user, int $id, string $destination, bool $public, ?string $address, ?string $operation = null, ?string $country = null): Document
    {
        $invoice = $user->proInvoices()->findOrFail($id);
        $route = Routing::diagnose($invoice, $destination, $public, $operation);
        if ($route['route'] !== 'invoice') {
            $address = null;
        }
        if (Routing::foreignSale($invoice, $route) && isset(Routing::FOREIGN[$country])) {
            $route['country'] = $country;
            if ($invoice->client_type === 'individual') {
                $route['route'] = 'consumer';
            }
        } elseif (! in_array($route['route'], ['invoice', 'consumer', 'outside'], true)) {
            throw new DomainException($route['advice']);
        }
        if ($route['route'] === 'invoice' && blank($address)) {
            throw new DomainException('Confirmez l’adresse de facturation du client.');
        }

        return $this->issue($user, $invoice, $route, $address, 'member', 'invoice-'.$id);
    }

    public function sample(User $user, string $scenario, array $addresses, ?string $selected): Document
    {
        $sandbox = SuperPdp::enabled($user);
        if ($scenario === 'supplier' && $sandbox) {
            throw new DomainException('Relevez la boîte de réception du compte de test.');
        }
        $invoice = Example::invoice($scenario, $sandbox);
        $address = null;
        if ($scenario !== 'consumer') {
            $address = '0225:'.$invoice->client_registration_number;
            if ($sandbox) {
                if (! $selected || ! in_array($selected, $addresses, true)) {
                    throw new DomainException('Consultez l’annuaire et choisissez une adresse active.');
                }
                $address = $selected;
            }
        }

        return $this->issue($user, $invoice, Routing::diagnose($invoice, 'france'), $address,
            $sandbox ? self::sandboxScope() : 'demo', $scenario);
    }

    public static function sandboxScope(): string
    {
        return 'sandbox:'.config('einvoicing.sandbox.company_id');
    }

    /** A change of routing creates a new copy. Keep the old bytes, reference and journal readable. */
    public function reroute(User $user, Document $doc, ProInvoice $invoice, string $address): Document
    {
        return DB::transaction(function () use ($user, $doc, $invoice, $address) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $old = Document::where('user_id', $user->id)->lockForUpdate()->findOrFail($doc->id);
            if ($old->scope !== 'member' || $old->state !== 'prepared' || $old->remote_id
                || $old->pro_invoice_id != $invoice->id || $old->events()->where('token', 'intent-submit')->exists()) {
                throw new DomainException('La copie ne peut plus être remplacée après une demande de dépôt.');
            }
            $old->update(['slot' => 'previous-'.$old->id, 'pro_invoice_id' => null, 'state' => 'replaced']);
            $next = $this->issue($user, $invoice, $old->metadata['route'], $address, 'member', 'invoice-'.$invoice->id);
            self::log($old, 'replaced', 'replaced', ['next' => $next->reference]);
            self::log($next, 'previous', 'directory', ['previous' => $old->reference, 'address' => $address]);

            return $next;
        });
    }

    private function issue(User $user, ProInvoice $invoice, array $route, ?string $address, string $scope, string $slot): Document
    {
        $member = $scope === 'member';
        $incoming = $slot === 'supplier';
        $pair = $scope === self::sandboxScope() ? SandboxPair::configured() : null;
        $files = $this->generator->generate($invoice, $route['country'] ?? $route['destination'], $address, $pair);
        $meta = [
            'number' => $invoice->invoice_number, 'counterparty' => $incoming ? $invoice->seller_snapshot['name'] : ($invoice->client_company ?: $invoice->client_name),
            'total' => $invoice->total, 'currency' => $invoice->currency, 'address' => $address,
            'issue_date' => $invoice->finalized_at?->toDateString(),
            'route' => $route, 'reporting' => $incoming ? [] : Reporting::prepare($invoice, $route, ! $member),
            'seller' => $pair?->seller ?? Cii::siren($invoice->seller_snapshot['siret']),
            'buyer' => $invoice->client_type === 'business' && ! isset($route['country']) ? ($pair?->buyer ?? Cii::siren($invoice->client_registration_number)) : null,
            'xml_digest' => hash('sha256', $files['xml']),
            'paid_on' => $invoice->paid_at?->toDateString(), 'partial' => $invoice->partial_received ?? '0.00',
        ];

        return $this->store($user, $scope, $slot, $incoming ? 'in' : 'out', $meta, $files['pdf'], 'pdf', $files['xml'], $invoice);
    }

    public function receive(User $user, array $record, string $file, string $format, ?\App\Models\SuperPdpConnection $partner = null): Document
    {
        $data = $record['en_invoice'] ?? [];
        $meta = ['number' => $data['number'] ?? 'Document '.$record['id'],
            'counterparty' => data_get($data, 'seller.name', 'Fournisseur'),
            'total' => data_get($data, 'totals.total_with_vat'), 'currency' => $data['currency_code'] ?? null];

        if ($partner) {
            if (! PartnerAccess::ready($user, $partner) || $partner->company_id !== $record['company_id'] || $record['direction'] !== 'in') {
                throw new DomainException('Ce document ne correspond pas à votre entreprise.');
            }
            $meta += ['company' => $partner->company_id, 'buyer' => $partner->siren,
                'net' => data_get($data, 'totals.total_without_vat'), 'vat' => data_get($data, 'totals.total_vat_amount'),
                'balance' => data_get($data, 'totals.amount_due_for_payment'), 'type_code' => $data['type_code'] ?? null,
                'issue_date' => $data['issue_date'] ?? null, 'due_date' => $data['payment_due_date'] ?? null,
                'rule' => $record['processing_rule'] ?? null];
        }

        return $this->store($user, $partner ? 'member' : self::sandboxScope(), 'in-'.$record['id'], 'in', $meta, $file, $format, null, null, $record);
    }

    public function purchase(User $user, array $metadata, string $pdf): Document
    {
        return $this->store($user, 'member', 'purchase-'.Str::uuid(), 'in', $metadata, $pdf, 'pdf', null, null);
    }

    private function store(User $user, string $scope, string $slot, string $direction, array $metadata,
        string $file, string $format, ?string $xml, ?ProInvoice $invoice, array $record = []): Document
    {
        return DB::transaction(function () use ($user, $scope, $slot, $direction, $metadata, $file, $format, $xml, $invoice, $record) {
            // Serialize first storage, including concurrent browser tabs. No network calls under a DB lock.
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $existing = Document::where('user_id', $user->id)->where(compact('scope', 'slot'))->first();
            if ($existing) {
                return $existing;
            }
            if ($invoice?->exists) {
                $current = $user->proInvoices()->lockForUpdate()->findOrFail($invoice->id);
                if ($invoice->getRawOriginal() !== $current->getRawOriginal()) {
                    throw new DomainException('La facture a changé. Actualisez le diagnostic avant de poursuivre.');
                }
            }
            $state = $direction === 'in' ? 'incoming' : 'prepared';
            $manual = null;
            if ($scope === 'member' && $direction === 'in') {
                $same = PurchaseLedger::owned($user)->where('digest', hash('sha256', $file));
                if (! isset($record['id'])) {
                    if ($same->exists()) {
                        throw new DomainException('Ce fichier est déjà enregistré dans vos achats.');
                    }
                    $state = 'manual';
                } else {
                    $manual = $same->where('state', 'manual')->lockForUpdate()->first(['id', 'metadata', 'purchase_alert_on']);
                    if ($manual) {
                        $metadata['expense'] = $manual->metadata['expense'] ?? [];
                    }
                }
            }
            $document = Document::create(compact('scope', 'slot', 'direction', 'format', 'metadata', 'xml', 'state') + [
                'user_id' => $user->id, 'pro_invoice_id' => $invoice?->id, 'remote_id' => $record['id'] ?? null,
                'reference' => (string) Str::uuid(), 'circuit' => $direction === 'in' ? 'supplier' : $metadata['route']['route'],
                'original' => base64_encode($file), 'digest' => hash('sha256', $file),
            ]);
            self::log($document, 'original', $state, ['sha256' => $document->digest, 'source' => $record,
                'xml_sha256' => $metadata['xml_digest'] ?? null, 'address' => $metadata['address'] ?? null]);
            if ($manual) {
                if ($manual->purchase_alert_on) {
                    $document->update(['purchase_alert_on' => $manual->purchase_alert_on]);
                }
                $manual->update(['state' => 'replaced', 'purchase_alert_on' => null]);
                self::log($manual, 'replaced', 'replaced', ['reference' => $document->reference]);
            }

            return $document;
        });
    }

    public static function log(Document $document, string $token, string $code, array $proof = [], ?int $remote = null): bool
    {
        return $document->events()->firstOrCreate(compact('token'), [
            'code' => $code, 'proof' => $proof, 'remote_id' => $remote,
        ])->wasRecentlyCreated;
    }

    /** Payment and credit evidence never replaces the archived document. */
    public static function reconcile(ProInvoice $invoice): void
    {
        $id = $invoice->isCreditNote() ? $invoice->parent_invoice_id : $invoice->id;
        if (! $id || ! $invoice->isIssued() || (! $invoice->isCreditNote() && ! $invoice->paid_at)) {
            return;
        }
        $document = Document::where('user_id', $invoice->user_id)->where('pro_invoice_id', $id)->first(['id']);
        if ($document) {
            self::log($document, 'ledger-'.$invoice->id, $invoice->isCreditNote() ? 'credited' : 'recorded', [
                'number' => $invoice->invoice_number, 'amount' => round($invoice->netTotal() - (float) $invoice->partial_received, 2),
                'date' => ($invoice->paid_at ?? $invoice->finalized_at)->toDateString(),
            ]);
        }
    }
}
