@extends('layouts.app')

@section('title', 'Politique des cookies - ' . config('app.name', 'Prokejem'))
@section('meta_description', 'Informations sur les cookies nécessaires au fonctionnement de ' . config('app.name', 'Prokejem') . '.')

@section('content')
<div class="container py-5"><div class="row justify-content-center"><div class="col-lg-8">
    <nav aria-label="breadcrumb" class="mb-3"><ol class="breadcrumb small"><li class="breadcrumb-item"><a href="{{ url('/') }}">Accueil</a></li><li class="breadcrumb-item active">Cookies</li></ol></nav>
    <div class="card border-0 shadow-sm"><div class="card-body p-4 p-md-5">
        <h1 class="mb-4">Politique des cookies</h1>
        <h4 class="mt-4">1. Cookies utilisés</h4>
        <p>La plateforme utilise des cookies strictement nécessaires à la session, à la protection CSRF, à la connexion et à certaines mesures de prévention des abus. Sans eux, l’authentification, les formulaires ou certains outils ne peuvent pas fonctionner correctement.</p>
        <p>Dans Prokejem Outils, le cookie <code>pk_document_browser</code> identifie le navigateur pendant un an pour gérer l’accès aux téléchargements et rattacher vos créations à votre compte. Il est distinct de la mesure d’audience.</p>

        <h4 class="mt-4">2. Mesure d’audience et publicité</h4>
        <p>Prokejem réalise une mesure d’audience interne, limitée à l’amélioration du service. Elle utilise la session déjà nécessaire au fonctionnement du site et ne dépose aucun cookie publicitaire ou identifiant tiers.</p>
        <p>Les visites des administrateurs sont exclues. Lorsqu’un administrateur s’identifie, les compteurs provisoires de sa session peuvent être déduits des totaux. Le cookie <code>pk_skip_audience</code> suspend la mesure des visites anonymes sur ce navigateur pendant 180 jours après sa connexion ou sa déconnexion. Ce cookie ne contient aucun identifiant. Un autre membre connecté conserve ses propres réglages.</p>
        <p>Pour comprendre comment les visiteurs trouvent Prokejem Outils, nous classons leur première arrivée dans la session par canal de partage, catégorie de campagne ou site d’origine reconnu. Les liens de partage utilisent la même marque pour tous les destinataires d’un canal. Le pays ou territoire est estimé localement à partir de l’adresse IP, sans transmission à un service externe. Les compteurs des outils ne conservent ni cette adresse ni l’URL complète de provenance.</p>
        <p>Pour les statistiques dans la durée, seuls des compteurs agrégés par jour, page, canal, pays ou territoire, utilisation des outils (saisie, traitement, création, identification, accès au paiement et téléchargement), étape du formulaire de demande, statut invité ou connecté, type d’appareil et mode d’ouverture (navigateur ou application installée) sont conservés. La table de mesure ne contient ni identifiant de compte, ni adresse IP, ni user-agent complet, ni réponse saisie dans un formulaire, ni recherche, ni contenu de message, ni identifiant de clic. Ces compteurs sont supprimés au plus tard après 25 mois et ne sont pas transmis à un tiers.</p>
        <p>Pour les visiteurs sans connexion, un signal temporaire indique quelle page publique est visible. Les administrateurs voient le nombre de sessions actives par page. Les paramètres des liens, les recherches et les documents restent exclus. Ce signal utilise la session existante et cesse à la fermeture de la page ou à la désactivation de la mesure.</p>
        <p>Quand vous êtes connecté, les administrateurs habilités peuvent voir votre nom, la durée de votre présence en ligne et la rubrique en cours. Désactivez la mesure ci-dessous pour masquer cette rubrique sur cet appareil. Vous restez alors indiqué en ligne.</p>
        <div class="border rounded-3 p-3 my-3" id="audienceMeasurementChoice">
            <p>Pour les devis et factures, la page d’origine de l’essai peut être associée à sa date de début pour compter les premiers abonnements dans un rapport agrégé. Désactivez la mesure en étant connecté pour retirer l’origine de votre essai.</p>
            <p class="mb-2 fw-semibold">Mesure d’audience sur cet appareil</p>
            <p class="small text-muted mb-3" id="audienceMeasurementStatus">Vérification du choix…</p>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="audienceMeasurementDisable">Désactiver la mesure</button>
            <button type="button" class="btn btn-outline-primary btn-sm" id="audienceMeasurementEnable">Autoriser la mesure</button>
        </div>

        @include('partials.member-assistance')
        <h4 class="mt-4">3. Services externes</h4>
        <p>Une connexion OAuth ou un paiement peut vous rediriger vers le service choisi, par exemple Google ou Stripe. Ces services appliquent leurs propres politiques lorsque vous interagissez avec eux.</p>

        <h4 class="mt-4">4. Vos choix</h4>
        <p>Vous pouvez supprimer ou bloquer les cookies depuis votre navigateur. Le blocage des cookies nécessaires peut empêcher la connexion et l’envoi de formulaires.</p>

        <p class="mt-5 text-muted small">Dernière mise à jour : {{ config('legal.last_updated') ?: date('d/m/Y') }}</p>
    </div></div>
</div></div></div>
<script>
(() => {
    const key = 'prokejem_usage_disabled';
    const excluded = @json(\App\Services\UsageAnalytics::isInternal(request()));
    const browserPrivacy = @json(\App\Services\UsageAnalytics::browserPrivacy(request()))
        || navigator.globalPrivacyControl || navigator.doNotTrack === '1' || window.doNotTrack === '1';
    const status = document.getElementById('audienceMeasurementStatus');
    const disable = document.getElementById('audienceMeasurementDisable');
    const enable = document.getElementById('audienceMeasurementEnable');

    const storageAvailable = (() => {
        try {
            localStorage.setItem('prokejem_storage_test', '1');
            localStorage.removeItem('prokejem_storage_test');
            return true;
        } catch (error) {
            return false;
        }
    })();

    const refresh = () => {
        if (!storageAvailable) {
            status.textContent = 'Le stockage local est indisponible : aucune mesure n’est envoyée depuis cet appareil.';
            disable.hidden = true;
            enable.hidden = true;
            return;
        }

        const isDisabled = localStorage.getItem(key) === '1';
        if (browserPrivacy) {
            status.textContent = 'Votre navigateur demande de ne pas suivre vos visites. Prokejem respecte ce choix et masque la rubrique que vous consultez.';
        } else if (isDisabled) {
            status.textContent = 'La mesure d’audience est désactivée sur cet appareil.';
        } else if (excluded) {
            status.textContent = 'Vos visites sont actuellement exclues. Vous pouvez aussi désactiver la mesure sur ce navigateur pour vos tests sans connexion.';
        } else {
            status.textContent = 'La mesure d’audience est actuellement autorisée sur cet appareil.';
        }
        disable.hidden = isDisabled;
        enable.hidden = !isDisabled || browserPrivacy;
    };

    disable.addEventListener('click', () => {
        localStorage.setItem(key, '1');
        window.dispatchEvent(new Event('pk:audience-choice'));
        refresh();
        fetch(@json(route('tool-usage.store')), {
            method:'POST', headers:{'X-CSRF-TOKEN':@json(csrf_token()), 'Content-Type':'application/json'},
            body:JSON.stringify({event:'disable'}), keepalive:true
        }).catch(() => {});
    });
    enable.addEventListener('click', () => {
        localStorage.removeItem(key);
        window.dispatchEvent(new Event('pk:audience-choice'));
        refresh();
    });
    refresh();
})();
</script>
@endsection
