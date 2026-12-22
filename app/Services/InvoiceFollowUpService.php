<?php

namespace App\Services;

use App\Models\ProInvoice;
use App\Models\User;
use App\Notifications\InvoiceReminderSentNotification;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Suivi des factures impayées.
 *
 * 1. Pour tous les comptes : une facture envoyée dont l'échéance est passée
 *    devient « En retard » toute seule.
 * 2. Avantage Premium, à la demande du prestataire pour cette facture : un
 *    rappel unique part au client après le délai choisi, à l'adresse où la
 *    facture a été envoyée.
 *
 * Jamais de rappel pour une facture payée ou annulée. Si le serveur d'e-mails
 * échoue, l'envoi est retenté aux passages suivants, mais plus après 30 jours
 * de retard : un rappel aussi tardif relève d'un échange direct.
 */
class InvoiceFollowUpService
{
    public const DELAY_DAYS = 3;
    public const DAYS = [1, 3, 7, 14];

    public const GIVE_UP_AFTER_DAYS = 30;

    /** Factures envoyées dont l'échéance est dépassée : elles passent « En retard ». */
    public function markOverdue(): int
    {
        return ProInvoice::query()
            ->where('status', 'sent')
            ->whereNull('paid_at')
            ->where('kind', '!=', ProInvoice::KIND_CREDIT_NOTE)
            ->whereRaw(ProInvoice::BALANCE_SQL.' >= 0.005')
            ->whereNotNull('due_date')
            ->where('due_date', '<', now()->toDateString())
            ->update(['status' => 'overdue']);
    }

    public function due(): Builder
    {
        return ProInvoice::query()
            ->whereIn('status', ['sent', 'overdue'])
            ->whereRaw(ProInvoice::BALANCE_SQL.' >= 0.005')
            ->whereNull('paid_at')
            ->where('kind', '!=', ProInvoice::KIND_CREDIT_NOTE)
            ->where('reminder_enabled', true)
            ->whereNull('reminder_sent_at')
            ->whereNotNull('sent_to_email')
            ->whereNotNull('due_date')
            ->where(function ($query) {
                foreach (self::DAYS as $days) {
                    $query->orWhere(fn ($q) => $q->where('reminder_days',$days)
                        ->where('due_date', '<', today()->subDays($days-1)->toDateString()));
                }
            })
            ->where('due_date', '>=', now()->subDays(self::GIVE_UP_AFTER_DAYS)->toDateString());
    }

    /** Date prévue du rappel, ou null si aucun rappel ne partira. */
    public function plannedFor(ProInvoice $invoice): ?Carbon
    {
        if (! $invoice->reminder_enabled || ! $this->canPlan($invoice)) {
            return null;
        }

        return Carbon::parse($invoice->due_date)->addDays((int) ($invoice->reminder_days ?? self::DELAY_DAYS));
    }

    /** Le rappel peut-il encore être demandé pour cette facture ? */
    public function canPlan(ProInvoice $invoice): bool
    {
        return in_array($invoice->status, ['sent', 'overdue'], true) && $invoice->sent_to_email
            && ! $invoice->isCreditNote() && ! $invoice->paid_at && $invoice->balance() > 0
            && $invoice->due_date && ! $invoice->reminder_sent_at
            && ! $invoice->due_date->lessThan(now()->subDays(self::GIVE_UP_AFTER_DAYS)->startOfDay());
    }

    /** @return array{overdue: int, sent: int, failed: int} */
    public function run(): array
    {
        $result = ['overdue' => $this->markOverdue(), 'sent' => 0, 'failed' => 0];

        foreach ($this->due()->select('id')->lazyById(50) as $candidate) {
            try {
                // Même verrou que les règlements et avoirs. Ne jamais rejouer un envoi SMTP.
                $invoice = DB::transaction(function () use ($candidate) {
                    $current = $this->due()->lockForUpdate()->find($candidate->id);
                    if (! $current || ! $this->canPlan($current)) {
                        return null;
                    }
                    $owner = $current->user;
                    if (! $owner?->is_active || ! $owner->hasActiveProSubscription()) {
                        return null;
                    }
                    $this->send($current, $owner);
                    $current->update(['reminder_sent_at' => now()]);

                    return $current;
                });
                if (! $invoice) {
                    continue;
                }
                $result['sent']++;
                $invoice->user->notify(new InvoiceReminderSentNotification($invoice));
            } catch (\Throwable $exception) {
                report($exception);
                $result['failed']++;
            }
        }

        return $result;
    }

    private function send(ProInvoice $invoice, User $owner): void
    {
        $sender = $owner->company_name ?: $owner->name;
        $message = 'Le solde de la facture '.$invoice->invoice_number.', soit '
            .number_format($invoice->balance(), 2, ',', ' ').' € TTC, était à régler pour le '
            .$invoice->due_date->format('d/m/Y').'. Ceci est un rappel unique, envoyé automatiquement à la demande de '
            .$sender.'. Si votre règlement est déjà parti, vous pouvez ignorer ce message.';

        $pdf = Pdf::loadView('pro.invoice-pdf', ['user' => $owner, 'invoice' => $invoice]);
        $pdf->setPaper('a4');

        Mail::send('emails.invoice', ['invoice' => $invoice, 'user' => $owner, 'customMessage' => $message],
            function ($mail) use ($invoice, $owner, $sender, $pdf) {
                $mail->to($invoice->sent_to_email)
                    ->replyTo([$owner->email => $sender]) // tableau : remplace l’adresse de réponse globale au lieu de s’y ajouter
                    ->subject('Rappel — Facture '.$invoice->invoice_number.' - '.$sender)
                    ->attachData($pdf->output(), 'Facture_'.$invoice->invoice_number.'.pdf', ['mime' => 'application/pdf']);
            });
    }
}
