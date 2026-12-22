<?php

return [
    'enabled' => env('PRO_BACKUP_ENABLED', false),
    'account' => env('PRO_BACKUP_R2_ACCOUNT'),
    'bucket' => env('PRO_BACKUP_R2_BUCKET'),
    'access' => env('PRO_BACKUP_R2_ACCESS'),
    'secret' => env('PRO_BACKUP_R2_SECRET'),
    'key' => env('PRO_BACKUP_KEY'),
];
