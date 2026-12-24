<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;

final class EInvoicePilotAlert extends Notification
{
    use Concerns\SendsWebPushNotifications;

    public function __construct(private ?array $signal = null, private bool $application = false, private bool $approval = false, private bool $privateAccess = false, private bool $incident = false) {}

    public function via(object $notifiable): array
    {
        // An operational alert is independent of the member's personal invoice preferences.
        return $notifiable instanceof User && $notifiable->isPrincipalAdmin() ? ['database'] : [];
    }

    public function toArray(object $notifiable): array
    {
        if ($this->signal) {
            return $this->signal;
        }
        if ($this->privateAccess) {
            return [
                'type' => 'electronic_invoice', 'icon' => 'fas fa-file-invoice', 'color' => '#4f46e5',
                'title' => 'Demande de production contrôlée',
                'message' => 'Vérifiez les autorisations demandées par l’espace privé.',
                'action_url' => route('admin.einvoices'),
            ];
        }
        if ($this->approval) {
            return [
                'type' => 'electronic_invoice', 'icon' => 'fas fa-shield-alt', 'color' => '#b45309',
                'title' => $this->incident ? 'Opération interrompue à contrôler' : 'Opération réelle à valider',
                'message' => $this->incident ? 'Consultez le journal et vérifiez le résultat avant toute reprise.' : 'Vérifiez les données et le coût avant toute transmission.',
                'action_url' => route('admin.einvoices.approvals', $this->incident ? ['history' => 1] : []),
            ];
        }
        if ($this->application) {
            return [
                'type' => 'electronic_invoice', 'icon' => 'fas fa-file-invoice', 'color' => '#4f46e5',
                'title' => 'Nouvelle demande de participation',
                'message' => 'Consultez les candidatures au pilote et les besoins d’accompagnement.',
                'action_url' => route('admin.einvoices').'#candidatures',
            ];
        }

        return [
            'type' => 'electronic_invoice', 'icon' => 'fas fa-file-invoice', 'color' => '#b45309',
            'title' => 'Facturation électronique à vérifier',
            'message' => 'Consultez les incidents du pilote avant toute reprise.',
            'action_url' => route('admin.einvoices').'#incidents',
        ];
    }
}
