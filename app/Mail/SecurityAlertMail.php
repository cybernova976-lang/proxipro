<?php

namespace App\Mail;

use App\Support\SecurityAlerts;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;

final class SecurityAlertMail extends Mailable
{
    public function __construct(public array $kinds, public string $occurredAt) {}

    public function build(): self
    {
        $signals = array_intersect_key(SecurityAlerts::LIMITS, array_flip($this->kinds));
        $time = Carbon::parse($this->occurredAt, 'UTC')->timezone('Indian/Mayotte')->format('d/m/Y à H:i');

        return $this->subject($signals ? 'Prokejem · Alerte de sécurité' : 'Prokejem · Test des alertes de sécurité')
            ->text('emails.security-alert', compact('signals', 'time'));
    }
}
