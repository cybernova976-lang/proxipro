<?php

namespace App\Services\EInvoicing;

use App\Models\ProClient;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TransferCsv
{
    public const HEADERS = [
        'clients' => ['nom', 'email', 'telephone', 'adresse', 'ville', 'entreprise'],
        'catalog' => ['description', 'prix_ht', 'tva'],
    ];

    public static function parse(string $file, string $type): array
    {
        $stream = fopen($file, 'rb');
        $line = preg_replace('/^\xEF\xBB\xBF/', '', (string) fgets($stream));
        $delimiter = substr_count($line, ';') > substr_count($line, ',') ? ';' : ',';
        $header = array_map(fn ($value) => Str::lower(Str::ascii(trim((string) $value))), str_getcsv($line, $delimiter, '"', ''));
        if ($header !== self::HEADERS[$type]) {
            throw ValidationException::withMessages(['csv' => 'En-tête incorrect. Utilisez le modèle CSV proposé.']);
        }
        $rows = [];
        $i = 1;
        while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $i++;
            if ($cells === [null]) {
                continue;
            }
            if (count($rows) >= 500) {
                throw ValidationException::withMessages(['csv' => 'Importez au maximum 500 lignes par fichier.']);
            }
            if (count($cells) !== count($header) || ! mb_check_encoding($cells, 'UTF-8')
                || preg_match('/[\x00-\x1F]/', implode('', $cells))) {
                throw ValidationException::withMessages(['csv' => "Vérifiez les colonnes et l’encodage UTF-8 de la ligne $i."]);
            }
            $values = array_map(fn ($value) => preg_replace("/^'(?=[=+@-])/", '', trim($value)), $cells);
            if ($type === 'catalog') {
                [$description, $price, $vat] = $values;
                $row = ['description' => $description, 'price' => str_replace(',', '.', $price),
                    'vat' => $vat === '' ? null : str_replace(',', '.', $vat)];
                $rules = ['description' => 'required|string|max:500', 'price' => 'required|numeric|decimal:0,2|min:0|max:9999999999.99',
                    'vat' => 'nullable|numeric|decimal:0,2|min:0|max:100'];
            } else {
                $row = array_combine(['name', 'email', 'phone', 'address', 'city', 'company'], array_map(fn ($s) => $s === '' ? null : $s, $values));
                $rules = ['name' => 'required|string|max:255', 'email' => 'nullable|email|max:255',
                    'phone' => 'nullable|string|max:20', 'address' => 'nullable|string|max:255',
                    'city' => 'nullable|string|max:100', 'company' => 'nullable|string|max:255'];
            }
            $check = Validator::make($row, $rules);
            if ($check->fails()) {
                throw ValidationException::withMessages(['csv' => "Ligne $i · ".$check->errors()->first()]);
            }
            $rows[] = $row;
        }
        fclose($stream);
        if (! $rows) {
            throw ValidationException::withMessages(['csv' => 'Ajoutez au moins une ligne sous les titres.']);
        }

        return $rows;
    }

    private static function keys(array $row): array
    {
        if (isset($row['description'])) {
            return [hash('sha256', Str::lower(Str::squish($row['description'])))];
        }

        return array_filter([
            $row['email'] ? 'email:'.Str::lower(trim($row['email'])) : null,
            'name:'.Str::lower(Str::squish($row['name']).'|'.Str::squish((string) $row['company'])),
        ]);
    }

    /** Repeat comparisons under the owner lock on confirmation. Never overwrite an existing client. */
    public static function classify(User $user, string $type, array $rows): array
    {
        $known = [];
        if ($type === 'clients') {
            foreach (ProClient::where('provider_id', $user->id)->select('name', 'company', 'email')->cursor() as $client) {
                foreach (self::keys($client->toArray()) as $key) {
                    $known[$key] = true;
                }
            }
        } else {
            $known = array_fill_keys(DB::table('pro_catalog_items')->where('user_id', $user->id)->pluck('key')->all(), true);
        }
        $result = [];
        foreach ($rows as $row) {
            $keys = self::keys($row);
            $duplicate = (bool) array_intersect_key(array_flip($keys), $known);
            $result[] = ['data' => $row, 'duplicate' => $duplicate];
            if (! $duplicate) {
                foreach ($keys as $key) {
                    $known[$key] = true;
                }
            }
        }

        return $result;
    }

    public static function apply(User $user, string $type, array $rows): int
    {
        return DB::transaction(function () use ($user, $type, $rows) {
            User::lockForUpdate()->findOrFail($user->id);
            $records = [];
            foreach (self::classify($user, $type, $rows) as $entry) {
                if ($entry['duplicate']) {
                    continue;
                }
                $row = $entry['data'];
                $records[] = $row + ['created_at' => now()] + ($type === 'catalog'
                    ? ['user_id' => $user->id, 'key' => self::keys($row)[0]]
                    : ['provider_id' => $user->id, 'status' => 'active', 'source' => 'manual', 'updated_at' => now()]);
            }
            foreach (array_chunk($records, 60) as $group) {
                DB::table($type === 'catalog' ? 'pro_catalog_items' : 'pro_clients')->insert($group);
            }

            return count($records);
        });
    }

    public static function export(User $user, string $type, bool $template): void
    {
        $file = fopen('php://output', 'wb');
        fwrite($file, "\xEF\xBB\xBF");
        fputcsv($file, self::HEADERS[$type], ';', '"', '');
        if (! $template) {
            $query = $type === 'clients'
                ? DB::table('pro_clients')->where('provider_id', $user->id)->select('name', 'email', 'phone', 'address', 'city', 'company')
                : DB::table('pro_catalog_items')->where('user_id', $user->id)->select('description', 'price', 'vat');
            foreach ($query->orderBy('id')->cursor() as $row) {
                $cells = array_map(static function ($value) {
                    $plain = trim(preg_replace('/[\x00-\x1f]+/', ' ', (string) $value));
                    return preg_match('/^[=+\-@]/', $plain) ? "'".$plain : $plain;
                }, (array) $row);
                fputcsv($file, $cells, ';', '"', '');
            }
        }
        fclose($file);
    }
}
