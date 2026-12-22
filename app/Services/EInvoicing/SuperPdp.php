<?php

namespace App\Services\EInvoicing;

use App\Models\User;
use DomainException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** SUPER PDP v1.beta. One designated sandbox, never an arbitrary member's tenant. */
final class SuperPdp
{
    private const HOST = 'https://api.superpdp.tech';

    private ?PendingRequest $session = null;

    private bool $canReport = false;

    public static function enabled(User $user): bool
    {
        $test = config('einvoicing.sandbox');

        return $user->exists && (int) $user->id > 0 && (string) $test['user_id'] === (string) $user->id
            && ctype_digit((string) $test['company_id']) && (int) $test['company_id'] > 0
            && filled($test['client_id']) && filled($test['secret'])
            && preg_match('/^\d{9}$/D', (string) $test['seller'])
            && preg_match('/^\d{9}$/D', (string) $test['buyer'])
            && $test['seller'] !== $test['buyer'];
    }

    private function http(): PendingRequest
    {
        return Http::withoutRedirecting()->connectTimeout(4)->timeout(15)->acceptJson();
    }

    private function json(Response $response): array
    {
        if (! $response->successful() || ! is_array($response->json())) {
            throw new DomainException('Réponse SUPER PDP indisponible ou inattendue. Vérifiez le compte de test.');
        }

        return $response->json();
    }

    public function connect(User $user): self
    {
        $this->session = null;
        $this->canReport = false;
        if (! self::enabled($user)) {
            throw new DomainException('Aucun compte de test associé.');
        }
        $cfg = config('einvoicing.sandbox');
        $pair = SandboxPair::configured();
        $token = $this->json($this->http()->asForm()->post(self::HOST.'/oauth2/token', [
            'grant_type' => 'client_credentials', 'client_id' => $cfg['client_id'], 'client_secret' => $cfg['secret'],
        ]))['access_token'] ?? null;
        if (! is_string($token) || blank($token)) {
            throw new DomainException('Connexion de test refusée.');
        }
        $session = $this->http()->withToken($token)->baseUrl(self::HOST.'/v1.beta');
        $company = $this->json($session->get('companies/me'));
        if (($company['env'] ?? null) !== 'sandbox' || ($company['id'] ?? null) !== (int) $cfg['company_id']
            || ($pair && (($company['number_scheme'] ?? null) !== 'sandbox' || ($company['number'] ?? null) !== $pair->seller))
            || (! $pair && (($company['number_scheme'] ?? null) !== 'fr_siren' || ($company['number'] ?? null) !== $cfg['seller']))) {
            throw new DomainException('Connexion bloquée. Vérifiez l’environnement et l’entreprise de test.');
        }
        $this->canReport = in_array($company['vat_regime'] ?? null, ['monthly', 'quarterly', 'simplified'], true)
            && ! ($company['has_vat_on_debits'] ?? false);
        $this->session = $session;

        return $this;
    }

    private function api(): PendingRequest
    {
        return clone ($this->session ?? throw new DomainException('Session de test requise.'));
    }

    public function directory(string $siren): array
    {
        if ($pair = SandboxPair::configured()) {
            // The token only sees its own Peppol entries. Cross-check the other endpoint against the platform's example.
            $entries = $this->json($this->api()->get('directory_entries'));
            $active = collect($entries['data'] ?? [])->contains(fn ($row) => ($row['identifier'] ?? null) === $pair->sender
                && ($row['directory'] ?? null) === 'peppol' && ($row['status'] ?? null) === 'created'
                && ! ($row['is_replyto'] ?? false));
            if (! $active || $siren !== $pair->buyer) {
                throw new DomainException('Adresse émettrice ou destinataire de test non confirmé.');
            }
            $sample = $this->json($this->api()->get('invoices/generate_test_invoice', ['format' => 'en16931']));
            if (! $pair->matches($sample)) {
                throw new DomainException('Le destinataire proposé par SUPER PDP ne correspond pas au pilote. Aucun dépôt effectué.');
            }

            return [$pair->recipient];
        }

        $list = $this->json($this->api()->get('french_directory/entries', ['number' => $siren]));

        return collect($list['data'] ?? [])->filter(fn ($row) => ($row['is_active'] ?? false) === true
            && ! ($row['is_replyto'] ?? false) && data_get($row, 'company.number') === $siren
            && preg_match('/^0225:'.$siren.'[A-Za-z0-9._-]{0,80}$/D', $row['identifier'] ?? ''))
            ->pluck('identifier')->unique()->values()->all();
    }

    public function validateFile(string $pdf): array
    {
        $result = $this->json($this->api()->attach('file', $pdf, 'factur-x.pdf', ['Content-Type' => 'application/pdf'])
            ->post('validation_reports'));
        if (count($result['data'] ?? []) !== 1 || data_get($result, 'data.0.is_valid') !== true) {
            throw new DomainException('Le contrôle SUPER PDP ne valide pas ce fichier. Aucun dépôt effectué.');
        }

        return $result;
    }

