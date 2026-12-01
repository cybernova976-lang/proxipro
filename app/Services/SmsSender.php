<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Envoi d'un SMS. Le service est choisi par config('services.sms.driver') :
 * « brevo » envoie réellement (crédits SMS du compte Brevo), « log » écrit
 * seulement le message dans le journal et n'est jamais accepté en production.
 */
class SmsSender
{
    private const BREVO_URL = 'https://api.brevo.com/v3/transactionalSMS/send';

    public static function enabled(): bool
    {
        return match (config('services.sms.driver')) {
            'brevo' => filled(config('services.sms.brevo_key')),
            'log' => ! app()->environment('production'),
            default => false,
        };
    }

    /**
     * @param  string  $recipient  numéro au format international, chiffres seuls (ex. 262639123456)
     *
     * @throws RuntimeException si le SMS n'a pas pu être envoyé
     */
    public function send(string $recipient, string $text): void
    {
        if (! self::enabled()) {
            throw new RuntimeException('Aucun service SMS n’est configuré.');
        }

        if (config('services.sms.driver') === 'log') {
            Log::info('SMS non envoyé (service « log »)', ['to' => $recipient, 'text' => $text]);

            return;
        }

        $response = Http::timeout(15)->acceptJson()
            ->withHeaders(['api-key' => (string) config('services.sms.brevo_key')])
            ->post(self::BREVO_URL, [
                'sender' => mb_substr((string) config('services.sms.sender'), 0, 11),
                'recipient' => $recipient,
                'content' => $text,
                'type' => 'transactional',
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Envoi du SMS refusé par Brevo (HTTP '.$response->status().') : '.mb_substr($response->body(), 0, 300));
        }
    }
}
