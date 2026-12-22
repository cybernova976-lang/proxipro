<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

final class EInvoiceNotice extends Notification
{
    public function __construct(private string $title, private ?int $doc = null) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'electronic_invoice', 'icon' => 'fas fa-file-invoice', 'color' => '#4f46e5',
            'title' => $this->title,
            'message' => $this->doc ? 'Ouvrez le dossier dans votre espace Pro pour consulter le détail.' : 'Vérifiez la connexion de votre entreprise et relancez la synchronisation.',
            'action_url' => $this->doc ? route('pro.einvoices.show', $this->doc) : route('pro.einvoices.index', ['tab' => 'inbox']),
        ];
    }
}
