<?php

namespace App\Services\EInvoicing;

use App\Models\ElectronicDocument as Document;

/** Count documents, never attempts or repeated webhook events. Read no invoice contents. */
final class PilotEvidence
{
    public static function counts(): array
    {
        $base = Document::where('scope', 'member');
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
