<?php

namespace App\Services\EInvoicing;

use App\Models\ElectronicDocument as Document;
use App\Models\User;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Collection;
use Throwable;
use ZipArchive;

/** Small, stable lots prevent a single request from loading the whole account. */
final class InvoiceBundle
{
    private const SIZE = 5;

    private static function owned(User $user)
    {
        return Document::where('user_id', $user->id)->where('scope', 'member')->orderBy('id');
    }

    public static function batches(User $user): Collection
    {
        return self::owned($user)->get(['id', 'created_at', 'direction'])
            ->chunk(self::SIZE)->reverse();
    }

    public static function create(User $user, int $firstId): string
    {
        $ids = self::owned($user)->where('id', '>=', $firstId)->limit(self::SIZE)->pluck('id');
        abort_unless((int) $ids->first() === $firstId && $firstId > 0, 404);

        return self::pack(static function (callable $write) use ($ids, $user) {
            foreach ($ids as $id) {
                $doc = self::owned($user)->findOrFail($id);
                $doc->verifyOriginalEvent();
                $dir = ($doc->direction === 'in' ? 'achats/' : 'ventes/').$doc->id.'/';
                $extension = in_array($doc->format, ['pdf', 'xml'], true) ? $doc->format : 'bin';
                $write($dir.'original.'.$extension, $doc->bytes());
                $meta = $doc->metadata;
                if (($xml = $doc->verifiedXml()) !== null) {
                    $write($dir.'factur-x.xml', $xml);
                }
                $journal = [
                    'reference' => $doc->reference, 'source' => $doc->source(), 'etat' => $doc->state,
                    'document' => $meta, 'evenements' => $doc->events()->orderBy('id')->get()->map(fn ($event) => [
                        'date' => $event->created_at, 'code' => $event->code, 'preuve' => $event->proof,
                    ]),
                ];
                $write($dir.'journal.json', json_encode($journal, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
                unset($doc, $journal);
            }
        });
    }

    public static function pack(callable $populate): string
    {
        if (! class_exists(ZipArchive::class) || ! ($path = tempnam(sys_get_temp_dir(), 'pk-'))) {
            throw new DomainException('Export indisponible. Téléchargez les originaux depuis les dossiers.');
        }
        $opened = false;
        try {
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new DomainException('Impossible de préparer le fichier ZIP.');
            }
            $opened = true;
            $manifest = [];
            $write = static function (string $name, string $bytes) use ($zip, &$manifest) {
                if (! $zip->addFromString($name, $bytes)) {
                    throw new DomainException('Export incomplet. Aucun ZIP transmis.');
                }
                $manifest[$name] = hash('sha256', $bytes);
            };

            $populate($write);
            $index = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if (! $zip->addFromString('SHA256.json', $index) || ! $zip->close()) {
                throw new DomainException('Export incomplet. Aucun ZIP transmis.');
            }
            $opened = false;
            self::verify($path, $manifest);

            return $path;
        } catch (Throwable $e) {
            // The exception trace may still hold the writer closure and its file handle on Windows.
            if ($opened) {
                $zip->unchangeAll();
                $zip->close();
            }
            unset($write, $zip);
            if (is_file($path)) {
                unlink($path);
            }
            if ($e instanceof DecryptException) {
                throw new DomainException('Lecture de l’original ou de son journal impossible. Export interrompu.');
            }
            throw $e;
        }
    }

    /** Reopen the finished ZIP and compare against the original inventory, never against its own claims. */
    public static function verify(string $path, array $manifest): void
    {
        $check = new ZipArchive;
        if ($check->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw new DomainException('Impossible de relire le lot. Aucun ZIP transmis.');
        }
        try {
            $index = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if (! $manifest || $check->numFiles !== count($manifest) + 1 || $check->getFromName('SHA256.json') !== $index) {
                throw new DomainException('Inventaire du lot incomplet. Aucun ZIP transmis.');
            }
            foreach ($manifest as $name => $digest) {
                $stream = $check->getStream($name);
                if (! $stream) {
                    throw new DomainException('Une pièce du lot manque. Aucun ZIP transmis.');
                }
                try {
                    $hash = hash_init('sha256');
                    hash_update_stream($hash, $stream);
                    if (! hash_equals($digest, hash_final($hash))) {
                        throw new DomainException('Une pièce du lot est altérée. Aucun ZIP transmis.');
                    }
                } finally {
                    fclose($stream);
                }
            }
        } finally {
            $check->close();
        }
    }
}
