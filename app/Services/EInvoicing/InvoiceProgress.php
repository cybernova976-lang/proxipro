<?php

namespace App\Services\EInvoicing;

use App\Models\ElectronicDocument as Document;

/** Locate the last known state in the teaching sequence. Never infer receipt from a deposit. */
final class InvoiceProgress
{
    public const STEPS = ['Création', 'Factur-X', 'Adresse', 'Envoi', 'Réception', 'Décision', 'Paiement', 'Encaissement'];

    public static function locate(Document $doc): ?array
    {
        if (! in_array($doc->circuit, ['invoice', 'supplier'], true)
            || ($doc->direction === 'in' && $doc->scope === 'member' && ! $doc->remote_id)) {
            return null;
        }
        $step = match ($doc->state) {
            'prepared' => [2, 'Contrôlez le fichier et les informations du client avant tout dépôt.'],
            'directory' => [3, 'Vérifiez que l’adresse correspond au bon établissement.'],
            'api:uploaded', 'api:validated', 'api:accepted', 'api:acknowledged', 'api:sent', 'fr:200', 'fr:201' =>
                [4, 'Attendez le retour de la plateforme du client avant de conclure à la réception.'],
            'api:invalid', 'api:rejected', 'fr:213', 'fr:501' => [4, 'Rejet signalé. Consultez le motif dans le journal avant toute correction.'],
            'incoming', 'api:received', 'fr:202', 'fr:203' => [5, 'La réception est signalée. La décision du client et le règlement restent distincts.'],
            'fr:204', 'fr:205', 'fr:206' => [6, 'Consultez la réponse du client et vérifiez le montant restant dû.'],
            'fr:207', 'fr:208', 'fr:210' => [6, 'Consultez le motif et contactez votre interlocuteur avant de poursuivre.'],
            'fr:211', 'partial' => [7, 'Vérifiez les mouvements bancaires et le solde de la facture.'],
            'fr:212' => [8, 'L’encaissement a été déclaré. Vérifiez le montant et conservez les justificatifs.'],
            default => null,
        };
        if (! $step) {
            return null;
        }

        return ['number' => $step[0], 'title' => self::STEPS[$step[0] - 1], 'hint' => $step[1]];
    }
}
