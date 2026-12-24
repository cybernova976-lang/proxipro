<?php

namespace App\Services\EInvoicing;

use App\Models\ElectronicDocument as Document;
use App\Models\User;

/** Count documents, never attempts or repeated webhook events. Read no invoice contents. */
final class PilotEvidence
{
    /** A local request or response is not a partner event. Never combine steps from different sales. */
    public static function sandbox(): ?array
    {
        $id = config('einvoicing.sandbox.user_id');
        if (! $id || ! ($tester = User::find($id, ['id'])) || ! SuperPdp::enabled($tester)) {
            return null;
        }
        $base = Document::where('scope', Archive::sandboxScope())->where('user_id', $tester->id)
            ->whereNull('pro_invoice_id');
        $sale = (clone $base)->where('direction', 'out')->where('slot', 'sale')
            ->first(['id', 'state', 'remote_id']);
        $events = $sale?->events()->get(['token', 'code', 'remote_id']) ?? collect();
        $tokens = $events->pluck('token');
        $remote = $events->filter(fn ($e) => $e->remote_id && str_starts_with($e->token, 'event-'))->pluck('code');
        $submitted = $sale?->remote_id && $tokens->contains('intent-submit') && $tokens->contains('result-submit');
        $matched = $submitted && $tokens->contains('matched-sale');
        $purchases = (clone $base)->where('direction', 'in')->whereNotNull('remote_id');
        $responded = static fn (string $intent, string $code) => (clone $purchases)
            ->whereHas('events', fn ($q) => $q->where('token', 'intent-'.$intent))
            ->whereHas('events', fn ($q) => $q->where('token', 'like', 'event-%')
                ->whereNotNull('remote_id')->where('code', $code))->exists();

        return [
            'sale' => [
                'Dépôt chez SUPER PDP' => $submitted,
                'Contrôle du numéro, des entreprises, de la devise et du montant' => $matched,
                'Réception par la plateforme du client (202)' => $matched && $remote->contains('fr:202'),
                'Mise à disposition du client (203)' => $matched && $remote->contains('fr:203'),
                'Encaissement fictif (212)' => $matched && $tokens->contains('intent-payment') && $remote->contains('fr:212'),
            ],
            'purchases' => [
                'Approbation (205)' => $responded('approve', 'fr:205'),
                'Refus (210)' => $responded('refuse', 'fr:210'),
            ],
            'review' => $sale && in_array($sale->state, [...Document::ALERTS, 'pending'], true),
        ];
    }

    public static function counts(?array $participants = null): array
    {
        $base = Document::where('scope', 'member');
        if ($participants !== null) {
            $base->whereIn('user_id', $participants);
        }
        $sales = (clone $base)->where('direction', 'out');
        $sent = (clone $sales)->whereNotNull('remote_id');
        $in = (clone $base)->where('direction', 'in')->whereNotNull('remote_id');
        $ack = static fn (array $codes) => fn ($q) => $q->where('token', 'like', 'partner-%')
            ->whereNotNull('remote_id')->whereIn('code', $codes);
        $reply = (clone $in)->whereHas('events', fn ($q) => $q->where('token', 'intent-reply'));

        return [
            'Dépôts confirmés par SUPER PDP' => (clone $sent)->whereHas('events', fn ($q) => $q->where('token', 'result-submit'))->count(),
            'Ventes reçues ou mises à disposition (202 ou 203)' => (clone $sent)->whereHas('events', $ack(['fr:202', 'fr:203']))->count(),
            'Originaux reçus dans Prokejem' => (clone $in)->whereHas('events', fn ($q) => $q->where('token', 'original'))->count(),
            'Approbations avec retour 205' => (clone $reply)->whereHas('events', $ack(['fr:205']))->count(),
            'Refus avec retour 210' => (clone $reply)->whereHas('events', $ack(['fr:210']))->count(),
            'Encaissements avec retour 212' => (clone $sent)->whereHas('events', $ack(['fr:212']))->count(),
            'Factures avec données déclaratives transmises' => (clone $sales)->whereHas('events', fn ($q) => $q->where('code', 'report-sent'))->count(),
        ];
    }
}
