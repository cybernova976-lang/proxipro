<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

final class PrincipalNoticeMail extends Mailable
{
    public function __construct(
        public string $headline, public string $time, public array $info, public ?string $reportUrl
    ) {}

    public function build(): self
    {
        return $this->subject('Prokejem · '.$this->headline)->text('emails.principal-notice');
    }
}
