<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')</title>
    <meta name="description" content="@yield('description')">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="@yield('title')">
    <meta property="og:description" content="@yield('description')">
    <meta name="theme-color" content="#4f46e5">
    <link rel="icon" href="{{ asset('images/brand/prokejem-symbol.png') }}">
    <link rel="stylesheet" href="{{ asset('css/tools.css') }}?v={{ filemtime(public_path('css/tools.css')) }}">
    @guest
        <link rel="stylesheet" href="{{ asset('css/header-guest.css') }}?v={{ filemtime(public_path('css/header-guest.css')) }}">
        <script defer src="{{ asset('js/guest-identify.js') }}"></script>
    @endguest
    @stack('head')
</head>
<body>
    <a class="skip" href="#content">Aller au contenu</a>
    <header class="mast">
        <nav aria-label="Navigation principale">
            <a class="brand" href="{{ route('homepage') }}"><x-brand-mark variant="wordmark" :decorative="false" :size="32" /></a>
            <a class="wide" href="{{ route('ads.index') }}">Annonces</a>
            <a class="wide" href="{{ route('providers.index') }}">Prestataires</a>
            <a class="wide active" href="{{ route('tools.index') }}">Prokejem Outils</a>
            <a class="wide" href="{{ route('contact.index') }}">Contact</a>
            @auth
                <a class="secondary" href="{{ route('feed') }}">Mon espace</a>
            @else
                @include('partials.guest-identify')
            @endauth
        </nav>
    </header>
    <main id="content">
        <nav class="crumbs" aria-label="Fil d’Ariane">
            <a href="{{ route('homepage') }}">Accueil</a><span aria-hidden="true">›</span>
            @if(request()->routeIs('tools.index'))
                <span aria-current="page">Prokejem Outils</span>
            @else
                <a href="{{ route('tools.index') }}">Prokejem Outils</a><span aria-hidden="true">›</span>
                <span aria-current="page">@yield('crumb', 'PDF en Word')</span>
            @endif
        </nav>
        @yield('content')
    </main>
    <footer>
        <span>© {{ date('Y') }} Prokejem</span>
        <a href="{{ route('about') }}">Qui sommes-nous ?</a>
        <a href="{{ route('contact.index') }}">Contact</a>
        <a href="{{ route('legal.privacy') }}">Confidentialité</a>
        <a href="{{ route('legal.mentions') }}">Mentions légales</a>
    </footer>
</body>
</html>
