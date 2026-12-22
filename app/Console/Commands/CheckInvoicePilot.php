<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\EInvoicing\Example;
use App\Services\EInvoicing\FacturX;
use App\Services\EInvoicing\PilotEvidence;
use App\Services\EInvoicing\SandboxPair;
use App\Services\EInvoicing\SuperPdp;
use Illuminate\Console\Command;
use Throwable;

final class CheckInvoicePilot extends Command
{
    protected $signature = 'einvoices:check-pilot {--sandbox : Contrôler aussi un Factur-X fictif sans dépôt}';

    protected $description = 'Vérifier les retours du pilote de facturation sans émettre de facture';

    public function handle(SuperPdp $api, FacturX $generator): int
    {
        foreach (PilotEvidence::counts() as $label => $count) {
            $this->line("$label · $count");
        }
        if (! $this->option('sandbox')) {
            return self::SUCCESS;
        }
        if ($evidence = PilotEvidence::sandbox()) {
            $this->line('Bac à sable · justificatifs du journal de test');
            foreach ($evidence['sale'] + $evidence['purchases'] as $name => $ok) {
                $this->line($name.' · '.($ok ? 'Confirmé' : 'À vérifier'));
            }
            if ($evidence['review']) {
                $this->warn('Vente fictive à vérifier avant toute autre action.');
            }
        }
        $step = 'connexion de test';
        try {
            $api->connect(User::findOrFail(config('einvoicing.sandbox.user_id')));
            $step = 'annuaire de test';
            $address = $api->directory((string) config('einvoicing.sandbox.buyer'))[0] ?? throw new \DomainException;
            $step = 'contrôle Factur-X';
            $files = $generator->generate(Example::invoice('sale', true), 'france', $address, SandboxPair::configured());
            $api->validateFile($files['pdf']);
            $this->info('Bac à sable · annuaire et Factur-X fictif validés sans dépôt.');
            foreach (['out' => 'Ventes', 'in' => 'Achats'] as $direction => $name) {
                $step = 'lecture de test · '.$name;
                $rows = $api->invoices($direction, 0);
                foreach ($rows as $item) {
                    if (! $api->owns($item, $direction)) {
                        throw new \DomainException;
                    }
                }
                $this->line($name.' de test · '.count($rows).' sur la première page');
            }

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Contrôle interrompu à l’étape « '.$step.' ». Aucun envoi de facture.');

            return self::FAILURE;
        }
    }
}
