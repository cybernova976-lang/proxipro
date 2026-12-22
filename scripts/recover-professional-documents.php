<?php

use App\Services\Recovery\PrivateR2;
use App\Services\Recovery\SnapshotCodec;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__.'/../vendor/autoload.php';

$remote = ($argv[1] ?? '') === '--r2';
if (! in_array($argc, [2, 3], true) || ($remote && $argc !== 3)) {
    fwrite(STDERR, "Usage : php scripts/recover-professional-documents.php INVENTAIRE.pkj [DOSSIER_NEUF]\nVérification R2 : php scripts/recover-professional-documents.php --r2 v1/inventaires/NOM.pkj\nClé et accès R2 éventuel en entrée standard uniquement.\n");
    exit(2);
}

umask(0077);
try {
    $codec = new SnapshotCodec(trim((string) fgets(STDIN)));
    if ($remote) {
        $reader = PrivateR2::reader(json_decode((string) fgets(STDIN), true, flags: JSON_THROW_ON_ERROR));
        $count = $codec->verify($argv[2], $reader);
        echo $count." dossiers R2 vérifiés en mémoire.\n";
        exit(0);
    }
    $count = $codec->restore($argv[1]);
    if (isset($argv[2])) {
        $codec->restore($argv[1], $argv[2]);
    }
    echo $count.(isset($argv[2]) ? " dossiers récupérés.\n" : " dossiers vérifiés en mémoire.\n");
} catch (Throwable) {
    fwrite(STDERR, "Récupération interrompue. Vérifiez la clé, les copies et le dossier de sortie. Ne réutilisez aucune extraction partielle.\n");
    exit(1);
}
