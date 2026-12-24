<?php

namespace App\Services\EInvoicing;

use DomainException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Delegated OAuth only. Never reuse the sandbox session or follow a redirect with credentials. */
final class PartnerApi
{
    public const HOST = 'https://api.superpdp.tech';

    private static function request(): PendingRequest
    {
        OperationApproval::guardNetwork();

        return Http::withoutRedirecting()->connectTimeout(4)->timeout(12)->acceptJson();
    }

    public static function oauth(string $action, #[\SensitiveParameter] array $params): Response
    {
        return self::request()->asForm()->post(self::HOST.'/oauth2/'.$action, [
            'client_id' => config('einvoicing.partner.client_id'),
            'client_secret' => config('einvoicing.partner.secret'),
        ] + $params);
    }

    public static function session(#[\SensitiveParameter] string $access): PendingRequest
    {
        return self::request()->baseUrl(self::HOST.'/v1.beta')->withToken($access);
    }

    public static function data(Response $response): array
    {
        if (! $response->successful() || ! is_array($response->json())) {
            throw new DomainException(match ($response->status()) {
                401, 403 => 'Accès refusé par SUPER PDP. Vérifiez votre autorisation ou reconnectez votre entreprise.',
                429 => 'SUPER PDP reçoit trop de demandes. Réessayez dans quelques minutes.',
                default => 'Réponse de SUPER PDP indisponible ou incomplète. Réessayez plus tard.',
            });
        }

        return $response->json();
    }
}
