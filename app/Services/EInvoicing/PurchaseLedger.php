<?php

namespace App\Services\EInvoicing;

use App\Models\ElectronicDocument as Document;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class PurchaseLedger
{
    public const CATEGORIES = [
        'none' => 'À classer', 'materials' => 'Achats et matières', 'contractors' => 'Sous-traitance',
        'travel' => 'Déplacements', 'premises' => 'Locaux et énergie', 'equipment' => 'Matériel et fournitures',
        'software' => 'Logiciels et télécoms', 'fees' => 'Honoraires', 'insurance' => 'Assurances',
        'promotion' => 'Communication', 'other' => 'Autres dépenses',
    ];

    public const STATES = [
        'late' => 'En retard', 'soon' => 'Dans les 7 jours', 'open' => 'À payer', 'undated' => 'Sans échéance',
        'paid' => 'Réglée', 'credit' => 'Avoir', 'review' => 'À vérifier', 'excluded' => 'Hors suivi',
    ];

    public static function owned(User $user): Builder
    {
        return Document::where('user_id', $user->id)->where('scope', 'member')->where('direction', 'in');
    }

    /** Do not round a foreign-currency amount or infer VAT. */
    public static function cents(mixed $value): ?int
    {
        if (! is_scalar($value) || ! preg_match('/^(-?)(\d{1,12})(?:\.(\d{1,2})0*)?$/D', (string) $value, $parts)) {
            return null;
        }

        return ($parts[1] === '-' ? -1 : 1) * ((int) $parts[2] * 100 + (int) str_pad($parts[3] ?? '', 2, '0'));
    }

    private static function date(?string $date): ?string
    {
        if (! $date || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)) {
            return null;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $date : null;
    }

    public static function line(Document $document, CarbonImmutable $today): array
    {
        $meta = $document->metadata;
        $entry = $meta['expense'] ?? [];
        $due = self::date(array_key_exists('due', $entry) ? $entry['due'] : ($meta['due_date'] ?? null));
        $issue = self::date($meta['issue_date'] ?? null);
        $paid = $entry['paid'] ?? null;
        $category = $entry['category'] ?? 'none';
        $total = self::cents($meta['total']);
        $balance = self::cents($meta['balance'] ?? $meta['total']);
        $type = (string) ($meta['type_code'] ?? '380');
        $state = match (true) {
            ! empty($entry['excluded']) => 'excluded',
            in_array($type, ['381', '396', '261'], true) || $total < 0 => 'credit',
            in_array($document->state, [...Document::ALERTS, 'pending', 'fr:206', 'fr:211', 'fr:212'], true)
                || ! in_array($type, ['380', '386', '384', '389'], true)
                || $balance === null || $total === null || $balance < 0 || empty($meta['currency']) => 'review',
            $paid || $balance === 0 => 'paid',
            ! $due => 'undated',
            $due < $today->toDateString() => 'late',
            $due <= $today->addDays(7)->toDateString() => 'soon',
            default => 'open',
        };

        return compact('meta', 'entry', 'issue', 'due', 'paid', 'category', 'total', 'balance', 'state') + [
            'id' => $document->id, 'source' => $document->source(), 'ref' => $document->reference,
            'digest' => $document->digest, 'status' => $document->state,
        ];
    }

    public static function rows(User $user, array $filters): Collection
    {
        $today = CarbonImmutable::today('Europe/Paris');

        return self::owned($user)->select(['id', 'scope', 'direction', 'metadata', 'state', 'remote_id', 'reference', 'digest'])
            ->where('state', '!=', 'replaced')->lazyById(200)
            ->map(fn ($doc) => self::line($doc, $today))
            ->filter(fn ($row) => (empty($filters['category']) || $row['category'] === $filters['category'])
                && (empty($filters['month']) || str_starts_with((string) $row['issue'], $filters['month'].'-'))
                && (empty($filters['state']) || $row['state'] === $filters['state']))
            ->collect()->sortBy(fn ($row) => sprintf('%02d-%s-%012d', array_search($row['state'], array_keys(self::STATES), true),
                $row['due'] ?: '9999-12-31', $row['id']))->values();
    }

    public static function csv(Collection $rows): void
    {
        $file = fopen('php://output', 'wb');
        fwrite($file, "\xEF\xBB\xBF");
        $write = static function (array $values) use ($file) {
            $cells = array_map(static function ($value, $column) {
                $text = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $value);
                if ($column >= 7 && $column <= 10 && preg_match('/^-?\d+(,\d+)?$/D', $text)) {
                    return $text;
                }

                return preg_match('/^[\s\p{Z}\p{Cf}]*[=+@\-＝＋＠－]/u', $text) ? "'".$text : $text;
            }, $values, array_keys($values));
            fputcsv($file, $cells, ';', '"', '');
        };
        $write(['Fournisseur', 'Numéro', 'Émission', 'Échéance', 'Catégorie', 'Suivi', 'Réglée le',
            'HT', 'TVA facturée', 'TTC', 'Net initial à payer', 'Devise', 'Type de pièce', 'Origine', 'Statut du document', 'Référence', 'SHA-256']);
        $decimal = static fn ($value) => is_numeric($value) ? str_replace('.', ',', (string) $value) : '';
        foreach ($rows as $row) {
            $meta = $row['meta'];
            $write([$meta['counterparty'], $meta['number'], $row['issue'], $row['due'], self::CATEGORIES[$row['category']],
                self::STATES[$row['state']], $row['paid'], $decimal($meta['net'] ?? null), $decimal($meta['vat'] ?? null),
                $decimal($meta['total']), $decimal($meta['balance'] ?? null), $meta['currency'], $meta['type_code'] ?? '',
                $row['source'], Document::STATES[$row['status']] ?? $row['status'], $row['ref'], $row['digest']]);
        }
        fclose($file);
    }
}
