<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class RegulatorySource extends Model
{
    public $timestamps = false;

    protected $primaryKey = 'topic';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['snapshot' => 'array', 'checked_at' => 'datetime', 'succeeded_at' => 'datetime'];

    public function isLate(): bool
    {
        return ! $this->succeeded_at || $this->succeeded_at->lt(now()->subHours(36));
    }
}
