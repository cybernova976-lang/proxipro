<?php

namespace App\Services\EInvoicing;

use App\Models\ElectronicDocument as Document;
use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;

/** Re-read one sale and one supplier original locally, on the owner's request only. */
final class PilotExchangeCheck
{
    private static function key(Link $link): string
    {
        return "einvoices:proof:{$link->user_id}:{$link->id}:{$link->company_id}:{$link->siren}";
    }

    public static function last(?Link $link): ?array
    {
        return $link?->verified() ? Cache::store('database')->get(self::key($link)) : null;
    }

    public static function run(User $user): array
    {
        $link = PartnerAccess::link($user);
        if (! PartnerAccess::ready($user, $link)) {
            throw new DomainException('Vérifiez votre accès aux échanges avant de contrôler les originaux.');
        }
        $base = Document::where('user_id', $user->id)->where('scope', 'member')->where('remote_id', '>', 0);
        $sale = (clone $base)->where('direction', 'out')->where('circuit', 'invoice')->whereNotNull('pro_invoice_id')
            ->whereHas('events', fn ($q) => $q->where('token', 'result-submit'))
            ->orderByDesc('id')->first();
        $result = ['checked' => now()->timestamp, 'sent' => false, 'delivered' => false, 'received' => false, 'failed' => false];
        try {
            if ($sale) {
                self::original($sale);
                $intent = $sale->events()->where('token', 'intent-submit')->first()?->proof;
                $receipt = $sale->events()->where('token', 'result-submit')->first()?->proof;
                if (! PartnerSync::owns($link, $sale) || ($intent['confirmed_by'] ?? null) !== $user->id
                    || ($intent['sha256'] ?? null) !== $sale->digest || ($intent['reference'] ?? null) !== $sale->reference
                    || ($receipt['external_id'] ?? null) !== $sale->reference || ($receipt['id'] ?? null) !== (int) $sale->remote_id
                    || ($receipt['company_id'] ?? null) !== $link->company_id || ($receipt['direction'] ?? null) !== 'out'
                    || ! $sale->verifiedXml()) {
                    throw new DomainException;
                }
                $result['sent'] = true;
                $event = $sale->events()->where('token', 'like', 'partner-%')->whereNotNull('remote_id')
                    ->whereIn('code', ['fr:202', 'fr:203'])->orderByDesc('remote_id')->first();
                if ($event) {
                    if ($event->token !== 'partner-'.$event->remote_id || ($event->proof['invoice_id'] ?? null) !== (int) $sale->remote_id
                        || ($event->proof['id'] ?? null) !== (int) $event->remote_id || ($event->proof['status_code'] ?? null) !== $event->code) {
                        throw new DomainException;
                    }
                    $result['delivered'] = true;
                }
            }
        } catch (DomainException|DecryptException) {
            $result['failed'] = true;
        }
        unset($sale);
        $incoming = (clone $base)->where('direction', 'in')->where('circuit', 'supplier')->latest('id')->first();
        try {
            if ($incoming) {
                self::original($incoming);
                $source = $incoming->events()->where('token', 'original')->first()->proof['source'] ?? [];
                if (($source['id'] ?? null) !== (int) $incoming->remote_id || ($source['direction'] ?? null) !== 'in'
                    || ($source['company_id'] ?? null) !== $link->company_id || ($incoming->metadata['company'] ?? null) !== $link->company_id
                    || ($incoming->metadata['buyer'] ?? null) !== $link->siren) {
                    throw new DomainException;
                }
                $result['received'] = true;
            }
        } catch (DomainException|DecryptException) {
            $result['failed'] = true;
        }

        // The dashboard receives only time and flags. No partner data, amounts or references.
        if (! Cache::store('database')->put(self::key($link), $result, now()->addDay())) {
            throw new DomainException('Contrôle non enregistré. Réessayez plus tard.');
        }

        return $result;
    }

    private static function original(Document $document): void
    {
        if (in_array($document->state, [...Document::ALERTS, 'pending'], true) || $document->bytes() === '') {
            throw new DomainException;
        }
        $document->verifyOriginalEvent();
    }
}
