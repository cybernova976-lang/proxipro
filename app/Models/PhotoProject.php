<?php

namespace App\Models;

use App\Services\PhotoProjectFiles;
use Illuminate\Database\Eloquent\Model;

class PhotoProject extends Model
{
    protected $hidden = ['thumbnail', 'directory', 'manifest', 'publications'];

    protected $casts = [
        'manifest' => 'array',
        'publications' => 'array',
        'revision' => 'integer',
    ];

    protected static function booted(): void
    {
        static::deleted(function (PhotoProject $project) {
            $directory = $project->directory;
            $project->getConnection()->afterCommit(fn () => app(PhotoProjectFiles::class)->discard($directory));
        });
    }

    public static function owned(User $user, int $id, bool $lock = false): self
    {
        return self::where('user_id', $user->id)->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
    }

    public function checkRevision(int $revision): void
    {
        abort_if($revision !== $this->revision, 409, 'Cette création a changé ailleurs. Rouvrez la dernière version ou enregistrez une copie.');
    }
}
