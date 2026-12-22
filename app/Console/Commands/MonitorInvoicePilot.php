<?php

namespace App\Console\Commands;

use App\Services\EInvoicing\PilotHealth;
use Illuminate\Console\Command;

final class MonitorInvoicePilot extends Command
{
    protected $signature = 'einvoices:monitor-pilot';

    protected $description = 'Signaler les incidents du pilote dans la cloche de l’administration sans appeler SUPER PDP';

    public function handle(): int
    {
        PilotHealth::monitor();

        return self::SUCCESS;
    }
}
