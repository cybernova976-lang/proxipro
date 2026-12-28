<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Devis et factures en ligne, essai gratuit de 7 jours — {{ config('app.name', 'Prokejem') }}</title>
    <meta name="description" content="Créez un devis et une facture sans inscription. Essayez la gestion de vos documents dans l’espace pro pendant 7 jours sans carte bancaire.">
    <link rel="canonical" href="{{ route('quote-tool.landing') }}">
    @include('tools.share-head', ['tool' => 'landing'])
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    @include('partials.pwa-head')
    @include('tools.measure', ['tool' => 'landing'])
    <link rel="stylesheet" href="{{ asset('css/quote-landing.css') }}?v={{ filemtime(public_path('css/quote-landing.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/other-tools.css') }}?v={{ filemtime(public_path('css/other-tools.css')) }}">
</head>
<body class="pk-docs">
@php
    $pkSubscriptionsOpen = $proSubscriptionsEnabled ?? \App\Support\PlatformFeatures::proSubscriptionsEnabled();
    // Version gratuite : les PDF portent un filigrane, que Premium retire (décision du 25/11/2026).
    $pkWatermarkNote = 'Leurs PDF portent le filigrane « Prokejem · version gratuite »'
        .($pkSubscriptionsOpen ? ' ; Premium le retire.' : '.');
    $pkIncluded = [
        ['Devis et factures numérotés', 'Chaque document reçoit son numéro définitif à l’émission, dans une suite continue. Un brouillon reste modifiable jusque-là.'],
        ['Devis accepté en ligne', 'Votre client reçoit un lien, lit le devis sans créer de compte, puis l’accepte ou le refuse. Sa réponse est datée et figure sur le PDF.'],
        ['PDF et envoi par e-mail', 'Vous téléchargez le document ou vous l’envoyez à votre client depuis sa fiche, avec le PDF en pièce jointe.'],
        ['Acompte et facture du devis', 'Un devis accepté se transforme en facture préremplie. S’il prévoit un acompte, vous le facturez à part ; la facture finale le déduit.'],
        ['Avoirs', 'Une facture émise ne se modifie pas : vous la corrigez ou l’annulez par un avoir, total ou partiel.'],
        ['Suivi des paiements', 'Une facture envoyée et échue passe « En retard » toute seule. Vos montants en attente et encaissés sont calculés pour vous.'],
    ];
    $pkPremium = [
        ...(config('einvoicing.controlled') ? ['Facturation électronique via SUPER PDP avec une formule éligible, après vérification et accord de Prokejem'] : []),
        'Création de devis et de factures après les 7 jours d’essai',
        'Vos devis et vos factures sans le filigrane de la version gratuite',
        'Modèles de devis réutilisables',
        'Relance automatique des devis sans réponse',
        'Votre logo sur vos devis et vos factures',
        'Rappel automatique de vos factures impayées',
    ];
@endphp
<header class="pk-docs__header">
    <nav class="pk-docs__wrap pk-docs__nav" aria-label="Navigation principale">
        <a class="pk-docs__brand" href="{{ route('homepage') }}"><x-brand-mark variant="wordmark" :size="36" :decorative="false" /></a>
        @guest
            <a class="pk-docs__link" href="{{ route('login', ['continue' => 'documents']) }}">Connexion</a>
        @else
            <a class="pk-docs__link" href="{{ route('pro.dashboard') }}">Mon tableau de bord</a>
        @endguest
    </nav>
