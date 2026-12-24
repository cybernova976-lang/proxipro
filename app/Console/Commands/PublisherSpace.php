<?php

namespace App\Console\Commands;

use App\Services\EInvoicing\PublisherOnboarding;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;

final class PublisherSpace extends Command
{
    protected $signature = 'einvoices:publisher {--invite= : Adresse privée du représentant} {--resend : Renouveler le code à la même adresse}';

    protected $description = 'Réserver exclusivement le siège de l’éditeur, sans modifier un membre existant';

    public function handle(PublisherOnboarding $onboarding): int
    {
        try {
            $space = $onboarding->reserve();
            $this->info('Espace privé n° '.$space->id.' · '.$space->company_name.' · '.($space->activated_at
                ? 'activé' : ($space->invited_email ? 'activation en attente' : 'réservé')));
            if ($this->option('invite') !== null) {
                $onboarding->invite($space, $this->option('invite'), $this->option('resend'));
                $this->info('Invitation confiée au serveur de messagerie. Code valable 24 heures.');
            }

            return self::SUCCESS;
        } catch (DomainException $e) {
            $this->error($e->getMessage());
        } catch (UniqueConstraintViolationException) {
            $this->error('Réservation simultanée. Relisez le statut avant de poursuivre.');
        }

        return self::FAILURE;
    }
}
