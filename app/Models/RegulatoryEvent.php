<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class RegulatoryEvent extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['rate' => 'integer', 'reviewed_at' => 'datetime'];

    public static function effectiveRate(string $period): ?self
    {
        return self::where('topic', 'interest')->where('period', $period)
            ->whereIn('state', ['approved', 'configured'])->latest('id')->first();
    }

    public static function percent(int $points): string
    {
        return number_format($points / 100, 2, ',', ' ').' %';
    }
}
