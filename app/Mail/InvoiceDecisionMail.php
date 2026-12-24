<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

final class InvoiceDecisionMail extends Mailable
{
    public function __construct(public array $signal, public array $details = []) {}

    public function build(): self
    {
        return $this->subject($this->signal['title'].' — Prokejem')
            ->text('emails.invoice-alert-text');
    }
}
