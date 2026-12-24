<?php

namespace App\Services;

use App\Support\FrenchRegistration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Public directory data is a suggestion, never a proof of ownership or a tax regime. */
final class CompanyRegister
{
    private const API = 'https://recherche-entreprises.api.gouv.fr/search';

    public static function lookup(string $number, bool $forInvitation = false): array
    {
        $empty = ['company' => null];
        if (! FrenchRegistration::valid($number)) {
            return $empty + ['status' => 'invalid'];
        }
        try {
            $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(7)
                ->get(self::API, ['q' => $number, 'per_page' => 1]);
        } catch (ConnectionException) {
            return $empty + ['status' => 'unavailable'];
        }
        if (! $response->successful() || ! is_array($response->json('results'))) {
            return $empty + ['status' => 'unavailable'];
        }
        $company = $response->json('results.0');
        $siren = substr($number, 0, 9);
        if (! is_array($company) || ($company['siren'] ?? null) !== $siren
            || ($company['statut_diffusion'] ?? 'O') !== 'O') {
            return $empty + ['status' => 'unknown'];
        }
        $offices = [$company['siege'] ?? null];
        if (strlen($number) === 14) {
            $offices = array_merge($offices, (array) ($company['matching_etablissements'] ?? []));
        }
        foreach ($offices as $office) {
            $siret = $office['siret'] ?? null;
            if (! is_string($siret) || strlen($siret) !== 14 || ! str_starts_with($siret, $number)
                || ! FrenchRegistration::valid($siret) || ($office['statut_diffusion_etablissement'] ?? 'O') !== 'O') {
                continue;
            }
            if (($company['etat_administratif'] ?? null) !== 'A' || ($office['etat_administratif'] ?? null) !== 'A') {
                $closed = ($company['etat_administratif'] ?? '') === 'C' || ($office['etat_administratif'] ?? '') === 'F';

                return $empty + ['status' => $closed ? 'closed' : 'unknown'];
            }
            $name = $company['nom_complet'] ?? '';
            if (! is_string($name) || blank($name)) {
                break;
            }
            $code = (string) ($company['nature_juridique'] ?? '');
            if ($forInvitation) {
                if ($code !== '1000' || ($company['statut_diffusion'] ?? '') !== 'O'
                    || ($office['statut_diffusion_etablissement'] ?? '') !== 'O'
                    || $number !== $siret || ! preg_match('/^\d{5}$/D', $office['code_postal'] ?? '')
                    || blank($office['libelle_voie'] ?? null) || blank($office['libelle_commune'] ?? null)) {
                    return $empty + ['status' => 'unknown'];
                }
                $street = implode(' ', array_filter([
                    $office['numero_voie'] ?? null, $office['indice_repetition'] ?? null,
                    $office['type_voie'] ?? null, $office['libelle_voie'],
                ]));

                return ['status' => 'active', 'company' => [
                    'siret' => $siret, 'company_name' => trim($name), 'address' => trim($street),
                    'postal_code' => $office['code_postal'], 'city' => trim($office['libelle_commune']),
                    'country' => 'France',
                ]];
            }
            // Codes 5710 and 5499 alone do not tell us how many shareholders there are.
            [$label, $form] = match ($code) {
                '1000' => ['Entreprise individuelle', 'EI'],
                '5710' => ['SAS ou SASU', null], '5720' => ['SASU', 'SASU'],
                '5499' => ['SARL ou EURL', null], '5498' => ['EURL', 'EURL'],
                '6540' => ['SCI', 'SCI'], '9220' => ['Association déclarée', 'association'],
                '5599', '5699' => ['SA', 'SA'],
                default => ['Forme à préciser', null],
            };

            return ['status' => 'active', 'company' => [
                'name' => trim($name), 'address' => is_string($office['adresse'] ?? null) ? trim($office['adresse']) : '',
                'siret' => $siret, 'siren' => $siren, 'legal' => $label, 'form' => $form,
                'category' => $code === '1000' ? 'ei' : (str_starts_with($code, '5') || $code === '6540' ? 'entreprise' : null),
            ]];
        }

        return $empty + ['status' => 'unknown'];
    }
}
