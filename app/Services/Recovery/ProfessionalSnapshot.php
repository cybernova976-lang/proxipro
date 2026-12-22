<?php

namespace App\Services\Recovery;

use App\Models\ElectronicDocument;
use App\Models\ProfessionalFile;
use App\Models\User;
use App\Services\ProfessionalArchive;
use RuntimeException;

final class ProfessionalSnapshot
{
    public function __construct(private SnapshotCodec $codec, private BackupStore $store) {}

    /** Only an inventory published last, after reading back every object, marks a usable set. */
    public function publish(): array
    {
        $start = now('UTC');
        $month = $start->format('Y-m');
        $objects = [];
        $added = 0;
        $bytes = 0;

        if (ProfessionalArchive::missingPdfs() > 0) {
            throw new RuntimeException('Des PDF ne sont pas encore conservés.');
        }
        $copies = ProfessionalFile::whereIn('kind', array_keys(ProfessionalArchive::CATEGORIES))
            ->whereIn('user_id', User::select('id'));
        $originals = ElectronicDocument::where('scope', 'member')->whereIn('user_id', User::select('id'));
        $expected = $copies->count() + $originals->count();
        foreach ([$copies, $originals] as $query) {
            foreach ($query->lazyById(1) as $source) {
                $json = self::record($source);
                $name = $this->codec->name($month, $json);
                [$digest, $size, $created] = $this->verified($name, $json);
                $objects[basename($name)] = $digest;
                $added += (int) $created;
                $bytes += $size;
                unset($json);
            }
        }

        $count = count($objects);
        if (! $count || $count !== $expected) {
            throw new RuntimeException('Source vide ou modifiée pendant la copie.');
        }
        $index = 'v1/inventaires/'.$start->format('Ymd\THis').'-'.bin2hex(random_bytes(8)).'.pkj';
        $this->verified($index, json_encode([
            'version' => 1, 'created_at' => $start->toIso8601String(), 'count' => $count, 'objects' => $objects,
        ], JSON_THROW_ON_ERROR));

        return compact('index', 'count', 'added', 'bytes');
    }

    /** Exercise the destination without reading a single customer's record. */
    public function probe(): void
    {
        $this->verified('v1/sondes/'.bin2hex(random_bytes(16)).'.pkj', bin2hex(random_bytes(64)));
    }

    private function verified(string $path, string $json): array
    {
        $object = $this->store->read($path);
        $created = $object === null;
        if ($created) {
            $this->store->create($path, $this->codec->seal($path, $json));
            $object = $this->store->read($path);
        }
        if (! $object || ! hash_equals($json, $this->codec->open($path, $object))) {
            throw new RuntimeException('Échec de relecture de la copie indépendante.');
        }

        return [hash('sha256', $object), strlen($object), $created];
    }

    private static function record(ProfessionalFile|ElectronicDocument $source): string
    {
        $record = [
            'id' => (int) $source->id, 'owner' => (int) $source->user_id,
            'created_at' => $source->created_at?->toIso8601String(),
        ];
        if ($source instanceof ProfessionalFile) {
            $record += ['kind' => $source->kind, 'source_key' => $source->source_key, 'origin' => $source->origin];
            $record['files']['copie.pdf'] = base64_encode($source->bytes());
            $record['sha256']['copie.pdf'] = $source->digest;
        } else {
            $source->verifyOriginalEvent();
            $record += [
                'kind' => 'electronic', 'reference' => $source->reference, 'direction' => $source->direction,
                'state' => $source->state, 'source' => $source->source(), 'metadata' => $source->metadata,
                'events' => $source->events()->orderBy('id')->get()->map(fn ($event) => [
                    'date' => $event->created_at, 'code' => $event->code, 'proof' => $event->proof,
                ]),
            ];
            $extension = in_array($source->format, ['pdf', 'xml'], true) ? $source->format : 'bin';
            $record['files']['original.'.$extension] = base64_encode($source->bytes());
            $record['sha256']['original.'.$extension] = $source->digest;
            if (($xml = $source->verifiedXml()) !== null) {
                $record['files']['factur-x.xml'] = base64_encode($xml);
                $record['sha256']['factur-x.xml'] = $source->metadata['xml_digest'];
            }
        }

        return json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
