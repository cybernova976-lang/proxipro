<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class PdfFormDraft extends Model
{
    use HasUuids;

    public const DAYS = 7;

    protected $hidden = ['answers', 'name', 'user_id'];

    protected $casts = [
        'name' => 'encrypted',
        'answers' => 'encrypted:array',
        'revision' => 'integer',
        'page' => 'integer',
        'pages' => 'integer',
    ];

    public static function pruneExpired(): void
    {
        self::where('updated_at', '<=', now()->subDays(self::DAYS))->delete();
        self::where('revision', 0)->where('created_at', '<=', now()->subHour())->delete();
    }
}
