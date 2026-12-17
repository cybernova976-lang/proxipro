<?php

namespace App\Support;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as Rules;

/** Only the fields printed on the PDF may enter the immutable snapshot. */
final class ToolDocumentInput
{
    public static function validator(array $input, bool $invoice): Rules
    {
        $percent = 'numeric|decimal:0,2|min:0|max:100';
        $rules = [
            'number' => ['required', 'string', 'max:48', 'regex:~^[\pL\pN][\pL\pN ._/-]*$~u'],
            'date' => 'required|date_format:Y-m-d',
            'seller_name' => 'required|string|max:160',
            'seller_address' => 'required|string|max:400',
            'seller_email' => 'nullable|email:rfc|max:254',
            'seller_phone' => 'nullable|string|max:30',
            'siret' => ['nullable', 'regex:/^\d{14}$/'],
            'tva_number' => 'nullable|string|max:40',
            'client_name' => 'required|string|max:160',
            'client_address' => 'required|string|max:400',
            'client_email' => 'nullable|email:rfc|max:254',
            'client_registration_number' => 'nullable|string|max:64',
            'client_vat_number' => 'nullable|string|max:40',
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
            'client_type' => 'required|in:individual,business',
            'service_date' => 'required|date_format:Y-m-d',
            'due_date' => 'required|date_format:Y-m-d|after_or_equal:date',
            'payment_terms' => 'required|string|max:1000',
            'early_payment_discount' => 'required|string|max:255',
            'payment_method' => 'required|in:virement,cheque,especes,carte,other',
            'late_penalty_rate' => 'nullable|required_if:client_type,business|'.$percent,
            'purchase_order_number' => 'nullable|string|max:100',
            'delivery_address' => 'nullable|string|max:400',
            'vat_exemption_reason' => 'nullable|string|max:255',
        ] : [
            'valid_until' => 'required|date_format:Y-m-d|after_or_equal:date',
            'deposit_percentage' => 'nullable|'.$percent,
            'execution_location' => 'nullable|string|max:255',
            'conditions' => 'nullable|string|max:2000',
        ];

        $validator = Validator::make($input, $rules, [
            'number.regex' => 'Utilisez des lettres, chiffres, espaces, points, tirets ou barres pour le numéro.',
            'siret.regex' => 'Le SIRET doit contenir 14 chiffres.',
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

        if ($invoice) {
            $validator->after(function (Rules $validator) use ($input) {
                if ($validator->errors()->isEmpty() && blank($input['vat_exemption_reason'] ?? null)
                    && DocumentTotals::hasZeroRate($input['items'], 0)) {
                    $validator->errors()->add('vat_exemption_reason', 'Précisez la raison de l’exonération pour les lignes à 0 % de TVA.');
                }
            });
        }

        return $validator;
    }

    public static function snapshot(array $data): array
    {
        $data['tax_rate'] = (float) $data['items'][0]['tax_rate'];
        $totals = DocumentTotals::compute($data['items'], $data['tax_rate']);

        // Keep the editable per-line rates, even if a line uses the default rate.
        unset($totals['items']);

        return $data + $totals;
    }
}
