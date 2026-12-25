<?php

namespace App\Services\EInvoicing;

use App\Models\ElectronicDocument as Document;
use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use App\Notifications\EInvoiceNotice;
use App\Services\DocumentAccess;
use DomainException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Throwable;

final class PartnerInbox
{
    public function __construct(private PartnerAccess $access, private Archive $archive) {}

    public static function open(?Link $link): bool
    {
        return $link?->request_reception && ($owner = User::find($link->user_id))
            && PartnerGrants::allows($owner, $link, 'receive');
    }

    public static function canReply(Document $doc, ?Link $link): bool
    {
        return self::open($link) && PartnerGrants::allows(User::findOrFail($link->user_id), $link, 'reply') && config('einvoicing.partner.reply') === true
            && $doc->scope === 'member' && $doc->direction === 'in' && $doc->remote_id
            && $link->user_id == $doc->user_id && $doc->metadata['company'] === $link->company_id
            && $doc->metadata['buyer'] === $link->siren && ($doc->metadata['rule'] ?? 'B2B') === 'B2B'
            && in_array($doc->state, Document::TO_REVIEW, true)
            && ! $doc->events()->whereIn('code', ['fr:205', 'fr:206', 'fr:207', 'fr:208', 'fr:210', 'fr:211', 'fr:212', 'fr:213', 'fr:501', 'api:rejected', 'api:invalid'])->exists();
    }

    private function check(array $row, Link $link, int $id): void
    {
        if ($id < 1 || ($row['id'] ?? null) !== $id || ($row['company_id'] ?? null) !== $link->company_id
            || ($row['direction'] ?? null) !== 'in') {
            throw new DomainException('Document inattendu. Vérifiez la connexion de votre entreprise.');
        }
    }

    private function detail(PendingRequest $api, Link $link, int $id): array
    {
        $row = PartnerApi::data((clone $api)->get("invoices/$id"));
        $this->check($row, $link, $id);
        $data = $row['en_invoice'] ?? [];
        $buyer = data_get($data, 'buyer.legal_registration_identifier');
        if (! is_string($data['number'] ?? null) || blank($data['number']) || ! is_string(data_get($data, 'seller.name'))
            || ! is_numeric(data_get($data, 'totals.total_with_vat')) || ! is_string($data['currency_code'] ?? null)
            || (isset($data['type_code']) && ! is_string($data['type_code']) && ! is_int($data['type_code']))
            || (isset($data['totals']['amount_due_for_payment']) && ! is_numeric($data['totals']['amount_due_for_payment']))
            || (isset($data['totals']['total_without_vat']) && ! is_numeric($data['totals']['total_without_vat']))
            || (isset($data['totals']['total_vat_amount']) && ! is_numeric($data['totals']['total_vat_amount']))
            || (isset($data['issue_date']) && ! is_string($data['issue_date']))
            || (isset($data['payment_due_date']) && ! is_string($data['payment_due_date']))
            || (isset($buyer['value']) && in_array($buyer['scheme'] ?? '', ['0002', '0009'], true)
                && substr($buyer['value'], 0, 9) !== $link->siren)) {
            throw new DomainException('Données fournisseur incomplètes ou destinataire incohérent. Vérifiez la facture chez SUPER PDP.');
        }

        return $row;
    }

    private function original(PendingRequest $api, int $id): array
    {
        $limit = 8 * 1024 * 1024;
        $response = (clone $api)->accept('application/pdf, application/xml')->withOptions([
            'progress' => static function ($total, $received) use ($limit) {
                if (max($total, $received) > $limit) {
                    throw new DomainException('Original de plus de 8 Mo. Consultez le document chez SUPER PDP.');
                }
            },
        ])->get("invoices/$id", ['format' => 'original']);
        $file = $response->body();
        $type = strtolower(trim(explode(';', $response->header('Content-Type'))[0]));
        $pdf = $type === 'application/pdf' && str_starts_with($file, '%PDF-') && str_contains(substr($file, -1024), '%%EOF');
        $xml = false;
        if (in_array($type, ['application/xml', 'text/xml'], true) && strlen($file) <= $limit && ! str_contains($file, "\0")
            && ! preg_match('/<!DOCTYPE|<!ENTITY/i', $file) && trim($file) !== '') {
            $dom = new \DOMDocument;
            $xml = @$dom->loadXML($file, LIBXML_NONET) && ! $dom->doctype
                && in_array($dom->documentElement->localName, ['Invoice', 'CreditNote', 'CrossIndustryInvoice'], true);
        }
        if ($response->status() !== 200 || strlen($file) > $limit || ! ($pdf || $xml)) {
            throw new DomainException('Original absent, incomplet ou inattendu. Vérifiez le fichier PDF ou XML chez SUPER PDP.');
        }

        return [$file, $pdf ? 'pdf' : 'xml'];
    }

