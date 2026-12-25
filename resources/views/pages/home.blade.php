<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    @include('partials.pwa-head')
    <title>{{ config('app.name', 'Prokejem') }} — Décrivez votre besoin, recevez des propositions</title>
    <meta name="description" content="Bricolage, ménage, cours, informatique… Décrivez votre besoin gratuitement sur {{ config('app.name', 'Prokejem') }} et choisissez parmi les prestataires qui vous répondent. Vous proposez vos services ? Créez votre profil.">
    <link rel="canonical" href="{{ url('/') }}">

    <!-- Open Graph / Social Sharing -->
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ config('app.name', 'Prokejem') }} — Décrivez votre besoin, recevez des propositions">
    <meta property="og:description" content="Trouvez un prestataire et comparez ses propositions. Professionnels, présentez vos services, créez vos devis et suivez vos factures avec Prokejem.">
    <meta property="og:url" content="{{ url('/') }}">
    <meta property="og:image" content="{{ asset('images/social-card.png') }}">
    <meta property="og:image:type" content="image/png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="{{ config('app.name', 'Prokejem') }}, services de proximité">
    <meta property="og:site_name" content="{{ config('app.name', 'Prokejem') }}">
    <meta property="og:locale" content="fr_FR">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ config('app.name', 'Prokejem') }} — Services de proximité">
    <meta name="twitter:description" content="Trouvez un prestataire ou proposez vos services. Créez vos devis et suivez vos factures dans votre espace Pro.">
    <meta name="twitter:image" content="{{ asset('images/social-card.png') }}">
    <script type="application/ld+json">
        {!! json_encode([
            '@'.'context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => config('app.name', 'Prokejem'),
            'url' => url('/'),
            'logo' => asset('images/brand/prokejem-logo.png'),
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => url('/ads') . '?q={search_term_string}',
                'query-input' => 'required name=search_term_string',
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preload" as="image" type="image/webp" media="(min-width: 1025px)" href="{{ asset('images/home/artisan-maison-panorama-1920.webp') }}" imagesrcset="{{ asset('images/home/artisan-maison-panorama-960.webp') }} 960w, {{ asset('images/home/artisan-maison-panorama-1920.webp') }} 1920w" imagesizes="54vw" fetchpriority="high">
    <link rel="stylesheet" href="{{ asset('css/public-home.css') }}?v={{ @filemtime(public_path('css/public-home.css')) ?: 1 }}">
    @include('partials.content-panel-styles')
    <link rel="stylesheet" href="{{ asset('css/header-guest.css') }}?v={{ @filemtime(public_path('css/header-guest.css')) ?: 1 }}">
    <script defer src="{{ asset('js/pk-search.js') }}?v={{ @filemtime(public_path('js/pk-search.js')) ?: 1 }}"></script>
    <script defer src="{{ asset('js/public-home.js') }}?v={{ @filemtime(public_path('js/public-home.js')) ?: 1 }}"></script>
    <script defer src="{{ asset('js/guest-identify.js') }}?v={{ @filemtime(public_path('js/guest-identify.js')) ?: 1 }}"></script>
</head>
<body class="public-home">
<div class="ph-page">
    <a href="#home-main" class="ph-skip">Aller au contenu</a>
    @include('pages.partials.home-nav')

    <main id="home-main">
        @include('pages.partials.home-hero')
        @include('pages.partials.home-shield')
        @include('pages.partials.home-latest-ads')
        @include('pages.partials.home-steps')
        @include('pages.partials.home-providers')
        @include('pages.partials.home-categories')
        @include('pages.partials.home-reviews')
        @include('pages.partials.home-provider-band')
        @include('pages.partials.home-faq')
    </main>

    @include('pages.partials.home-footer')

    <aside class="home-mobile-cta" id="home-mobile-cta" aria-label="Choisir mon parcours" hidden>
        <a href="{{ route('demand.create') }}" class="home-mobile-cta__main">Décrire mon besoin <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
        <a href="{{ route('register', ['continue' => 'provider']) }}" class="home-mobile-cta__alt">Je propose</a>
    </aside>
    <button type="button" id="scrollTopBtn" aria-label="Revenir en haut de la page" hidden><i class="fas fa-arrow-up" aria-hidden="true"></i></button>
</div>

    @include('partials.site-share-modal')
    @include('partials.usage-analytics')
    @include('partials.push-notifications')
    @include('partials.pwa-install')
    @include('partials.session-inactivity')
</body>
</html>
