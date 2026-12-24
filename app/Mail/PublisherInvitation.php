<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

final class PublisherInvitation extends Mailable
{
    public function __construct(public string $code, public string $company,
        public ?string $reservation = null, public ?string $siret = null) {}

    public function build(): self
    {
        return $this->subject('Activez votre espace professionnel privé · '.$this->company)
            ->view('emails.publisher-invitation');
    }
}