</header>
<main class="pk-docs__wrap pk-docs__main">
    <section class="pk-docs__hero" aria-labelledby="pk-docs-title">
        <div class="tool-share-row">
            <span class="pk-docs__eyebrow">Espace Pro</span>
            @include('tools.share', ['tool' => 'landing'])
        </div>
        @include('tools.other-tools', ['tool' => 'landing'])
        <h1 id="pk-docs-title">Du devis accepté à la facture réglée</h1>
        <div class="pk-docs__start">
            <div>
                <p class="pk-docs__lead">Commencez dans Prokejem Outils, sans créer de compte.</p>
                <a class="pk-docs__button" href="{{ route('tools.create-invoice') }}">Ouvrir le générateur de facture →</a>
                <a class="pk-docs__button pk-docs__alt" href="{{ route('tools.create-quote') }}">Préparer un devis</a>
                <p class="pk-docs__note">Personnalisez votre document et vérifiez le résultat avant de le télécharger.</p>
            </div>
            <div class="pk-docs__sample" aria-hidden="true">
                <strong>FACTURE</strong><small>Exemple</small>
                <span>Prestation <b>200,00 €</b></span>
                <span>TVA (20 %) <b>40,00 €</b></span>
                <span>Total TTC <b>240,00 €</b></span>
            </div>
        </div>
        <h2>Comment passer à la facturation électronique avec Prokejem ?</h2>
        <p>Les démarches dépendent de la taille de votre entreprise et de vos clients. Prokejem vous aide à vérifier les mentions de votre facture et à préparer un fichier Factur-X dans l’espace Pro. @if(config('einvoicing.controlled'))Après activation, envoyez vos factures via SUPER PDP et suivez leur statut. Vous pouvez aussi activer séparément la réception des factures fournisseurs.@else La transmission passe par une plateforme agréée.@endif</p>
        <a class="pk-docs__link" href="{{ route('tools.e-invoicing') }}#calendrier">Voir les démarches pour mon entreprise →</a>
        <h2>Pour suivre vos clients dans l’espace pro</h2>
        <p class="pk-docs__lead">Essayez la création de devis et factures pendant 7 jours sans carte bancaire.
            @if($pkSubscriptionsOpen)
                À la fin de l’essai, choisissez un abonnement Prokejem ou gardez vos documents en lecture seule.
            @else
                Sans abonnement, vos documents restent en lecture seule après l’essai.
            @endif
            Aucun paiement automatique.
        </p>
        @guest
            <a class="pk-docs__button" href="{{ route('register', ['continue' => 'documents']) }}">Créer mon compte</a>
        @else
            <a class="pk-docs__button" href="{{ route('pro.quotes') }}">Créer mes devis et factures</a>
        @endguest
        <p class="pk-docs__note">Complétez votre identité et vérifiez les mentions avant émission. {{ $pkWatermarkNote }} <a href="{{ route('public.provider-offers') }}">Voir les offres et tarifs</a>.</p>
    </section>

    <section aria-labelledby="pk-docs-included">
        <h2 id="pk-docs-included">Ce que comprend l’essai</h2>
        <ul class="pk-docs__grid">
            @foreach($pkIncluded as [$pkTitle, $pkText])
                <li class="pk-docs__card">
                    <h3>{{ $pkTitle }}</h3>
                    <p>{{ $pkText }}</p>
                </li>
            @endforeach
        </ul>
    </section>

    <section class="pk-docs__premium" aria-labelledby="pk-docs-premium">
        <h2 id="pk-docs-premium">{{ $pkSubscriptionsOpen ? 'Ce que Premium ajoute' : 'Ce que Premium ajoutera' }}</h2>
        @unless($pkSubscriptionsOpen)
            <p data-pk-premium-closed>{{ \App\Services\CommercialDocumentAllowance::SUBSCRIPTIONS_CLOSED }}</p>
        @endunless
        <ul>
            @foreach($pkPremium as $pkLine)
                <li>{{ $pkLine }}</li>
            @endforeach
        </ul>
        <p><a href="{{ route('public.provider-offers') }}">Comparer le gratuit, les options à la carte et Premium</a></p>
    </section>

    <section class="pk-docs__terms" aria-labelledby="pk-docs-terms">
        <h2 id="pk-docs-terms">Avant de commencer</h2>
        <p>Aucun justificatif n’est demandé pour activer l’essai. Le formulaire reprend les informations de votre compte. Vérifiez le SIRET de votre établissement et complétez vos coordonnées avant de valider.</p>
        <p>Le formulaire demande les mentions utiles à une facture (conditions de paiement, pénalités de retard pour un client professionnel, mention d’exonération de TVA). Vous restez responsable du contenu de vos documents : faites-les relire par votre comptable en cas de doute.</p>
        <p><a href="{{ route('legal.pro-terms') }}">Consulter les conditions de l’espace Pro</a></p>
    </section>
</main>
<footer class="pk-docs__footer">
    <div class="pk-docs__wrap pk-docs__footer-links">
        <a href="{{ route('legal.mentions') }}">Mentions légales</a>
        <a href="{{ route('legal.platform-rules') }}">Règles de la marketplace</a>
        <a href="{{ route('contact.index') }}">Contact</a>
    </div>
</footer>
@stack('shareDialog')
    @include('partials.guest-presence')
    @include('partials.user-presence', ['presenceOnly' => true])
</body>
</html>
