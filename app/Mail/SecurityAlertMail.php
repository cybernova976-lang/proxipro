<?php

namespace App\Mail;

use App\Services\SecurityAlertSimulation;
use App\Support\RobotSurge;
use App\Support\SecurityAlerts;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;

final class SecurityAlertMail extends Mailable
{
    public function __construct(public array $kinds, public string $occurredAt) {}

    public function build(): self
    {
        $signals = array_intersect_key(SecurityAlerts::LIMITS, array_flip($this->kinds));
        $surge = in_array(RobotSurge::KIND, $this->kinds, true);
        $simulation = $this->kinds === [SecurityAlertSimulation::KIND];
        $time = Carbon::parse($this->occurredAt, 'UTC')->timezone('Indian/Mayotte')->format('d/m/Y à H:i');

        $subject = match (true) {
            $simulation => 'Prokejem · Test automatique des alertes de sécurité',
            (bool) $signals => 'Prokejem · Alerte de sécurité',
            $surge => 'Prokejem · '.RobotSurge::TITLE,
            default => 'Prokejem · Test des alertes de sécurité',
        };

        return $this->subject($subject)->text('emails.security-alert', compact('signals', 'time', 'simulation', 'surge'));
    }
}
