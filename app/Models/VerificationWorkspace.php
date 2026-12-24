<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** An invitation for an independent account. Never a delegation from the existing admin. */
final class VerificationWorkspace extends Model
{
    use HasUuids;

    protected $guarded = ['*'];

    protected $hidden = ['identity', 'invited_email', 'code_hash'];

    protected $casts = [
        'identity' => 'encrypted:array', 'invited_email' => 'encrypted',
        'expires_at' => 'immutable_datetime', 'activated_at' => 'immutable_datetime', 'user_id' => 'integer',
    ];

    public function selection(): string
    {
        return 'verify-space:'.$this->id;
    }

    public function matches(User $user): bool
    {
        return $this->activated_at && $this->user_id === $user->id && $user->is_active && $user->email_verified_at
            && ! $user->trashed() && $user->role === 'user' && $user->isProfessionnel()
            && ($user->isIndividualBusiness() || $user->isAutoEntrepreneur())
            && $this->siren === substr($this->siret, 0, 9)
            && $this->siren !== substr((string) PublisherWorkspace::registeredSiret(), 0, 9)
            && $this->siret === preg_replace('/\s+/', '', (string) $user->siret)
            && $this->invited_email === BlockedEmail::normalize($user->email);
    }
}