    public function submit(string $pdf, string $reference): array
    {
        $result = $this->json($this->api()->withBody($pdf, 'application/pdf')
            ->post('invoices?external_id='.rawurlencode($reference)));
        if (! $this->owns($result, 'out') || ($result['external_id'] ?? null) !== $reference) {
            throw new DomainException('Dépôt à rapprocher du compte de test.');
        }

        return $result;
    }

    public function owns(array $invoice, string $direction): bool
    {
        return ($invoice['company_id'] ?? null) === (int) config('einvoicing.sandbox.company_id')
            && ($invoice['direction'] ?? null) === $direction && is_int($invoice['id'] ?? null) && $invoice['id'] > 0;
    }

    public function invoices(string $direction, int $after): array
    {
        return $this->invoicePage($direction, $after)['data'];
    }

    private function invoicePage(string $direction, int $after): array
    {
        $page = $this->json($this->api()->get('invoices', array_filter([
            'direction' => $direction, 'order' => 'asc', 'limit' => 10, 'starting_after_id' => $after,
        ])));

        if (! is_array($page['data'] ?? null) || ! array_is_list($page['data']) || count($page['data']) > 10
            || (array_key_exists('has_after', $page) && ! is_bool($page['has_after']))
            || (! $page['data'] && ($page['has_after'] ?? false))) {
            throw new DomainException('Liste des factures de test incomplète.');
        }

        return $page;
    }

    /** A lost receipt may only be recovered if there is exactly one match across the sandbox. */
    public function uniqueDeposit(string $reference): int
    {
        $after = 0;
        $match = null;
        for ($page = 0; $page < 10; $page++) {
            $batch = $this->invoicePage('out', $after);
            foreach ($batch['data'] as $row) {
                if (! is_array($row) || ! $this->owns($row, 'out') || $row['id'] <= $after) {
                    throw new DomainException('Liste des dépôts de test incohérente. Aucun renvoi automatique.');
                }
                $after = $row['id'];
                if (($row['external_id'] ?? null) === $reference) {
                    if ($match !== null) {
                        throw new DomainException('Plusieurs dépôts portent la même référence. Aucun renvoi automatique.');
                    }
                    $match = $after;
                }
            }
            if (! ($batch['has_after'] ?? count($batch['data']) === 10)) {
                return $match ?? throw new DomainException('Aucun dépôt retrouvé. Aucun renvoi automatique.');
            }
        }

        throw new DomainException('Recherche de dépôt incomplète. Vérifiez le compte de test sans renvoyer la facture.');
    }

    public function invoice(int $id, string $direction): array
    {
        $invoice = $this->json($this->api()->get("invoices/$id"));
        if (! $this->owns($invoice, $direction) || $invoice['id'] !== $id) {
            throw new DomainException('Ce document ne correspond pas au compte de test.');
        }

        return $invoice;
    }

    public function download(int $id): array
    {
        $response = $this->api()->accept('application/pdf, application/xml')->withOptions([
            'progress' => static function ($total, $received) {
                if (max($total, $received) > 8 * 1024 * 1024) {
                    throw new DomainException('Fichier fournisseur trop volumineux pour cet essai.');
                }
            },
        ])->get("invoices/$id/download");
        $content = $response->body();
        $type = strtolower(trim(explode(';', $response->header('Content-Type'))[0]));
        if (! $response->successful() || strlen($content) > 8 * 1024 * 1024 || ! match ($type) {
            'application/pdf' => str_starts_with($content, '%PDF-'),
            'application/xml', 'text/xml' => str_starts_with(ltrim($content, "\xEF\xBB\xBF \t\r\n"), '<'),
            default => false,
        }) {
            throw new DomainException('Original fournisseur indisponible ou de format inattendu.');
        }

        return [$content, $type === 'application/pdf' ? 'pdf' : 'xml'];
    }

    public function events(int $id, int $after): array
    {
        $list = $this->json($this->api()->get('invoice_events', array_filter([
            'invoice_id' => $id, 'starting_after_id' => $after, 'limit' => 50,
        ])));

        if (! is_array($list['data'] ?? null) || ! array_is_list($list['data'])) {
            throw new DomainException('Liste des événements de test incomplète.');
        }

        return $list['data'];
    }

    public function event(int $id, string $code, array $details = []): array
    {
        $result = $this->json($this->api()->post('invoice_events', array_filter([
            'invoice_id' => $id, 'status_code' => $code, 'details' => $details,
        ])));
        if (($result['invoice_id'] ?? null) !== $id || ($result['status_code'] ?? null) !== $code) {
            throw new DomainException('Événement à rapprocher du compte de test.');
        }

        return $result;
    }

    public function report(array $payload, bool $payment): array
    {
        $this->checkReporting();
        $result = $this->json($this->api()->post($payment ? 'b2c_payments' : 'b2c_transactions', ['data' => [$payload]]));
        if (! data_get($result, 'data.0.id')) {
            throw new DomainException('Remise à vérifier sur la plateforme de test.');
        }

        return $result;
    }

    public function checkReporting(): void
    {
        if (! $this->canReport) {
            throw new DomainException('Vérifiez le régime de TVA de l’entreprise fictive dans SUPER PDP. Cet exemple de services exige la TVA sur les encaissements.');
        }
    }
}
