<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;

final class EInvoiceCostAlert extends Notification
{
    public function via(object $notifiable): array
    {
        return $notifiable instanceof User && $notifiable->isPrincipalAdmin() ? ['database'] : [];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'electronic_invoice', 'icon' => 'fas fa-file-invoice', 'color' => '#b45309',
            'title' => 'Suivi SUPER PDP',
            'message' => 'Des frais ou des raccordements sont à contrôler dans votre tableau de bord.',
            'action_url' => route('admin.einvoices').'#cost-alerts',
        ];
    }
}
