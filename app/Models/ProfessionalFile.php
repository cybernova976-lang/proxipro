<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

final class ProfessionalFile extends Model
{
    protected $fillable = ['user_id', 'kind', 'source_key', 'origin', 'digest', 'content'];

    protected $hidden = ['content', 'digest'];

    public static function keyFor(int $userId, string $kind, string $key): array
    {
        return ['user_id' => $userId, 'kind' => $kind, 'source_key' => $key];
    }

    /** Bind the encrypted bytes to their owner and source. Never replace a first copy. */
    public static function preserve(array $key, string $origin, string $bytes): self
    {
        return self::firstOrCreate($key, fn () => [
            'origin' => $origin, 'digest' => hash('sha256', $bytes),
            'content' => Crypt::encryptString(implode('/', $key)."\n".$bytes),
        ]);
    }

    public function bytes(): string
    {
        $prefix = implode('/', self::keyFor($this->user_id, $this->kind, $this->source_key))."\n";
        $plain = Crypt::decryptString($this->content);
        $bytes = substr($plain, strlen($prefix));
        if (! str_starts_with($plain, $prefix) || ! hash_equals($this->digest, hash('sha256', $bytes))) {
            throw new DomainException('Intégrité de la copie non confirmée. Téléchargement interrompu.');
        }

        return $bytes;
    }
}
