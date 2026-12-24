<?php

namespace App\Console\Commands;

use App\Services\EInvoicing\ProductionCheck;
use DomainException;
use Illuminate\Console\Command;
use Throwable;

final class CheckProductionInvoices extends Command
{
    protected $signature = 'einvoices:check-production';

    protected $description = 'Vérifier l’application SUPER PDP de l’éditeur sans consulter ni envoyer de facture';

    public function handle(ProductionCheck $check): int
    {
        try {
            $check->run();
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (Throwable) {
            $this->error('Contrôle indisponible. Vérifiez la configuration et le cache partagé.');

            return self::FAILURE;
        }

        $this->info('SUPER PDP en production · authentification et SIREN de l’éditeur vérifiés.');
        $this->line('Aucune facture consultée ou envoyée. Aucun accès client accordé.');

        return self::SUCCESS;
    }
}
