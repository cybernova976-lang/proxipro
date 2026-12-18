<?php

namespace App\Support;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as Rules;

/** Only validated document fields and the original basis of a deposit enter the snapshot. */
final class ToolDocumentInput
{
    public static function validator(array $input, bool $invoice): Rules
    {
        $percent = 'numeric|decimal:0,2|min:0|max:100';
        $rules = CommercialIdentity::rules() + [
            'reference' => 'nullable|string|max:48',
            'date' => 'required|date_format:Y-m-d',
            'client_name' => 'required|string|max:160',
            'client_address' => 'required|string|max:255',
            'client_email' => 'nullable|email:rfc|max:254',
            'subject' => 'required|string|max:255',
            'operation_type' => 'required|in:services,goods,mixed',
            'items' => 'required|array|list|min:1|max:50',
            'items.*' => 'array:description,quantity,unit_price,discount_percent,tax_rate',
            'items.*.description' => 'required|string|max:500',
            'items.*.quantity' => 'required|numeric|decimal:0,2|min:0.01|max:999999',
            'items.*.unit_price' => 'required|numeric|decimal:0,2|min:0|max:9999999.99',
            'items.*.discount_percent' => 'nullable|'.$percent,
            'items.*.tax_rate' => 'required|'.$percent,
            'notes' => 'nullable|string|max:2000',
        ];
        $rules += $invoice ? [
            'service_date' => 'required|date_format:Y-m-d',
            'due_date' => 'required|date_format:Y-m-d|after_or_equal:date',
            'payment_terms' => 'required|string|max:1000',
            'early_payment_discount' => 'required|string|max:255',
            'payment_method' => 'required|in:virement,cheque,especes,carte,other',
            'late_penalty_rate' => 'nullable|required_if:client_type,business|'.$percent,
            'purchase_order_number' => 'nullable|string|max:100',
            'delivery_address' => 'nullable|string|max:255',
        ] : [
            'valid_until' => 'required|date_format:Y-m-d|after_or_equal:date',
            'deposit_percentage' => 'nullable|'.$percent,
            'execution_location' => 'nullable|string|max:255',
            'conditions' => 'nullable|string|max:2000',
        ];

        $tool = ToolCatalog::documentPage($invoice ? 'invoice' : 'quote', $input['tool_page'] ?? null);
        $rules['tool_page'] = 'sometimes|string|in:'.$tool;
        foreach (BusinessDocument::TERMS[$tool] ?? [] as $field => $info) {
            $rules[$field] = 'nullable|string|max:500';
        }
        if ($tool === 'quote-to-invoice') {
            $rules['reference'] = 'required|string|max:48';
            $rules['quote_confirmed'] = 'accepted';
        }
        if ($tool === 'deposit-invoice') {
            $rules['reference'] = 'required|string|max:48';
            $rules['deposit_percentage'] = 'required|numeric|decimal:0,2|min:0.01|max:99.99';
        }
        if ($tool === 'no-vat-invoice') {
            $rules['vat_regime'][] = 'not_in:standard';
        }

        $validator = Validator::make($input, $rules, CommercialIdentity::messages() + [
            'deposit_percentage.*' => 'Vérifiez le pourcentage d’acompte indiqué.',
            'quote_confirmed.accepted' => 'Vérifiez l’accord du client et les acomptes avant de créer la facture.',
            'reference.required' => 'Indiquez le numéro du devis ou du contrat.',
            'vat_regime.not_in' => 'Choisissez un motif sans TVA ou utilisez le générateur classique.',
            'items.max' => 'Le document peut contenir jusqu’à 50 lignes.',
            'required' => 'Complétez le champ « :attribute ».',
            'after_or_equal' => 'La date de fin doit être égale ou postérieure à la date du document.',
            'late_penalty_rate.required_if' => 'Indiquez le taux des pénalités de retard pour le client professionnel.',
            'items.*.quantity.*' => 'Indiquez une quantité positive avec deux décimales au maximum.',
            'items.*.unit_price.*' => 'Indiquez un prix positif ou nul avec deux décimales au maximum.',
            'items.*.tax_rate.*' => 'Indiquez un taux de TVA de 0 à 100 %.',
        ], [
            'seller_name' => 'Émetteur', 'client_name' => 'Client', 'number' => 'Numéro',
            'seller_address' => 'Votre adresse', 'client_address' => 'Adresse du client',
            'items.*.description' => 'Désignation', 'subject' => 'Objet',
        ]);

        $validator->after(function (Rules $validator) use ($input, $invoice, $tool) {
            if ($validator->errors()->isEmpty()) {
                if ($tool === 'deposit-invoice' && ! BusinessDocument::depositLines($input)) {
                    $validator->errors()->add('deposit_percentage', 'L’acompte doit atteindre au moins un centime hors taxes.');
                }
                foreach (CommercialIdentity::problems($input, $invoice) as $field => $message) {
                    $validator->errors()->add($field, $message);
                }
            }
        });

        return $validator;
    }

    public static function snapshot(array $data): array
    {
        $data['automatic_number'] = true;
        $data['vat_exemption_reason'] = CommercialIdentity::REASONS[$data['vat_regime']] ?? ($data['vat_exemption_reason'] ?? null);
        if (($data['tool_page'] ?? null) === 'deposit-invoice') {
            $data['basis_items'] = $data['items'];
            $data['items'] = BusinessDocument::depositLines($data);
        }
        $data['tax_rate'] = (float) $data['items'][0]['tax_rate'];
        $totals = DocumentTotals::compute($data['items'], $data['tax_rate']);

        // Keep the editable per-line rates, even if a line uses the default rate.
        unset($totals['items']);

        return $data + $totals;
    }
}
