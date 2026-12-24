<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;

final class EInvoicePilotAlert extends Notification
{
    public function __construct(private bool $application = false) {}

    public function via(object $notifiable): array
    {
        // An operational alert is independent of the member's personal invoice preferences.
        return $notifiable instanceof User && $notifiable->isPrincipalAdmin() ? ['database'] : [];
    }

    public function toArray(object $notifiable): array
    {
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
