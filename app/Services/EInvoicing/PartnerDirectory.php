<?php

namespace App\Services\EInvoicing;

use App\Models\ProInvoice;
use App\Models\SuperPdpConnection as Link;
use App\Support\FrenchRegistration;
use DomainException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

final class PartnerDirectory
{
    // A redirect's flash data can be consumed by a simultaneous presence request.
    // The short-lived list is for display only. Sending always requires a fresh lookup.
    private static function key(Link $link, ProInvoice $invoice): string
    {
        return "pdp:entries:{$link->user_id}:{$link->id}:{$invoice->id}:".Cii::siren($invoice->client_registration_number);
    }

    public static function remember(Link $link, ProInvoice $invoice, array $entries): void
    {
        Cache::put(self::key($link, $invoice), Crypt::encrypt($entries), 300);
    }

    public static function choices(Link $link, ProInvoice $invoice): ?array
    {
        $cached = Cache::get(self::key($link, $invoice));

        return $cached ? Crypt::decrypt($cached) : null;
    }

    /** French addresses are returned with the Peppol prefix, even when registered through PPF. */
    public static function recipients(PendingRequest $api, string $siren): array
    {
        if (strlen($siren) !== 9 || ! FrenchRegistration::valid($siren)) {
            throw new DomainException('Vérifiez le SIREN du destinataire.');
        }
        $entries = PartnerApi::data((clone $api)->get('french_directory/entries', ['number' => $siren]));
        $addresses = [];
        foreach (self::rows($entries) as $entry) {
            $id = $entry['identifier'] ?? null;
            if (($entry['is_active'] ?? null) === true && ! ($entry['is_replyto'] ?? false)
                && data_get($entry, 'company.number') === $siren && is_string($id)
                && preg_match('/^0225:'.$siren.'(?:_[A-Za-z0-9._-]{1,79})?$/D', $id)) {
                $addresses[$id] = (string) data_get($entry, 'company.formal_name', '');
            }
        }

        return $addresses;
    }

    /** Registration is offered by the partner during consent. Never move or replace a line on the user's behalf. */
    public static function reception(PendingRequest $api, Link $link): array
    {
        $entries = PartnerApi::data((clone $api)->get('directory_entries'));
        $lines = [];
        foreach (self::rows($entries) as $entry) {
            if (($entry['directory'] ?? '') !== 'ppf' || ($entry['is_replyto'] ?? false)
                || data_get($entry, 'company.id') !== $link->company_id || ! is_string($entry['identifier'] ?? null)) {
                continue;
            }
            $identifier = Str::start($entry['identifier'], '0225:');
            if (! preg_match('/^0225:'.$link->siren.'(?:_[A-Za-z0-9._-]{1,79})?$/D', $identifier)) {
                continue;
            }
            $effective = substr($entry['effective_date'] ?? '', 0, 10);
            $lines[$identifier] = match ($entry['status'] ?? '') {
                'created' => ! $effective || $effective <= today('Europe/Paris')->toDateString() ? 'created' : 'pending',
                'pending' => 'pending', default => 'error',
            };
        }
        if (in_array('created', $lines, true)) {
            $national = self::recipients($api, $link->siren);
            foreach ($lines as $id => $state) {
                if ($state === 'created') {
                    $lines[$id] = isset($national[$id]) ? 'active' : 'pending';
                }
            }
        }

        return $lines;
    }

    private static function rows(array $page): array
    {
        if (! is_array($page['data'] ?? null) || ! array_is_list($page['data'])) {
            throw new DomainException('Annuaire indisponible. Réessayez avant de poursuivre.');
        }

        return $page['data'];
    }
}
