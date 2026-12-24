<?php

namespace App\Services\Recovery;

use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Isolated from the application's public disk and its credentials. */
final class PrivateR2 implements BackupStore
{
    private S3Client $client;

    private string $bucket;

    public static function target(): ?string
    {
        $config = config('document_backup');
        $public = config('filesystems.disks.s3');
        foreach (['account', 'bucket', 'access', 'secret', 'key'] as $field) {
            if (! is_string($config[$field]) || trim($config[$field]) === '') {
                return null;
            }
        }
        if (! self::validEndpoint($config)
            || $config['bucket'] === $public['bucket'] || $config['access'] === $public['key']
            || $config['secret'] === $public['secret'] || $config['key'] === $config['secret']) {
            return null;
        }
        $raw = base64_decode($config['key'], true);
        if ($raw === false || strlen($raw) !== 32 || base64_encode($raw) !== $config['key']
            || in_array($raw, app('encrypter')->getAllKeys(), true)) {
            return null;
        }

        return hash('sha256', implode('/', [$config['account'], $config['bucket'], $config['access'], $config['key']]));
    }

    public static function status(): array
    {
        $target = self::target();
        $enabled = config('document_backup.enabled') === true;
        $runs = DB::table('professional_backup_runs')->where('target', $target)->latest('id');
        $latest = $target ? (clone $runs)->first() : null;
        $success = $target ? $runs->whereNotNull('inventory')->first() : null;

        $recovery = $target ? DB::table('professional_recovery_checks')->where('target', $target)->latest('id')->first() : null;

        return compact('enabled', 'latest', 'success', 'recovery') + ['configured' => $target !== null];
    }

    /** Includes abandoned runs, failed reads and gaps in the scheduled recovery exercise. */
    public static function issue(?array $status = null): ?string
    {
        $status ??= self::status();
        if (! $status['enabled']) {
            return null;
        }
        $last = $status['success'];
        $test = $status['recovery'];
        $cutoff = now('UTC')->subHours(36)->toDateTimeString();
        if (! $last || $last->finished_at < $cutoff) {
            return 'Aucune sauvegarde indépendante récente';
        }
        if ($test && ! $test->passed && ($test->finished_at || $test->started_at < now('UTC')->subHours(6)->toDateTimeString())) {
            return 'Restauration à contrôler';
        }
        if (($test && $test->started_at < $cutoff) || (! $test && $last->finished_at < now('UTC')->subHours(6)->toDateTimeString())) {
            return 'Contrôle de restauration en retard';
        }

        return null;
    }

    /** Ne présenter la sauvegarde aux visiteurs que si elle fonctionne effectivement. */
    public static function hasRecentBackup(): bool
    {
        if (config('document_backup.enabled') !== true) {
            return false;
        }

        try {
            $target = self::target();
            if (! $target) {
                return false;
            }
            $run = DB::table('professional_backup_runs')->where('target', $target)
                ->whereNotNull('finished_at')->latest('id')->first(['finished_at', 'inventory', 'documents']);

            return self::issue() === null && $run && $run->inventory && $run->documents > 0
                && $run->finished_at >= now('UTC')->subHours(36)->toDateTimeString();
        } catch (\Throwable) {
            // Le guide et les formulaires restent disponibles si le suivi est indisponible.
            return false;
        }
    }

    public function __construct()
    {
        if (! self::target()) {
            throw new RuntimeException('Destination de secours non configurée.');
        }
        $config = config('document_backup');
        $this->bucket = $config['bucket'];
        $this->client = self::connect($config);
    }

    private static function validEndpoint(array $config): bool
    {
        return preg_match('/^[a-f0-9]{32}$/D', $config['account'] ?? '')
            && preg_match('/^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/D', $config['bucket'] ?? '');
    }

    private static function connect(#[\SensitiveParameter] array $config): S3Client
    {
        return new S3Client([
            'version' => 'latest',
            'region' => 'auto',
            'endpoint' => 'https://'.$config['account'].'.eu.r2.cloudflarestorage.com',
            'use_path_style_endpoint' => true,
            'credentials' => ['key' => $config['access'], 'secret' => $config['secret']],
            'request_checksum_calculation' => 'when_required',
            'http' => ['connect_timeout' => 8, 'timeout' => 60, 'allow_redirects' => false],
            'retries' => 2,
        ]);
    }

    /** Independent recovery station. Credentials come from the operator, never from Laravel. */
    public static function reader(#[\SensitiveParameter] array $config): Closure
    {
        if (! self::validEndpoint($config) || empty($config['access']) || empty($config['secret'])) {
            throw new RuntimeException('Paramètres de lecture incomplets.');
        }
        $client = self::connect($config);
        $bucket = $config['bucket'];

        return static function (string $path) use ($client, $bucket): string {
            $result = $client->getObject([
                'Bucket' => $bucket, 'Key' => $path,
                '@http' => ['sink' => fopen('php://memory', 'w+b')],
            ]);

            return (string) $result['Body'];
        };
    }

    public function read(string $path): ?string
    {
        try {
            return (string) $this->client->getObject(['Bucket' => $this->bucket, 'Key' => $path])['Body'];
        } catch (S3Exception $error) {
            if ($error->getStatusCode() === 404 && $error->getAwsErrorCode() === 'NoSuchKey') {
                return null;
            }
            throw $error;
        }
    }

    public function create(string $path, string $bytes): void
    {
        $this->client->putObject([
            'Bucket' => $this->bucket, 'Key' => $path, 'Body' => $bytes,
            'IfNoneMatch' => '*', 'ContentType' => 'application/octet-stream',
            'CacheControl' => 'private, no-store',
        ]);
    }
}
