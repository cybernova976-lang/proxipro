<?php

namespace App\Support;

/** Presets for the public generators. A preset never grants access or chooses a number. */
final class BusinessDocument
{
    public const TERMS = [
        'work-quote' => [
            'work_schedule' => ['Début et durée estimée', 'Ex. Début le 12 avril, intervention de 3 jours'],
            'work_travel' => ['Déplacement', 'Ex. Inclus ou chiffré dans une ligne séparée'],
            'work_waste' => ['Gestion des déchets', 'Quantités estimées, tri, collecte, nom et adresse des points de dépôt, coût'],
            'work_cover' => ['Assurance professionnelle', 'Si applicable, assureur, coordonnées et couverture géographique'],
        ],
        'service-quote' => [
            'service_delivery' => ['Livrables', 'Ex. Rapport et présentation au format PDF'],
            'service_schedule' => ['Délai et étapes', 'Ex. Une première version sous 5 jours ouvrés'],
            'service_scope' => ['Limites de la prestation', 'Ex. Deux retours inclus, impression sur devis séparé'],
        ],
    ];

    public static function defaults(string $tool, array $data): array
    {
        if ($tool === 'micro-invoice') {
            $data['legal_form'] = 'micro';
            // Micro-entrepreneurs can also collect VAT. Ask instead of assuming a franchise.
            if ($data['vat_regime'] !== 'local') {
                $data['vat_regime'] = '';
                $data['default_rate'] = 0;
                $data['vat_exemption_reason'] = '';
            }
        }
        if ($tool === 'work-quote') {
            $data['operation_type'] = 'mixed';
        }
        if ($tool === 'no-vat-invoice') {
            $data['vat_regime'] = $data['vat_regime'] === 'local' ? 'local' : 'franchise';
            $data['default_rate'] = 0;
            $data['vat_exemption_reason'] = CommercialIdentity::REASONS[$data['vat_regime']];
        }

        if ($tool === 'deposit-invoice') {
            $data['deposit_percentage'] = 30;
            $data['payment_terms'] = 'Acompte payable à la commande';
        }

        return $data;
    }

    /** Only the computed deposit lines are invoiced. Keep the original basis for edits. */
    public static function depositLines(array $data): array
    {
        $percentage = (float) $data['deposit_percentage'];
        $basis = DocumentTotals::depositBases($data['items'], 0, $percentage);
        $items = [];
        foreach ($basis as $rate => $price) {
            if ($price > 0) {
                $items[] = [
                    'description' => 'Acompte de '.DocumentTotals::formatRate($percentage).' % sur '.$data['reference'],
                    'quantity' => 1, 'unit_price' => $price, 'tax_rate' => (float) $rate,
                ];
            }
        }

        return $items;
    }

    public static function editable(array $data): array
    {
        if (isset($data['basis_items'])) {
            $data['items'] = $data['basis_items'];
            unset($data['basis_items']);
        }

        return $data;
    }

    public static function conditions(array $data): string
    {
        $parts = [];
        foreach (self::TERMS[$data['tool_page'] ?? ''] ?? [] as $field => [$label]) {
            if (filled($data[$field] ?? null)) {
                $parts[] = $label.' — '.$data[$field];
            }
        }
        if (filled($data['conditions'] ?? null)) {
            $parts[] = $data['conditions'];
        }

        return implode("\n", $parts);
    }
}
