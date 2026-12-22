<?php

namespace App\Console\Commands;

use App\Models\ElectronicDocument;
use App\Models\User;
use App\Services\DocumentAccess;
use App\Services\EInvoicing\Archive;
use App\Services\EInvoicing\Exchange;
use App\Services\EInvoicing\SuperPdp;
use Illuminate\Console\Command;

final class SyncSandboxInvoices extends Command
{
    protected $signature = 'einvoices:sync-sandbox';

    protected $description = 'Relever les factures et rapprocher les événements du seul compte de test SUPER PDP';

    public function handle(Exchange $exchange): int
    {
        $user = User::find(config('einvoicing.sandbox.user_id'));
        if (! $user || ! SuperPdp::enabled($user) || DocumentAccess::for($user)['readonly']) {
            $this->info('Synchronisation désactivée pour ce compte.');

            return self::SUCCESS;
        }
        try {
            $received = $exchange->receive($user);
            $documents = ElectronicDocument::where('user_id', $user->id)->where('scope', Archive::sandboxScope())
                ->where('circuit', '!=', 'consumer')
                ->where(fn ($query) => $query->whereNotNull('remote_id')->orWhereIn('state', ['uncertain', 'pending']))
                ->oldest('updated_at')->limit(20)->get(['id', 'user_id', 'scope', 'direction', 'circuit', 'metadata',
                    'slot', 'remote_id', 'reference', 'state', 'digest']);
            $errors = 0;
            foreach ($documents as $document) {
                try {
                    $exchange->refresh($user, $document);
                    $document->touch();
                } catch (\Throwable) {
                    $errors++;
                    $this->warn('Rapprochement à vérifier pour le dossier '.$document->id);
                }
            }
            $this->info($received.' réception(s), '.$documents->count().' dossier(s) examinés, '.$errors.' erreur(s).');

            return $errors ? self::FAILURE : self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Relevé de test interrompu. Consultez le compte de test.');

            return self::FAILURE;
        }
    }
}
