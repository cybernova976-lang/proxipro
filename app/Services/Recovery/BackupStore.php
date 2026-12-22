<?php

namespace App\Services\Recovery;

interface BackupStore
{
    /** Null denotes an absent object. All other errors must stop publication. */
    public function read(string $path): ?string;

    /** Atomic create only. No overwrite or deletion. */
    public function create(string $path, string $bytes): void;
}
