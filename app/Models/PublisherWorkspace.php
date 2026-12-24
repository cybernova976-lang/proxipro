<?php

namespace App\Models;

use App\Support\FrenchRegistration;
use DomainException;
use Illuminate\Database\Eloquent\Model;

/** Separate from every member account, including the administrator and the sandbox. */
final class PublisherWorkspace extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['invited_email', 'code_hash'];

    protected $casts = [
        'invited_email' => 'encrypted', 'expires_at' => 'immutable_datetime',
        'activated_at' => 'immutable_datetime', 'user_id' => 'integer',
    ];

    public static function registeredSiret(): ?string
    {
        $id = preg_replace('/\s+/', '', (string) config('legal.siret'));
        $siren = preg_replace('/\s+/', '', (string) config('legal.registration_number'));

        return strlen($id) === 14 && FrenchRegistration::valid($id) && substr($id, 0, 9) === $siren ? $id : null;
    }

    public static function identity(): array
    {
        $address = (string) config('legal.address');
        if (! ($siret = self::registeredSiret()) || blank(config('legal.entity_name'))
            || ! preg_match('/^(.+),\s*(\d{5})\s+([^,]+)(?:,\s*([^,]+))?,\s*France$/uD', $address, $parts)) {
            throw new DomainException('Vérifiez la dénomination, le SIRET et l’adresse du siège dans les mentions légales.');
        }

        return ['siret' => $siret, 'company_name' => config('legal.entity_name'), 'address' => trim($parts[1]),
            'postal_code' => $parts[2], 'city' => trim($parts[3]), 'country' => trim($parts[4] ?? 'France')];
    }

    public function matches(User $user): bool
    {
        return $this->activated_at && $this->user_id === $user->id && $user->is_active && $user->email_verified_at
            && ! $user->trashed() && ! $user->isAdmin() && $user->isProfessionnel()
            && $this->siret === self::registeredSiret() && $this->siret === preg_replace('/\s+/', '', (string) $user->siret)
            && $this->invited_email === BlockedEmail::normalize($user->email);
    }
}
