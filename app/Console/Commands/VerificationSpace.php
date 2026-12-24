<?php

namespace App\Console\Commands;

use App\Services\EInvoicing\VerificationOnboarding;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;

final class VerificationSpace extends Command
{
    protected $signature = 'einvoices:verification-space {siret : Établissement individuel à vérifier}
        {--invite= : Adresse privée du titulaire} {--resend : Renouveler à la même adresse}';

    protected $description = 'Réserver un espace distinct en vérification seule pour une entreprise déjà représentée par un administrateur';

    public function handle(VerificationOnboarding $onboarding): int
    {
        try {
            $siret = preg_replace('/\s+/', '', $this->argument('siret'));
            $space = $onboarding->reserve($siret);
            $this->info($space->selection().' · '.($space->activated_at ? 'activé' : ($space->invited_email ? 'invité' : 'réservé')));
            if ($this->option('invite') !== null) {
                $onboarding->invite($space, $this->option('invite'), $this->option('resend'));
                $this->info('Invitation confiée au serveur de messagerie. Code valable 24 heures.');
            }

            return self::SUCCESS;
        } catch (DomainException $e) {
            $this->error($e->getMessage());
        } catch (UniqueConstraintViolationException) {
            $this->error('Entreprise déjà réservée. Vérifiez le SIRET et la réservation.');
        }

        return self::FAILURE;
    }
}
