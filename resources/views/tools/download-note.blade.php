@if($downloadGate ?? false)
    <details class="ta-note">
        @if($toolPremium ?? false)
            <summary>Premium actif · Téléchargements inclus</summary>
            <p>Les limites de taille des fichiers et de pages restent applicables à votre appareil.</p>
        @elseif(in_array($tool, \App\Services\ToolDownloadAccess::PDF_TOOLS, true))
            <summary>Premier PDF offert · Conditions de téléchargement</summary>
            <p>Remplissage et modification partagent deux téléchargements gratuits. Le premier est accessible sans compte, le deuxième avec un compte. À partir du troisième document, choisissez Premium. Corriger et télécharger à nouveau le même fichier source reste possible.</p>
        @else
            <summary>Conversions courantes gratuites · Voir les limites</summary>
            <p>Jusqu’à {{ \App\Services\ToolDownloadAccess::DAILY_FILES }} fichiers par jour, tous convertisseurs confondus. Au-delà ou pour plus de {{ \App\Services\ToolDownloadAccess::LARGE_PAGES }} pages, la première conversion supplémentaire est offerte, la deuxième nécessite un compte, puis Premium est requis. Le quota courant se renouvelle à minuit, heure de Paris.</p>
        @endif
        @if(in_array($tool, ['pdf-editor', 'pdf-form', 'pdf-converter'], true))
            <p>Utiliser l’exemple proposé ici ne consomme aucun téléchargement offert.</p>
        @endif
        <p>Pour compter les fichiers, Prokejem reçoit une empreinte technique, le nom de l’outil et le nombre de pages ou d’images. Le contrôle ne transmet ni le fichier ni son nom.</p>
    </details>
@endif
