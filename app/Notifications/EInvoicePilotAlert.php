<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

final class EInvoicePilotAlert extends Notification
{
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'electronic_invoice', 'icon' => 'fas fa-file-invoice', 'color' => '#b45309',
            'title' => 'Facturation électronique à vérifier',
            'message' => 'Consultez les incidents du pilote avant toute reprise.',
            'action_url' => route('admin.einvoices').'#incidents',
        ];
    }
}
