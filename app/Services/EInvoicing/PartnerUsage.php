<?php

namespace App\Services\EInvoicing;

use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use ZipArchive;

/** Monthly provider aggregates. Never extract the archive or import names, users or invoice details. */
final class PartnerUsage
{
    private const LIMIT = 2097152;

    public static function read(string $path): array
    {
        $error = new DomainException('Utilisez le relevé SUPER PDP contenant price_breakdown.csv ou ce fichier CSV seul.');
        $zip = null;
        if (file_get_contents($path, false, null, 0, 4) === "PK\x03\x04") {
            if (! class_exists(ZipArchive::class)) {
                throw new DomainException('Importez uniquement le CSV price_breakdown.csv sur ce serveur.');
            }
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::RDONLY) !== true || $zip->numFiles > 100) {
                throw $error;
            }
            $name = 'price_breakdown.csv';
            $meta = $zip->statName($name);
            if (! $meta || $meta['size'] > self::LIMIT || ($meta['encryption_method'] ?? 0) !== 0) {
                throw $error;
            }
            $stream = $zip->getStream($name);
        } else {
            $stream = fopen($path, 'rb');
        }
        if (! $stream) {
            throw $error;
        }
        try {
            $data = stream_get_contents($stream, self::LIMIT + 1);
            if (! is_string($data) || strlen($data) > self::LIMIT || str_contains($data, "\0")
                || ($zip && (strlen($data) !== $meta['size'] || crc32($data) !== $meta['crc']))) {
                throw $error;
            }
        } finally {
            fclose($stream);
            $zip?->close();
        }

        $csv = fopen('php://temp', 'w+b');
        fwrite($csv, str_starts_with($data, "\xEF\xBB\xBF") ? substr($data, 3) : $data);
        rewind($csv);
        $next = static fn () => fgetcsv($csv, 0, ',', '"', '');
        $rows = $ids = [];
        try {
            if ($next() !== ['company_id', 'company_number', 'formal_name', 'invoice_count', 'kyb_count']) {
                throw $error;
            }
            while (($row = $next()) !== false) {
                if ($row === [null]) {
                    continue;
                }
                if (count($row) !== 5 || count($rows) >= 10000 || ! preg_match('/^[1-9]\d{0,14}$/D', $row[0])
                    || ! preg_match('/^\d{9}$/D', $row[1]) || ! preg_match('/^\d{1,9}$/D', $row[3])
                    || ! preg_match('/^\d{1,9}$/D', $row[4]) || isset($rows[$row[0]]) || isset($ids[$row[1]])) {
                    throw new DomainException('Ligne invalide ou dupliquée dans le relevé. Vérifiez le fichier et la période.');
                }
                $ids[$row[1]] = true;
                $rows[$row[0]] = ['company_id' => (int) $row[0], 'siren' => $row[1],
                    'invoice_count' => (int) $row[3], 'kyb_count' => (int) $row[4]];
            }
        } finally {
            fclose($csv);
        }

        return array_values($rows) ?: throw $error;
    }

    public static function import(User $actor, string $path, string $month, bool $replace): int
    {
        abort_unless($actor->isPrincipalAdmin(), 403);
        if (! preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D', $month) || $month > now('Europe/Paris')->format('Y-m')) {
            throw new DomainException('Sélectionnez le mois du relevé, au plus tard le mois en cours.');
        }
        $rows = self::read($path);
        $known = Link::whereNotNull('company_id')->whereNotNull('verified_siren')->pluck('verified_siren', 'company_id');
        $matched = 0;
        $imported = now();
        foreach ($rows as $i => $row) {
            if ($known->get($row['company_id']) === $row['siren']) {
                $matched++;
            } elseif ($known->has($row['company_id']) || $known->containsStrict($row['siren'])) {
                throw new DomainException('Le SIREN et la référence SUPER PDP ne correspondent pas. Relevé refusé.');
            }
            $rows[$i] += ['actor_id' => $actor->id, 'imported_at' => $imported, 'month' => $month];
        }
        if (! $matched) {
            throw new DomainException('Aucune entreprise raccordée ne correspond à ce relevé.');
        }

        DB::transaction(function () use ($month, $rows, $replace) {
            $previous = DB::table('einvoice_usage')->where('month', $month);
            if ((clone $previous)->lockForUpdate()->first()) {
                if (! $replace) {
                    throw new DomainException('Un relevé existe déjà pour ce mois. Confirmez son remplacement.');
                }
                $previous->delete();
            }
            foreach (array_chunk($rows, 100) as $batch) {
                DB::table('einvoice_usage')->insert($batch);
            }
        });

        return $matched;
    }

    public static function summary(Collection $rows): array
    {
        $units = $rows->sum('invoice_count');
        $checks = $rows->sum('kyb_count');
        $tariff = InvoiceEconomics::monthlyApi($units);
        $details = $rows->mapWithKeys(static fn ($row) => [$row->company_id => [
            'siren' => $row->siren, 'units' => $row->invoice_count, 'checks' => $row->kyb_count,
            'cost' => 2 * $row->kyb_count + ($units ? $tariff * $row->invoice_count / $units : 0),
        ]]);
        $cost = $tariff + 2 * $checks;
        $imported = $rows->first()?->imported_at ?? null;

        return compact('units', 'checks', 'details', 'cost', 'imported');
    }
}
