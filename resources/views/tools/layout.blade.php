<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $meta['title'] }}</title>
    <meta name="description" content="{{ $meta['description'] }}">
    <meta name="robots" content="{{ ($privateDocument ?? false) ? 'noindex,nofollow' : 'index,follow,max-image-preview:large' }}">
    <link rel="canonical" href="{{ route('tools.'.$tool) }}">
    <meta property="og:url" content="{{ route('tools.'.$tool) }}">
    <meta property="og:type" content="{{ in_array($tool, ['e-invoicing', 'mayotte-invoicing'], true) ? 'article' : 'website' }}">
    <meta property="og:locale" content="fr_FR">
    <meta property="og:site_name" content="Prokejem Outils">
    <meta property="og:title" content="{{ $meta['title'] }}">
    <meta property="og:description" content="{{ $meta['description'] }}">
    <meta property="og:image" content="{{ asset(isset($meta['model']) ? 'images/outils/modele-'.$meta['model'].'.png' : 'images/social-card.png') }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="theme-color" content="#4f46e5">
    <link rel="icon" href="{{ asset('images/brand/prokejem-symbol.png') }}">
    @include('partials.structured-data')
    <link rel="stylesheet" href="{{ asset('css/tools.css') }}?v={{ filemtime(public_path('css/tools.css')) }}">
    <script defer src="{{ asset('js/tools.js') }}?v={{ filemtime(public_path('js/tools.js')) }}"></script>
    @guest
        <link rel="stylesheet" href="{{ asset('css/header-guest.css') }}?v={{ filemtime(public_path('css/header-guest.css')) }}">
        <script defer src="{{ asset('js/guest-identify.js') }}"></script>
    @endguest
    @include('tools.measure')
    @if(in_array($meta['group'] ?? '', ['create','guide','business'], true) || $tool === 'index')
        <link rel="stylesheet" href="{{ asset('css/business-tools.css') }}?v={{ filemtime(public_path('css/business-tools.css')) }}">
    @endif
    @stack('head')
</head>
<body>
    <a class="skip" href="#content">Aller au contenu</a>
    <header class="mast">
        <nav aria-label="Navigation principale">
            <a class="brand" href="{{ route('tools.index') }}"><x-brand-mark variant="wordmark" :decorative="false" :size="30" /><span>Outils</span></a>
            <div class="tools-nav">
                <a href="{{ route('tools.index') }}" @if($tool === 'index') aria-current="page" @endif>Tous les outils</a>
                @foreach(\App\Support\ToolCatalog::items('edit') as $key => $entry)
                    <a href="{{ route('tools.'.$key) }}" @if($tool === $key) aria-current="page" @endif>{{ match ($key) { 'pdf-editor' => 'Modifier un PDF', 'pdf-form' => 'Remplir un PDF', default => $entry['name'] } }}</a>
                @endforeach
                <details class="tool-menu" @if(in_array($meta['group'] ?? '', ['create','guide','business'], true)) data-active @endif>
                    <summary>Créer</summary>
                    <div>
                        <a href="{{ route('tools.create-quote') }}">Créer un devis</a>
                        <a href="{{ route('tools.create-invoice') }}">Créer une facture</a>
                        <a href="{{ route('tools.e-invoicing') }}" @if($tool === 'e-invoicing') aria-current="page" @endif>Facturation électronique</a>
                        <a class="group-link" href="{{ route('tools.index') }}#outils-pro">Modèles et calculs pro</a>
                    </div>
                </details>
                @foreach(['convert' => 'Convertir', 'compress' => 'Compresser'] as $group => $label)
                    <details class="tool-menu" @if(($meta['group'] ?? $tool) === $group) data-active @endif>
                        <summary>{{ $label }}</summary>
                        <div>
                            <a href="{{ route('tools.'.$group) }}">{{ $label }} un fichier</a>
                            @foreach(\App\Support\ToolCatalog::items($group) as $key => $entry)
                                <a href="{{ route('tools.'.$key) }}">{{ $entry['name'] }}</a>
                            @endforeach
                        </div>
                    </details>
                @endforeach
            </div>
            <details class="tool-menu mobile-menu">
                <summary aria-label="Menu des outils">
                    <svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M3 5h18M3 12h18M3 19h18"/></svg>
                </summary>
                <div>
                    <a href="{{ route('tools.index') }}">Tous les outils</a>
                    @foreach(['create', 'guide', 'business', 'edit', 'convert', 'compress'] as $group)
                        @if(in_array($group, ['convert', 'compress'], true))
                            <a class="group-link" href="{{ route('tools.'.$group) }}">{{ \App\Support\ToolCatalog::PAGES[$group]['name'] }}</a>
                        @endif
                        @foreach(\App\Support\ToolCatalog::items($group) as $key => $entry)
                            @continue(($entry['regional'] ?? false) && $key !== $tool)
                            <a href="{{ route('tools.'.$key) }}" @if($key === $tool) aria-current="page" @endif>{{ $entry['name'] }}</a>
                        @endforeach
                    @endforeach
                </div>
            </details>
            @auth
                <a class="secondary" href="{{ route(isset($meta['kind']) ? 'pro.dashboard' : 'feed') }}">Mon espace{{ isset($meta['kind']) ? ' pro' : '' }}</a>
            @else
                @if(isset($kind) && in_array($kind, ['quote','invoice'], true))
                    <details class="pk-ident" data-guest-auth>
                        <summary class="pk-ident__toggle">S'identifier</summary>
                        <div class="pk-ident__menu">
                            @foreach(['login' => 'Connexion', 'register' => 'Inscription'] as $action => $text)
                                <button form="{{ isset($document) ? 'continue-document' : 'commercial-form' }}" type="submit"
                                    class="pk-ident__btn" formnovalidate
                                    formaction="{{ isset($document) ? route('tool-documents.continue', [$document, $action]) : route('tool-documents.draft', [$kind, $action]) }}">{{ $text }}</button>
                            @endforeach
                        </div>
                    </details>
                    @isset($document)<form id="continue-document" method="post" hidden>@csrf</form>@endisset
                @else
                    @include('partials.guest-identify', ['toolAuthParams' => in_array($tool,['pdf-form','e-invoicing'],true) ? ['from_tool' => $tool, 'continue' => $tool] : ['from_tool' => $tool]])
                @endif
            @endauth
        </nav>
    </header>
    <main id="content" @class(['hub' => in_array($tool, ['index','convert'], true)])>
        <nav class="crumbs" aria-label="Fil d’Ariane">
            <a href="{{ route('homepage') }}">Accueil</a><span aria-hidden="true">›</span>
            @if($tool !== 'index')
                <a href="{{ route('tools.index') }}">Prokejem Outils</a><span aria-hidden="true">›</span>
            @endif
            <span aria-current="page">{{ $meta['name'] }}</span>
        </nav>
        @yield('content')
    </main>
    <footer>
        <span>© {{ date('Y') }} Prokejem</span>
        <a href="{{ route('ads.index') }}">Annonces</a>
        <a href="{{ route('providers.index') }}">Prestataires</a>
        <a href="{{ route('about') }}">Qui sommes-nous ?</a>
        <a href="{{ route('contact.index') }}">Contact</a>
        <a href="{{ route('legal.privacy') }}">Confidentialité</a>
        <a href="{{ route('legal.mentions') }}">Mentions légales</a>
    </footer>
</body>
</html>
