<?php

use App\Services\Recovery\SnapshotCodec;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__.'/../vendor/autoload.php';

if (! in_array($argc, [2, 3], true)) {
    fwrite(STDERR, "Usage : php scripts/recover-professional-documents.php INVENTAIRE.pkj [DOSSIER_NEUF]\nClé de secours en entrée standard uniquement.\n");
    exit(2);
}

umask(0077);
try {
    $codec = new SnapshotCodec(trim((string) fgets(STDIN)));
    $count = $codec->restore($argv[1]);
    if (isset($argv[2])) {
        $codec->restore($argv[1], $argv[2]);
    }
    echo $count.(isset($argv[2]) ? " dossiers récupérés.\n" : " dossiers vérifiés en mémoire.\n");
} catch (Throwable) {
    fwrite(STDERR, "Récupération interrompue. Vérifiez la clé, les copies et le dossier de sortie. Ne réutilisez aucune extraction partielle.\n");
    exit(1);
}
