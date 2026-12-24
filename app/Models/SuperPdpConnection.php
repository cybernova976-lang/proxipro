<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

final class SuperPdpConnection extends Model
{
    protected $table = 'super_pdp_connections';

    protected $guarded = ['id'];

    protected $hidden = ['tokens', 'client_id', 'addresses', 'company_name', 'controlled_ref'];

    protected $casts = [
        'tokens' => 'encrypted:array', 'addresses' => 'encrypted:array', 'company_name' => 'encrypted',
        'company_id' => 'integer', 'expires_at' => 'immutable_datetime', 'checked_at' => 'immutable_datetime',
        'disabled_at' => 'immutable_datetime', 'request_reception' => 'boolean',
        'synced_at' => 'immutable_datetime', 'retry_at' => 'immutable_datetime',
        'auto_sync' => 'boolean', 'more' => 'boolean', 'incoming_cursor' => 'integer', 'event_cursor' => 'integer',
    ];

    public const LABELS = [
        'verified' => 'Vérifiée', 'needs_review' => 'En cours d’examen',
        'failed' => 'Refusée', 'not_verified' => 'À vérifier',
    ];

    protected static function booted(): void
    {
        self::saved(function (self $link) {
            if ($link->verified() && ($link->wasRecentlyCreated || $link->wasChanged(['company_id', 'verified_siren']))) {
                // A refresh or a reconnection is not evidence of another charge.
                DB::table('einvoice_first_checks')->insertOrIgnore([
                    'company_id' => $link->company_id, 'siren' => $link->siren,
                    'month' => now('Europe/Paris')->format('Y-m'),
                ]);
            }
        });
    }

    public function verified(): bool
    {
        return ! $this->disabled_at && $this->company_id > 0 && $this->verified_siren === $this->siren
            && $this->company_status === 'verified' && $this->identity_status === 'verified';
    }
}
