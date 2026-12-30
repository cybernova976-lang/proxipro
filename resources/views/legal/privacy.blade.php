@extends('layouts.app')

@section('title', 'Politique de confidentialité - ' . config('app.name', 'Prokejem'))
@section('meta_description', 'Comment ' . config('app.name', 'Prokejem') . ' collecte, utilise et protège vos données personnelles.')

@section('content')
<div class="container py-5"><div class="row justify-content-center"><div class="col-lg-8">
    <nav aria-label="breadcrumb" class="mb-3"><ol class="breadcrumb small"><li class="breadcrumb-item"><a href="{{ url('/') }}">Accueil</a></li><li class="breadcrumb-item active">Confidentialité</li></ol></nav>
    <div class="card border-0 shadow-sm"><div class="card-body p-4 p-md-5">
        <h1 class="mb-4">Politique de confidentialité</h1>

        <h4 class="mt-4">1. Responsable et contact</h4>
        @include('legal.partials.operator')
        <p>Le responsable du traitement est {{ \App\Support\PlatformFeatures::legalValue('legal_entity_name', 'entity_name') ?: 'l’entité éditrice indiquée dans les mentions légales' }}. Pour exercer vos droits, utilisez le <a href="{{ route('contact.index') }}">formulaire de contact</a>@if(config('legal.privacy_contact')) ou écrivez à <a href="mailto:{{ config('legal.privacy_contact') }}">{{ config('legal.privacy_contact') }}</a>@endif.</p>

        <h4 class="mt-4">2. Données traitées</h4>
        <ul>
            <li>compte et profil : identité, coordonnées, photo, profession, zone d’activité et préférences ;</li>
            <li>contenus et échanges : annonces, propositions, messages, commentaires, avis, signalements et pièces jointes ;</li>
            <li>vérification : documents d’identité ou professionnels transmis et état de leur contrôle ;</li>
            <li>transactions : références de commande, montants, statut du paiement et identifiants fournis par Stripe — la plateforme ne conserve pas les numéros complets de carte ;</li>
            <li>données techniques et de sécurité : adresse IP, journaux, appareil, session et cookies strictement nécessaires ;</li>
            <li>Pour vérifier l’accès aux téléchargements de PDF et aux conversions, le navigateur communique l’outil, le nombre de pages ou d’images et une empreinte calculée sur le fichier source. Ce contrôle ne transmet ni le document, ni son nom, ni les réponses. Le serveur conserve des identifiants transformés afin de reconnaître un nouveau téléchargement du même fichier. Ils sont associés au navigateur pendant un an et au compte après connexion.</li>
            <li>essai des devis et factures : date d’activation rattachée au compte pour limiter l’essai à sept jours. Si la mesure est autorisée, le nom de l’outil d’origine permet de compter les essais et les premiers abonnements associés. La désactivation de la mesure dans les réglages des cookies du compte efface cette origine.</li>
            <li>suivi de la présence en direct pour l’assistance et la supervision du site. Les administrateurs habilités voient le nom, l’adresse e-mail, la durée de présence et la rubrique actuellement consultée par les membres connectés. Seul un libellé générique est indiqué, sans recherche, nom de fichier ou contenu de message. Vous pouvez masquer la rubrique dans les <a href="{{ route('legal.cookies') }}#audienceMeasurementChoice">réglages de mesure d’audience</a> de cet appareil.</li>
            <li>assistance à votre demande. Vous pouvez partager le nom de la rubrique de votre onglet avec les administrateurs habilités pendant dix minutes, même si votre navigateur exclut la mesure d’audience. Le bouton « Arrêter » interrompt le partage volontaire. Ce choix ne réactive pas les statistiques.</li>
            <li>mesure d’audience par compteurs agrégés de pages vues, sessions quotidiennes, étapes d’utilisation de Prokejem Outils (création, inscription, connexion, accès au paiement et téléchargement), type d’appareil et utilisation de l’application installée. Les outils mesurent aussi la provenance de la session (canal du lien ou catégorie du site d’origine) et le pays ou territoire estimé localement à partir de l’IP. Ces statistiques ne conservent aucune adresse IP, URL complète, donnée de formulaire ou identité de compte.</li>
            <li>localisation saisie ou, avec votre autorisation, position utilisée pour une recherche de proximité.</li>
        </ul>

        <h4 class="mt-4">3. Finalités et bases juridiques</h4>
        <ul>
            <li><strong>Exécution du service :</strong> compte, profil, annonces, recherche, messagerie, commandes, devis, factures et support ;</li>
            <li><strong>Obligations légales :</strong> comptabilité, réponse aux autorités, lutte contre certaines fraudes et gestion des droits ;</li>
            <li><strong>Intérêt légitime :</strong> sécurité, prévention des abus, preuve, modération et amélioration non intrusive du service, après mise en balance des intérêts ;</li>
            <li><strong>Consentement :</strong> localisation précise, communications facultatives et cookies non nécessaires lorsqu’ils sont activés.</li>
        </ul>

        <h4 class="mt-4">4. Destinataires</h4>
        <p>Les données utiles au profil ou à une annonce sont visibles selon vos paramètres de confidentialité. Elles peuvent aussi être transmises aux prestataires indispensables au service, notamment l’hébergeur, le service d’envoi d’e-mails, Stripe pour les paiements et les autorités légalement habilitées. Elles ne sont pas vendues.</p>

        <h4 class="mt-4" id="conservation">5. Durées de conservation</h4>
        <div class="table-responsive"><table class="table table-sm align-middle">
            <thead><tr><th>Données</th><th>Durée de référence</th></tr></thead>
            <tbody>
                <tr><td>Compte et profil</td><td>Pendant la relation, puis jusqu’à 3 ans après la dernière activité ou la fermeture, sauf preuve ou obligation plus longue.</td></tr>
                <tr><td>Annonces, messages et support</td><td>Pendant l’utilisation puis jusqu’à 3 ans pour la sécurité, la preuve et les litiges.</td></tr>
                <tr><td>Commandes, paiements et pièces comptables</td><td>Durée légale comptable ou fiscale applicable, pouvant atteindre 10 ans.</td></tr>
                <tr><td>Copies PDF de votre activité professionnelle</td><td>Les copies privées des devis, factures et avoirs émis restent accessibles tant que le compte reste ouvert, y compris après résiliation. La fermeture volontaire du compte supprime ces copies et retire l’accès aux dossiers électroniques. Exportez vos pièces au préalable et assurez leur conservation indépendante.</td></tr>
                <tr><td>Sauvegardes de secours</td><td>Après la fermeture du compte, des copies techniques peuvent subsister jusqu’à leur renouvellement. Les sauvegardes de la base sont programmées pour une durée maximale de 89 jours. Lorsqu’elle est activée, la sauvegarde séparée des documents professionnels est chiffrée et confiée à Cloudflare R2 dans l’Union européenne. L’expiration des fichiers est prévue après 62 jours. Ces copies servent uniquement à la reprise après incident.</td></tr>
                <tr><td>Pièces de vérification</td><td>Accès fortement limité et suppression après la décision dès qu’elles ne sont plus nécessaires ; le résultat du contrôle peut être conservé pour la preuve et la prévention de la fraude.</td></tr>
                <tr><td>Journaux de sécurité et adresses IP</td><td>En principe 12 mois, sauf incident, fraude ou obligation légale.</td></tr>
                <tr><td>Présence des membres en ligne</td><td>La rubrique est effacée à la fermeture signalée de l’onglet. Sans signal pendant 75 secondes, la présence expire. La rubrique expirée est effacée lors du nettoyage programmé chaque minute. Aucun historique de navigation par membre n’est constitué par ce compteur.</td></tr>
                <tr><td>Fréquentation en direct des pages publiques sans connexion</td><td>Un signal par onglet visible associe la rubrique publique à une empreinte temporaire de session. Le signal expire après 45 secondes sans actualisation. Les données expirées sont purgées chaque minute. Aucun historique de navigation individuel n’est constitué par ce compteur.</td></tr>
                <tr><td>Compteurs agrégés de mesure d’audience</td><td>25 mois au maximum, avec réexamen périodique de la durée utile.</td></tr>
                <tr><td>Consentements et oppositions</td><td>Pendant la durée nécessaire à prouver et respecter le choix.</td></tr>
            </tbody>
        </table></div>
        <p class="small text-muted">Une conservation peut être prolongée dans une archive à accès restreint pour respecter une obligation ou défendre un droit, puis les données sont supprimées ou anonymisées.</p>

        <h4 class="mt-4">6. Vos droits</h4>
        <p>Vous pouvez demander l’accès, la rectification, l’effacement, la limitation, l’opposition ou la portabilité lorsque ces droits s’appliquent, retirer un consentement et définir les suites applicables après votre décès lorsque le droit national le prévoit. Une réponse est apportée en principe sous un mois ; une preuve d’identité peut être demandée en cas de doute raisonnable. Vous pouvez aussi introduire une réclamation auprès de l’autorité de contrôle compétente, notamment la CNIL en France.</p>

        <h4 class="mt-4" id="suppression-donnees">Suppression d’un compte et de ses données</h4>
        <p>Un utilisateur connecté peut demander la suppression de son compte depuis <strong>Paramètres &gt; Supprimer le compte</strong>. S’il ne peut plus se connecter, notamment après une inscription avec Google, il peut utiliser le <a href="{{ route('contact.index') }}">formulaire de contact</a> en indiquant l’adresse e-mail associée au compte et l’objet « Suppression de mes données ».</p>
        <p>Après vérification de la demande, le compte et les données qui ne sont plus nécessaires sont supprimés ou anonymisés. Certaines informations peuvent être conservées dans une archive à accès restreint pendant la durée imposée par la loi ou nécessaire à la prévention de la fraude, à la comptabilité et à la défense de droits.</p>

        <h4 class="mt-4">7. Sécurité et transferts</h4>
        <p>Des mesures organisationnelles et techniques protègent les accès, sessions, documents et paiements. Lorsqu’un prestataire traite des données hors de l’Espace économique européen, le transfert repose sur une décision d’adéquation ou des garanties reconnues, telles que les clauses contractuelles types, avec les mesures complémentaires nécessaires.</p>

        <h4 class="mt-4">8. Classement et décisions automatisées</h4>
        <p>Pour prévenir les inscriptions automatisées et les sollicitations en série, Prokejem limite les actions très rapprochées et conserve des compteurs de sécurité pendant 48 heures, avec une purge horaire. Un administrateur habilité peut placer un compte sous observation pendant 30 jours. Ce suivi compte les consultations de profils et d’annonces, les recherches de membres, les nouvelles conversations et propositions par minute. Il ne contient ni le texte des recherches ou messages, ni les destinataires, ni les pages précises consultées. L’observation ne modifie pas les droits du compte. Les indices d’automatisation sont soumis à un examen humain.</p>
        <p>Des systèmes peuvent classer les annonces, détecter les doublons ou signaler un risque à partir de critères décrits dans les <a href="{{ route('legal.platform-rules') }}#classement">règles de la marketplace</a>. Une restriction importante peut être contestée auprès du support. La plateforme ne prend pas de décision produisant un effet juridique uniquement sur la base d’un profilage sans appliquer les garanties requises.</p>

        <p class="mt-5 text-muted small">Dernière mise à jour : {{ config('legal.last_updated') ?: date('d/m/Y') }}</p>
    </div></div>
</div></div></div>
@endsection
