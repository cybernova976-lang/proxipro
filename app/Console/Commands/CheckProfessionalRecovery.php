<?php

namespace App\Console\Commands;

use App\Services\Recovery\PrivateR2;
use App\Services\Recovery\SnapshotCodec;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class CheckProfessionalRecovery extends Command
{
    protected $signature = 'documents:restore-check';

    protected $description = 'Relire la dernière sauvegarde R2 et reconstituer chaque dossier en mémoire, sans écrire de fichiers';

    public function handle(): int
    {
        $target = PrivateR2::target();
        if (! $target || config('document_backup.enabled') !== true) {
            $this->error('Sauvegarde désactivée ou destination invalide.');

            return self::FAILURE;
        }
        $run = DB::table('professional_backup_runs')->where('target', $target)
            ->whereNotNull('inventory')->whereNotNull('finished_at')->latest('id')->first();
        $check = DB::table('professional_recovery_checks')->insertGetId([
            'target' => $target, 'run_id' => $run?->id, 'started_at' => now('UTC'),
        ]);
        try {
            if (! $run || $run->documents < 1) {
                throw new \RuntimeException('Aucune copie exploitable.');
            }
            $codec = new SnapshotCodec(config('document_backup.key'));
            $store = app(PrivateR2::class);
            $count = $codec->verify($run->inventory, fn ($path) => $store->read($path));
            if ($count !== (int) $run->documents) {
                throw new \RuntimeException('Nombre de dossiers différent.');
            }
            DB::table('professional_recovery_checks')->where('id', $check)->update([
                'finished_at' => now('UTC'), 'passed' => true, 'documents' => $count,
            ]);
            $this->info("$count dossiers reconstitués et vérifiés en mémoire. Aucun original modifié.");

            return self::SUCCESS;
        } catch (Throwable $e) {
            DB::table('professional_recovery_checks')->where('id', $check)->update(['finished_at' => now('UTC')]);
            Log::error('Échec du contrôle de récupération', ['check' => $check, 'error_type' => $e::class]);
            $this->error('Récupération non confirmée. Conservez les copies précédentes et contrôlez le stockage.');

            return self::FAILURE;
        }
    }
}
