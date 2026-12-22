<?php

namespace App\Services\EInvoicing;

use App\Models\ElectronicDocument;
use App\Models\ProInvoice;
use App\Support\DocumentTotals;
use App\Support\FrenchRegistration;
use DateTimeInterface;
use DomainException;
use DOMDocument;
use DOMElement;

/** Cross Industry Invoice, Factur-X EN 16931. Always use the frozen issue data. */
final class Cii
{
    private const NS = 'urn:un:unece:uncefact:data:standard:';

    private function node(DOMElement $parent, string $tag, ?string $text = null, array $attributes = []): DOMElement
    {
        $doc = $parent->ownerDocument;
        $element = $doc->createElement(str_contains($tag, ':') ? $tag : 'ram:'.$tag);
        $parent->appendChild($element);
        foreach ($attributes as $key => $value) {
            $element->setAttribute($key, $value);
        }
        if ($text !== null) {
            if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $text)) {
                throw new DomainException('Caractère incompatible avec le format XML.');
            }
            $element->appendChild($doc->createTextNode($text));
        }

        return $element;
    }

    private function date(DOMElement $parent, string $tag, DateTimeInterface $date): void
    {
        $this->node($this->node($parent, $tag), 'udt:DateTimeString', $date->format('Ymd'), ['format' => '102']);
    }

    private function decimal(float $value, int $scale = 2): string
    {
        return number_format($value, $scale, '.', '');
    }

    public static function siren(?string $value): ?string
    {
        $value = preg_replace('/\s+/', '', (string) $value);

        return FrenchRegistration::valid($value) ? substr($value, 0, 9) : null;
    }

    private function address(DOMElement $party, string $address, string $country): void
    {
        $postal = $this->node($party, 'PostalTradeAddress');
        $pattern = isset(Routing::FOREIGN[$country])
            ? '/^(.+?),\s*(\d{4,6})\s+([^\n,]+)$/usD'
            : '/^(.+?)[,\s]+(\d{5})\s+([^\n,]+)$/usD';
        if (preg_match($pattern, trim($address), $parts)) {
            $this->node($postal, 'PostcodeCode', $parts[2]);
            $this->node($postal, 'LineOne', trim($parts[1]));
            $this->node($postal, 'CityName', $parts[3]);
        } else {
            $this->node($postal, 'LineOne', $address);
        }
        $this->node($postal, 'CountryID', $country);
    }

    private function party(DOMElement $agreement, string $role, string $name, string $address, string $country,
        ?string $siren, ?string $vat, ?string $routing, bool $taxRegistration = false): void
    {
        $party = $this->node($agreement, $role.'TradeParty');
        $this->node($party, 'Name', $name);
        if ($siren) {
            $this->node($this->node($party, 'SpecifiedLegalOrganization'), 'ID', $siren, ['schemeID' => '0002']);
        }
        $this->address($party, $address, $country);
        if ($routing && $siren) {
            $this->node($this->node($party, 'URIUniversalCommunication'), 'URIID', substr($routing, 5), ['schemeID' => '0225']);
        }
        if ($taxRegistration && ! $vat) {
            $this->node($this->node($party, 'SpecifiedTaxRegistration'), 'ID', $siren, ['schemeID' => 'FC']);
        } elseif ($vat) {
            $this->node($this->node($party, 'SpecifiedTaxRegistration'), 'ID', preg_replace('/\s+/', '', $vat), ['schemeID' => 'VA']);
        }
    }

    private function tax(DOMElement $parent, float $rate, string $regime, ?array $group = null, ?string $reason = null, bool $debits = false): void
    {
        $category = $rate > 0 ? 'S' : match ($regime) {
            'reverse' => 'AE', 'eu' => 'K', 'local' => 'O', default => 'E',
        };
        $tax = $this->node($parent, 'ApplicableTradeTax');
        if ($group) {
            $this->node($tax, 'CalculatedAmount', $this->decimal($group['tax']));
        }
        $this->node($tax, 'TypeCode', 'VAT');
        if ($group) {
            if ($category !== 'S') {
                $this->node($tax, 'ExemptionReason', $reason);
            }
            $this->node($tax, 'BasisAmount', $this->decimal($group['base']));
        }
        $this->node($tax, 'CategoryCode', $category);
        if ($group && $debits && $category === 'S') {
            $this->node($tax, 'DueDateTypeCode', '5');
        }
        if ($category !== 'O') {
            $this->node($tax, 'RateApplicablePercent', $this->decimal($rate));
        }
    }

    public function check(ProInvoice $invoice, ?SandboxPair $pair = null, ?string $routing = null): array
    {
        $pair?->checkExample($invoice, $routing);
        $seller = $invoice->seller_snapshot;
        $regime = $seller['commercial']['vat_regime'] ?? null;
        if (! $invoice->isIssued() || $invoice->status === 'cancelled' || blank($invoice->invoice_number)
            || $invoice->currency !== 'EUR' || ! $invoice->items || (float) $invoice->credited_total > 0
            || ! in_array($invoice->operation_type, ['services', 'goods', 'mixed'], true)) {
            throw new DomainException('Sélectionnez une facture émise en euros, non annulée et sans avoir déjà déduit.');
        }
        if ((! $pair && ! self::siren($seller['siret'] ?? null)) || blank($seller['name'] ?? null) || blank($seller['address'] ?? null)
            || ! isset(Routing::COUNTRIES[$seller['commercial']['territory'] ?? '']) || ! $regime
            || blank($invoice->client_address) || blank($invoice->client_name)
            || ! in_array($invoice->client_type, ['business', 'individual'], true)) {
            throw new DomainException('Identité, régime ou adresse incomplets sur le document émis. Vérifiez les informations de facturation.');
        }
        if (! $invoice->isCreditNote() && ! $invoice->due_date && ! $invoice->payment_terms) {
            throw new DomainException('Échéance ou conditions de paiement manquantes.');
        }
        if ($invoice->isCreditNote() && (! $invoice->parentInvoice?->isIssued() || $invoice->parentInvoice->user_id !== $invoice->user_id)) {
            throw new DomainException('La facture corrigée est introuvable.');
        }
        $totals = DocumentTotals::compute($invoice->items, (float) $invoice->tax_rate);
        foreach ($invoice->items as $index => $line) {
            if (blank($line['description'] ?? null) || ($line['quantity'] ?? 0) <= 0 || ($line['unit_price'] ?? -1) < 0
                || round($line['quantity'], 2) != $line['quantity'] || round($line['unit_price'], 2) != $line['unit_price']
                || ($line['discount_percent'] ?? 0) < 0 || ($line['discount_percent'] ?? 0) > 100
                || ($line['tax_rate'] ?? $invoice->tax_rate) < 0
                || ! isset($line['total']) || $this->decimal($line['total']) !== $this->decimal($totals['items'][$index]['total'])) {
                throw new DomainException('Désignation, quantité ou montant incorrect sur la ligne '.($index + 1).'.');
            }
        }
        foreach (['subtotal', 'tax_amount', 'total'] as $key) {
            if ($this->decimal($totals[$key]) !== $this->decimal($invoice->$key)) {
                throw new DomainException('Les totaux enregistrés ne correspondent pas aux lignes. Export bloqué.');
            }
        }
        $rates = array_column($totals['breakdown'], 'rate');
        $prepaid = (int) round(100 * (float) $invoice->deposit_deducted) + (int) round(100 * (float) $invoice->partial_received);
        if ($prepaid > (int) round(100 * $invoice->total) || $invoice->deposit_deducted < 0 || $invoice->partial_received < 0) {
            throw new DomainException('Les acomptes et règlements partiels doivent rester compris entre zéro et le total TTC.');
        }
        if (! isset(\App\Support\CommercialIdentity::REGIMES[$regime])
            || (max($rates) > 0 && (blank($seller['tva_number'] ?? null) || $regime !== 'standard'))
            || (min($rates) === 0.0 && (blank($invoice->vat_exemption_reason) || $regime === 'standard'))
            || ($regime === 'reverse' && (blank($seller['tva_number'] ?? null) || blank($invoice->client_vat_number)
                || $invoice->client_type !== 'business' || ! str_contains(mb_strtolower((string) $invoice->vat_exemption_reason), 'autoliquidation')))
            || $regime === 'eu') {
            throw new DomainException('Vérifiez les identifiants TVA, le motif d’exonération et les acomptes. Ce cas ne peut pas être exporté automatiquement.');
        }

        return $totals['breakdown'];
    }

    /** Subsequent receipts belong to the journal. Only replay the payment state frozen at issue. */
    public function matchesArchive(ElectronicDocument $doc, ProInvoice $invoice): bool
    {
        $meta = $doc->metadata;
        $xml = $doc->xml;
        if (! $xml || ! hash_equals($meta['xml_digest'], hash('sha256', $xml))) {
            return false;
        }
        $copy = clone $invoice;
        $country = $meta['route']['country'] ?? $meta['route']['destination'];
        if (array_key_exists('paid_on', $meta)) {
            $copy->paid_at = $meta['paid_on'];
            $copy->partial_received = $meta['partial'];
        } else {
            // Earlier copies predate partial receipts. Their XML may already include full payment.
            $copy->partial_received = 0;
            if ($copy->paid_at && hash_equals($xml, $this->build($copy, $country, $meta['address']))) {
                return true;
            }
            $copy->paid_at = null;
        }

        return hash_equals($xml, $this->build($copy, $country, $meta['address']));
    }

    public function build(ProInvoice $invoice, string $destination, ?string $routing = null, ?SandboxPair $pair = null): string
    {
        $groups = $this->check($invoice, $pair, $routing);
        $seller = $invoice->seller_snapshot;
        $commercial = $seller['commercial'];
        $regime = $commercial['vat_regime'];
        $sellerId = $pair?->seller ?? self::siren($seller['siret']);
        $buyerId = $invoice->client_type === 'business' ? ($pair?->buyer ?? self::siren($invoice->client_registration_number)) : null;
        if (! $pair && $routing && (! $buyerId || ! preg_match('/^0225:'.$buyerId.'[A-Za-z0-9._-]{0,80}$/D', $routing))) {
            throw new DomainException('Adresse de facturation incompatible avec le SIREN.');
        }
        $foreign = isset(Routing::FOREIGN[$destination]);
        $country = $foreign ? $destination : (Routing::COUNTRIES[$destination] ?? null);
        if ($foreign) {
            $buyerId = null;
        }
        if (! $country || ($foreign && ($routing || $pair || ($invoice->client_type === 'business' && (empty($commercial['foreign_register']) || blank($invoice->client_vat_number)))))
            || (! $foreign && (! empty($commercial['foreign_register']) || ($invoice->client_type === 'business' && ! $buyerId)))) {
            throw new DomainException('Vérifiez le pays, le SIREN du client français ou les identifiants du client professionnel étranger.');
        }
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $root = $doc->createElementNS(self::NS.'CrossIndustryInvoice:100', 'rsm:CrossIndustryInvoice');
        $doc->appendChild($root);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:ram', self::NS.'ReusableAggregateBusinessInformationEntity:100');
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:udt', self::NS.'UnqualifiedDataType:100');
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:qdt', self::NS.'QualifiedDataType:100');
        $context = $this->node($root, 'rsm:ExchangedDocumentContext');
        $process = ['services' => 'S1', 'goods' => 'B1', 'mixed' => 'M1'][$invoice->operation_type];
        $this->node($this->node($context, 'BusinessProcessSpecifiedDocumentContextParameter'), 'ID', $process);
        $this->node($this->node($context, 'GuidelineSpecifiedDocumentContextParameter'), 'ID', 'urn:cen.eu:en16931:2017');
        $header = $this->node($root, 'rsm:ExchangedDocument');
        $this->node($header, 'ID', $invoice->invoice_number);
        $this->node($header, 'TypeCode', $invoice->isCreditNote() ? '381' : ($invoice->isDeposit() ? '386' : '380'));
        $this->date($header, 'IssueDateTime', $invoice->finalized_at);
        $notes = ['AAI' => $invoice->credit_reason ?: $invoice->subject, 'ABU' => $invoice->notes];
        if ($invoice->client_type === 'business' && $invoice->isCreditNote()) {
            $notes += ['PMT' => 'Indemnité de recouvrement sans objet sur cet avoir.',
                'PMD' => 'Pénalités de retard sans objet sur cet avoir.', 'AAB' => 'Escompte sans objet sur cet avoir.'];
        }
        if ($invoice->client_type === 'business' && ! $invoice->isCreditNote()) {
            $rate = $invoice->late_penalty_rate === null ? '' : $invoice->late_penalty_rate.' %, au minimum ';
            $notes += ['PMT' => 'Indemnité forfaitaire de 40 € pour frais de recouvrement.',
                'PMD' => 'Pénalités de retard au taux annuel de '.$rate.'trois fois le taux d’intérêt légal en vigueur.',
                'AAB' => 'Escompte pour paiement anticipé : '.($invoice->early_payment_discount ?: 'Néant')];
        }
        foreach (array_filter($notes) as $code => $content) {
            $note = $this->node($header, 'IncludedNote');
            $this->node($note, 'Content', $content);
            $this->node($note, 'SubjectCode', $code);
        }
        $transaction = $this->node($root, 'rsm:SupplyChainTradeTransaction');
        foreach ($invoice->items as $index => $item) {
            $line = $this->node($transaction, 'IncludedSupplyChainTradeLineItem');
            $this->node($this->node($line, 'AssociatedDocumentLineDocument'), 'LineID', (string) ($index + 1));
            $this->node($this->node($line, 'SpecifiedTradeProduct'), 'Name', $item['description']);
            $agreement = $this->node($line, 'SpecifiedLineTradeAgreement');
            $discount = $item['unit_price'] * ($item['discount_percent'] ?? 0) / 100;
            if ($discount > 0) {
                $gross = $this->node($agreement, 'GrossPriceProductTradePrice');
                $this->node($gross, 'ChargeAmount', $this->decimal($item['unit_price'], 6));
                $allowance = $this->node($gross, 'AppliedTradeAllowanceCharge');
                $this->node($this->node($allowance, 'ChargeIndicator'), 'udt:Indicator', 'false');
                $this->node($allowance, 'ActualAmount', $this->decimal($discount, 6));
            }
            $this->node($this->node($agreement, 'NetPriceProductTradePrice'), 'ChargeAmount', $this->decimal($item['unit_price'] - $discount, 6));
            $this->node($this->node($line, 'SpecifiedLineTradeDelivery'), 'BilledQuantity', $this->decimal($item['quantity'], 4), ['unitCode' => 'C62']);
            $settlement = $this->node($line, 'SpecifiedLineTradeSettlement');
            $this->tax($settlement, $item['tax_rate'] ?? $invoice->tax_rate, $regime);
            $this->node($this->node($settlement, 'SpecifiedTradeSettlementLineMonetarySummation'), 'LineTotalAmount', $this->decimal($item['total']));
        }
        $agreement = $this->node($transaction, 'ApplicableHeaderTradeAgreement');
        $this->party($agreement, 'Seller', $seller['name'], $seller['address'], Routing::COUNTRIES[$commercial['territory']],
            $sellerId, $regime === 'local' ? null : ($seller['tva_number'] ?? null), $pair?->sender ?? '0225:'.$sellerId, $regime !== 'local');
        $this->party($agreement, 'Buyer', $invoice->client_company ?: $invoice->client_name, $invoice->client_address,
            $country, $buyerId, $regime === 'local' ? null : $invoice->client_vat_number, $routing);
        if ($invoice->purchase_order_number) {
            $this->node($this->node($agreement, 'BuyerOrderReferencedDocument'), 'IssuerAssignedID', $invoice->purchase_order_number);
        }
        $delivery = $this->node($transaction, 'ApplicableHeaderTradeDelivery');
        if ($invoice->delivery_address && $invoice->delivery_address !== $invoice->client_address) {
            $this->address($this->node($delivery, 'ShipToTradeParty'), $invoice->delivery_address, $country);
        }
        if ($invoice->service_date) {
            $this->date($this->node($delivery, 'ActualDeliverySupplyChainEvent'), 'OccurrenceDateTime', $invoice->service_date);
        }
        $settlement = $this->node($transaction, 'ApplicableHeaderTradeSettlement');
        $this->node($settlement, 'InvoiceCurrencyCode', 'EUR');
        foreach ($groups as $group) {
            $this->tax($settlement, $group['rate'], $regime, $group, $invoice->vat_exemption_reason, ! empty($commercial['vat_debits']));
        }
        $terms = $this->node($settlement, 'SpecifiedTradePaymentTerms');
        $this->node($terms, 'Description', $invoice->isCreditNote() ? 'À déduire ou à rembourser' : ($invoice->payment_terms ?: 'À convenir'));
        if ($invoice->due_date) {
            $this->date($terms, 'DueDateDateTime', $invoice->due_date);
        }
        $amounts = $this->node($settlement, 'SpecifiedTradeSettlementHeaderMonetarySummation');
        $prepaid = $invoice->paid_at ? (float) $invoice->total : (float) $invoice->deposit_deducted + (float) $invoice->partial_received;
        foreach (['LineTotalAmount' => $invoice->subtotal, 'TaxBasisTotalAmount' => $invoice->subtotal,
            'TaxTotalAmount' => $invoice->tax_amount, 'GrandTotalAmount' => $invoice->total,
            'TotalPrepaidAmount' => $prepaid, 'DuePayableAmount' => $invoice->total - $prepaid] as $tag => $value) {
            $this->node($amounts, $tag, $this->decimal($value), $tag === 'TaxTotalAmount' ? ['currencyID' => 'EUR'] : []);
        }
        if ($invoice->isCreditNote()) {
            $reference = $this->node($settlement, 'InvoiceReferencedDocument');
            $this->node($reference, 'IssuerAssignedID', $invoice->parentInvoice->invoice_number);
            $this->node($this->node($reference, 'FormattedIssueDateTime'), 'qdt:DateTimeString',
                $invoice->parentInvoice->finalized_at->format('Ymd'), ['format' => '102']);
        }

        return $doc->saveXML();
    }
}
