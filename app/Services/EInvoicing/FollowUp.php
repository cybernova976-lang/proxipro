<?php

namespace App\Services\EInvoicing;

use App\Models\ElectronicDocument as Document;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FollowUp
{
    public const ACTIONS = ['review' => 'Analyse en cours', 'waiting' => 'Réponse attendue',
        'corrected' => 'Correction préparée', 'done' => 'Suivi interne terminé', 'reopen' => 'Suivi rouvert'];

    public static function guide(Document $doc): string
    {
        return match ($doc->state) {
            'uncertain', 'pending' => 'Consultez la référence du dépôt et rapprochez le retour de la plateforme avant toute nouvelle tentative. Ne renvoyez pas la facture.',
            'fr:210' => 'Vérifiez le motif du refus avec votre interlocuteur. Si le montant doit être rectifié, rapprochez l’avoir de la facture initiale.',
            'fr:207', 'fr:208' => 'Identifiez le point contesté, rassemblez les justificatifs et notez la réponse attendue avant de poursuivre.',
            'ppf-error', 'report-error' => 'Vérifiez la période, le régime et les montants déjà déclarés avec votre comptable avant de rectifier.',
            default => 'Retrouvez le motif dans le journal. Vérifiez le destinataire, les identifiants et les montants avant de préparer une correction.',
        };
    }

    public static function history(User $user, Document $doc)
    {
        return DB::table('einvoice_followups')->where('user_id', $user->id)->where('document_id', $doc->id)
            ->latest('id')->paginate(8, ['*'], 'suivi')->through(function ($row) {
                $row->note = $row->note ? Crypt::decryptString($row->note) : null;

                return $row;
            });
    }

    public static function append(User $user, int $id, array $data): void
    {
        DB::transaction(function () use ($user, $id, $data) {
            $doc = Document::where('user_id', $user->id)->where('scope', 'member')->lockForUpdate()->findOrFail($id);
            $latest = DB::table('einvoice_followups')->where('document_id', $id)->where('user_id', $user->id)->max('id');
            if ($doc->state !== $data['state'] || (int) $latest !== (int) $data['previous']
                || (! $latest && ! in_array($doc->state, [...Document::ALERTS, 'pending'], true))) {
                throw ValidationException::withMessages(['action' => 'Le dossier a évolué. Actualisez le journal avant de continuer.']);
            }
            DB::table('einvoice_followups')->insert([
                'user_id' => $user->id, 'document_id' => $id, 'state' => $doc->state,
                'action' => $data['action'], 'created_at' => now(),
                'note' => filled($data['note'] ?? null) ? Crypt::encryptString($data['note']) : null,
            ]);
        });
    }
}
