<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

final class EInvoiceNotice extends Notification
{
    public function __construct(private string $title, private ?int $doc = null, private bool $volume = false, private bool $pilot = false, private bool $recovered = false) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        if ($this->pilot) {
            return [
                'type' => 'electronic_invoice', 'icon' => 'fas fa-file-invoice', 'color' => '#4f46e5',
                'title' => $this->title,
                'message' => 'Consultez la prochaine étape dans votre espace professionnel.',
                'action_url' => route('pro.einvoices.partner.index'),
            ];
        }
        if ($this->volume) {
            return [
                'type' => 'electronic_invoice', 'icon' => 'fas fa-file-invoice', 'color' => '#4f46e5',
                'title' => $this->title,
                'message' => 'Consultez votre volume de factures électroniques. Aucun supplément automatique.',
                'action_url' => route('pro.einvoices.index').'#volume',
            ];
        }

        return [
            'type' => 'electronic_invoice', 'icon' => 'fas fa-file-invoice', 'color' => '#4f46e5',
            'title' => $this->title,
            'message' => $this->recovered ? 'La relève a repris. Consultez les derniers retours dans votre espace Pro.'
                : ($this->doc ? 'Ouvrez le dossier dans votre espace Pro pour consulter le détail.' : 'Vérifiez la connexion de votre entreprise et relancez la synchronisation.'),
            'action_url' => $this->doc ? route('pro.einvoices.show', $this->doc) : route('pro.einvoices.index', ['tab' => 'inbox']),
        ];
    }
}