    /** Advance only after the encrypted original and its evidence have committed. */
    public function receive(PendingRequest $api, Link $link, User $user, bool $automatic = false): array
    {
        if (! self::open($link)) {
            return [0, false];
        }
        $recurring = $automatic && OperationApproval::enforced();
        $limit = $recurring ? RecurringExchange::BATCH : (OperationApproval::enforced() ? 1 : 3);
        $page = PartnerApi::data((clone $api)->get('invoices', array_filter([
            'direction' => 'in', 'order' => 'asc', 'limit' => $limit, 'starting_after_id' => $link->incoming_cursor,
        ])));
        $rows = PartnerSync::page($page, $link->incoming_cursor, $limit);
        $count = 0;
        foreach ($rows as $item) {
            $id = $item['id'];
            $this->check($item, $link, $id);
            $existing = Document::where('user_id', $user->id)->where('scope', 'member')->where('direction', 'in')->where('remote_id', $id)->first(['id', 'metadata']);
            if ($existing && $existing->metadata['company'] !== $link->company_id) {
                throw new DomainException('Ce document est rattaché à une autre entreprise.');
            }
            if (! $existing) {
                if ($recurring) {
                    if (! RecurringExchange::polling($user->fresh(), $link->fresh()) || ! self::open($link)) {
                        throw new DomainException('Relève suspendue pendant le traitement.');
                    }
                    if (! RecurringExchange::reserve($user, $link, 'receive', (string) $id)) {
                        return [$count, true];
                    }
                }
                PilotTrial::reserve($user, 'receive', $link->company_id.'|'.$id);
                $row = $this->detail($api, $link, $id);
                [$file, $format] = $this->original($api, $id);
                DB::transaction(function () use ($user, $link, $row, $file, $format, $recurring) {
                    $owner = User::lockForUpdate()->findOrFail($user->id);
                    if (! self::open($link) || ($recurring && ! RecurringExchange::polling($owner, $link->fresh()))) {
                        throw new DomainException('La réception a été suspendue.');
                    }
                    if (DocumentAccess::for($owner)['readonly']) {
                        throw new DomainException('Votre espace est en lecture seule.');
                    }
                    $doc = $this->archive->receive($owner, $row, $file, $format, $link);
                    foreach ($row['events'] ?? [] as $event) {
                        PartnerSync::record($doc, $event);
                    }
                    $owner->notify(new EInvoiceNotice('Nouvelle facture fournisseur', $doc->id));
                });
                $count++;
            }
            $link->update(['incoming_cursor' => $id]);
        }

        return [$count, $page['has_after']];
    }

    public function reply(User $user, Document $doc, string $choice, ?string $reason): void
    {
        if (! self::canReply($doc, PartnerAccess::link($user)) || ! in_array($choice, ['approve', 'refuse'], true)
            || ($choice === 'refuse' && ! isset(Exchange::REASONS[$reason]))) {
            throw new DomainException('Réponse indisponible. Vérifiez le dossier et le motif éventuel.');
        }
        $doc->bytes();
        $this->access->operate($user, 'reply', OperationApproval::document('reply', $doc, [
            'Décision' => $choice === 'approve' ? 'Accepter' : 'Refuser', 'Motif' => $reason ?? 'Aucun',
        ]), function (PendingRequest $api, Link $link) use ($user, $doc, $choice, $reason) {
            $row = $this->detail($api, $link, $doc->remote_id);
            $meta = $doc->metadata;
            if ($row['en_invoice']['number'] !== $meta['number'] || data_get($row, 'en_invoice.seller.name') !== $meta['counterparty']
                || data_get($row, 'en_invoice.currency_code') !== $meta['currency']
                || data_get($row, 'en_invoice.totals.total_with_vat') != $meta['total']
                || ($row['processing_rule'] ?? 'B2B') !== 'B2B') {
                throw new DomainException('Les données ont changé. Vérifiez la facture sur la plateforme.');
            }
            foreach ($row['events'] ?? [] as $event) {
                PartnerSync::record($doc, $event);
            }
            PartnerSync::refresh($api, $doc);
            $payload = ['invoice_id' => (int) $doc->remote_id, 'status_code' => $choice === 'approve' ? 'fr:205' : 'fr:210'];
            if ($choice === 'refuse') {
                $payload['details'] = [['reason' => $reason]];
            }
            DB::transaction(function () use ($doc, $user, $link, $payload) {
                $owner = User::lockForUpdate()->findOrFail($user->id);
                $current = Document::lockForUpdate()->findOrFail($doc->id);
                if (! PartnerGrants::allows($owner, $link, 'reply') || DocumentAccess::for($owner)['readonly']
                    || ! self::canReply($current, $link) || $current->digest !== $doc->digest
                    || ! Archive::log($current, 'intent-reply', 'request', ['by' => $owner->id, 'decision' => $payload])) {
                    throw new DomainException('Réponse déjà traitée ou indisponible. Vérifiez les derniers événements.');
                }
                PilotTrial::reserve($owner, 'reply', (string) $doc->id);
                $current->update(['state' => 'pending']);
            });
            try {
                $event = PartnerApi::data((clone $api)->post('invoice_events', $payload));
                if (($event['status_code'] ?? null) !== $payload['status_code']) {
                    throw new DomainException;
                }
                if (! PartnerSync::record($doc, $event)) {
                    throw new DomainException('Accusé déjà reçu.');
                }
            } catch (Throwable) {
                DB::transaction(function () use ($doc) {
                    $current = Document::lockForUpdate()->findOrFail($doc->id);
                    if ($current->state === 'pending') {
                        Archive::log($current, 'unknown-reply', 'uncertain');
                        $current->update(['state' => 'uncertain']);
                    }
                });
                throw new DomainException('Réponse non confirmée. Actualisez le journal. Aucun renvoi automatique.');
            }
        });
    }
}
