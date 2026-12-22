<?php

namespace App\Console\Commands;

use App\Services\Recovery\PrivateR2;
use App\Services\Recovery\ProfessionalSnapshot;
use App\Services\Recovery\SnapshotCodec;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class BackupProfessionalDocuments extends Command
{
    protected $signature = 'documents:backup {--probe : Écrire et relire uniquement des données fictives}';

    protected $description = 'Copier les documents professionnels dans le stockage de secours privé';

    public function handle(): int
    {
        $probe = $this->option('probe');
        $target = PrivateR2::target();
        if (! $target || (! $probe && config('document_backup.enabled') !== true)) {
            $this->error('Sauvegarde indépendante désactivée ou configuration invalide. Aucun transfert.');

            return self::FAILURE;
        }
        $run = null;
        try {
            if (! $probe) {
                $run = DB::table('professional_backup_runs')->insertGetId([
                    'target' => $target, 'started_at' => now('UTC'),
                ]);
            }
            $snapshot = new ProfessionalSnapshot(new SnapshotCodec(config('document_backup.key')), app(PrivateR2::class));
            if ($probe) {
                $snapshot->probe();
                $this->info('Sonde chiffrée relue. Aucun document client transféré.');

                return self::SUCCESS;
            }

            $result = $snapshot->publish();
            DB::table('professional_backup_runs')->where('id', $run)->update([
                'finished_at' => now('UTC'), 'inventory' => $result['index'],
                'documents' => $result['count'], 'added' => $result['added'], 'bytes' => $result['bytes'],
            ]);
            $this->line(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        } catch (Throwable $error) {
            if ($run !== null) {
                DB::table('professional_backup_runs')->where('id', $run)->update(['finished_at' => now('UTC')]);
            }
            // Provider exceptions may include signed requests. Never log the exception or its message.
            Log::error('Échec de sauvegarde indépendante', ['run' => $run, 'error_type' => $error::class]);
            $this->error('Sauvegarde non confirmée. Vérifiez la destination et la conservation des originaux.');

            return self::FAILURE;
        }
    }
}
