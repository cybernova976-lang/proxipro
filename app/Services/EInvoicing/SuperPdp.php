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

    public static function enabled(User $user): bool
    {
        $test = config('einvoicing.sandbox');

        return $user->exists && (string) $test['user_id'] === (string) $user->id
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
        if (! self::enabled($user)) {
            throw new DomainException('Aucun compte de test associé.');
        }
        $cfg = config('einvoicing.sandbox');
        $token = $this->json($this->http()->asForm()->post(self::HOST.'/oauth2/token', [
            'grant_type' => 'client_credentials', 'client_id' => $cfg['client_id'], 'client_secret' => $cfg['secret'],
        ]))['access_token'] ?? null;
        if (! is_string($token) || blank($token)) {
            throw new DomainException('Connexion de test refusée.');
        }
        $session = $this->http()->withToken($token)->baseUrl(self::HOST.'/v1.beta');
        $company = $this->json($session->get('companies/me'));
        if (($company['env'] ?? null) !== 'sandbox' || ($company['id'] ?? null) !== (int) $cfg['company_id']
            || (($company['number_scheme'] ?? null) === 'fr_siren' && ($company['number'] ?? null) !== $cfg['seller'])) {
            throw new DomainException('Connexion bloquée. Vérifiez l’environnement et l’entreprise de test.');
        }
        $this->session = $session;

        return $this;
    }

    private function api(): PendingRequest
    {
        return clone ($this->session ?? throw new DomainException('Session de test requise.'));
    }

    public function directory(string $siren): array
    {
        $list = $this->json($this->api()->get('french_directory/entries', ['number' => $siren]));

        return collect($list['data'] ?? [])->filter(fn ($row) => ($row['is_active'] ?? false) === true
            && data_get($row, 'company.number') === $siren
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
        if (! $this->owns($result, 'out')) {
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
        $page = $this->json($this->api()->get('invoices', array_filter([
            'direction' => $direction, 'order' => 'asc', 'limit' => 10, 'starting_after_id' => $after,
        ])));

        return $page['data'] ?? [];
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

        return $list['data'] ?? [];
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
        $result = $this->json($this->api()->post($payment ? 'b2c_payments' : 'b2c_transactions', ['data' => [$payload]]));
        if (! data_get($result, 'data.0.id')) {
            throw new DomainException('Remise à vérifier sur la plateforme de test.');
        }

        return $result;
    }
}
