<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class AccountantInvitation extends Notification
{
    public function __construct(public string $code) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Votre invitation comptable Prokejem')
            ->greeting('Bonjour,')
            ->line('Une entreprise souhaite vous donner un accès comptable à ses justificatifs. Connectez-vous ou créez votre compte avec cette adresse e-mail.')
            ->line('Copiez ce code à usage unique, valide pendant sept jours.')
            ->line($this->code)
            ->action('Ouvrir mon espace comptable', route('pro.accounts.index'))
            ->line('Ne transmettez pas ce code. Si vous n’attendiez pas cette invitation, ignorez cet e-mail.');
    }
}
