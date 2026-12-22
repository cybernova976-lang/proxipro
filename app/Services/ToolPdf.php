<?php

namespace App\Services;

use App\Models\ProInvoice;
use App\Models\ProQuote;
use App\Models\ToolDocument;
use App\Models\User;
use App\Support\BusinessDocument;
use App\Support\CommercialIdentity;
use App\Support\DocumentTotals;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Arr;

final class ToolPdf
{
    public static function record(ToolDocument $document): ProInvoice|ProQuote
    {
        $data = $document->payload;
        $invoice = $document->kind === 'invoice';
        $record = $invoice ? new ProInvoice() : new ProQuote();
        $record->fill(Arr::only($data, $record->getFillable()));
        $record->items = DocumentTotals::compute($data['items'], $data['tax_rate'])['items'];
        $record->seller_snapshot = isset($data['automatic_number']) ? CommercialIdentity::snapshot($data) : [
            'name' => $data['seller_name'], 'address' => $data['seller_address'],
            'email' => $data['seller_email'] ?? '', 'phone' => $data['seller_phone'] ?? '',
            'siret' => $data['siret'] ?? '', 'tva_number' => $data['tva_number'] ?? '',
        ];
        $record->created_at = $data['date'];
        $record->status = 'issued';
        if ($invoice) {
            if ($document->toolKey() === 'deposit-invoice') {
                $record->kind = ProInvoice::KIND_DEPOSIT;
                $record->deposit_percentage = $data['deposit_percentage'];
            }
            $record->invoice_number = $data['number'];
            $record->finalized_at = $data['date'];
            $record->setRelation('quote', null);
        } else {
            $record->conditions = BusinessDocument::conditions($data);
            $record->quote_number = $data['number'];
            $record->issued_at = $data['date'];
            $record->is_free = true;
        }

        return $record;
    }

    public static function render(ToolDocument $document): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView('pro.'.$document->kind.'-pdf', [
            $document->kind => self::record($document), 'user' => new User(), 'toolExport' => true, 'statusLabel' => 'À régler',
        ])->setPaper('a4');
    }
}
