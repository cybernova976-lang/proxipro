<?php

namespace App\Services\Recovery;

use Illuminate\Encryption\Encrypter;
use RuntimeException;

/** Portable format. No application bootstrap, database, APP_KEY or network for recovery. */
final class SnapshotCodec
{
    private Encrypter $cipher;

    private string $nameKey;

    public function __construct(#[\SensitiveParameter] string $key)
    {
        $raw = base64_decode($key, true);
        if ($raw === false || strlen($raw) !== 32 || base64_encode($raw) !== $key) {
            throw new RuntimeException('Clé de secours invalide.');
        }
        $this->cipher = new Encrypter($raw, 'aes-256-gcm');
        $this->nameKey = hash_hkdf('sha256', $raw, 32, 'prokejem-v1-object-name');
    }

    /** Opaque, stable only inside a single monthly generation. */
    public function name(string $month, string $json): string
    {
        return 'v1/documents/'.$month.'/'.hash_hmac('sha256', $month."\n".$json, $this->nameKey).'.pkj';
    }

    public function seal(string $path, string $json): string
    {
        return $this->cipher->encryptString($path."\n".$json);
    }

    public function open(string $path, string $encrypted): string
    {
        $content = $this->cipher->decryptString($encrypted);
        if (! str_starts_with($content, $path."\n")) {
            throw new RuntimeException('La copie ne correspond pas à son emplacement.');
        }

        return substr($content, strlen($path) + 1);
    }

    /** Read a downloaded generation without reconnecting to production. Never overwrite an export. */
    public function restore(string $index, ?string $output = null): int
    {
        $root = dirname($index, 2);
        $path = 'v1/inventaires/'.basename($index);

        return $this->check($path, static fn (string $object) => self::read(
            $object === $path ? $index : $root.'/'.substr($object, 3)
        ), $output);
    }

    /** Read a complete inventory without an extraction directory or a database connection. */
    public function verify(string $path, callable $read): int
    {
        return $this->check($path, $read, null);
    }

    private function check(string $path, callable $read, ?string $output): int
    {
        if (! preg_match('~^v1/inventaires/(\d{4})(\d{2})\d{2}T\d{6}-[a-f0-9]{16}\.pkj$~D', $path, $parts)) {
            throw new RuntimeException('Chemin d’inventaire invalide.');
        }
        $month = $parts[1].'-'.$parts[2];
        $snapshot = json_decode($this->open($path, $read($path)), true, flags: JSON_THROW_ON_ERROR);
        $objects = $snapshot['objects'] ?? [];
        if (($snapshot['version'] ?? null) !== 1 || ! is_array($objects) || ! $objects
            || count($objects) !== ($snapshot['count'] ?? 0)) {
            throw new RuntimeException('Inventaire invalide ou vide.');
        }

        if ($output !== null) {
            self::directory($output);
        }
        $destinations = [];
        foreach ($objects as $name => $digest) {
            if (! preg_match('~^[a-f0-9]{64}\.pkj$~D', $name)) {
                throw new RuntimeException('Nom de copie invalide.');
            }
            $object = 'v1/documents/'.$month.'/'.$name;
            $file = $read($object);
            $json = $this->open($object, $file);
            if (! hash_equals($digest, hash('sha256', $file)) || ! hash_equals($object, $this->name($month, $json))) {
                throw new RuntimeException('Copie incohérente.');
            }
            $destination = self::unpack(json_decode($json, true, flags: JSON_THROW_ON_ERROR), $output);
            if (isset($destinations[$destination])) {
                throw new RuntimeException('Dossier dupliqué dans la sauvegarde.');
            }
            $destinations[$destination] = true;
            unset($file, $json);
        }
        if ($output !== null) {
            self::write($output.'/inventaire.json', json_encode($snapshot, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        }

        return count($objects);
    }

    private static function unpack(array $record, ?string $output): string
    {
        $kind = $record['kind'];
        $id = $record['id'];
        $owner = $record['owner'];
        if (! in_array($kind, ['invoice', 'quote', 'tools', 'electronic'], true)
            || ! is_int($id) || $id < 1 || ! is_int($owner) || $owner < 1 || empty($record['files'])) {
            throw new RuntimeException('Dossier invalide.');
        }

        $names = array_keys($record['files']);
        $originals = array_intersect($names, ['original.pdf', 'original.xml', 'original.bin']);
        if (array_keys($record['sha256'] ?? []) !== $names
            || ($kind === 'electronic' ? count($originals) !== 1 || in_array('copie.pdf', $names, true) : $names !== ['copie.pdf'])) {
            throw new RuntimeException('Pièces du dossier incomplètes.');
        }
        $dir = "$output/$owner-$kind-$id";
        if ($output !== null) {
            self::directory($dir);
        }
        foreach ($record['files'] as $name => $encoded) {
            $bytes = base64_decode($encoded, true);
            if (! in_array($name, ['original.pdf', 'original.xml', 'original.bin', 'factur-x.xml', 'copie.pdf'], true)
                || $bytes === false || ! hash_equals($record['sha256'][$name], hash('sha256', $bytes))) {
                throw new RuntimeException('Fichier invalide.');
            }
            if ($output !== null) {
                self::write($dir.'/'.$name, $bytes);
            }
        }
        if ($output !== null) {
            unset($record['files']);
            self::write($dir.'/dossier.json', json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        }

        return $dir;
    }

    private static function directory(string $path): void
    {
        if (! @mkdir($path, 0700)) {
            throw new RuntimeException('Utilisez un dossier de sortie neuf.');
        }
    }

    private static function read(string $path): string
    {
        $content = @file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException('Fichier absent ou illisible.');
        }

        return $content;
    }

    private static function write(string $path, string $bytes): void
    {
        if (@file_put_contents($path, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('Écriture incomplète.');
        }
    }
}
