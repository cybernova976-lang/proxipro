<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

final class AccountantNotice extends Notification
{
    public function __construct(private int $accessId, private bool $answer = false) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['type' => 'accounting', 'title' => $this->answer ? 'Réponse de l’entreprise' : 'Question du comptable',
            'message' => 'Une pièce nécessite votre attention dans l’espace comptable.',
            'icon' => 'fas fa-file-invoice', 'color' => '#4f46e5', 'action_url' => route('pro.accounts.show', $this->accessId).'#questions'];
    }
}
