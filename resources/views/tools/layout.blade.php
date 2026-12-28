<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $meta['title'] }}</title>
    <meta name="description" content="{{ $meta['description'] }}">
    <meta name="robots" content="{{ ($privateDocument ?? false) ? 'noindex,nofollow' : 'index,follow,max-image-preview:large' }}">
    <link rel="canonical" href="{{ route('tools.'.$tool) }}">
    @unless($privateDocument ?? false)
        @include('tools.share-head')
    @endunless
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
    @if(!($privateDocument ?? false) && $tool !== 'index')
        <link rel="stylesheet" href="{{ asset('css/other-tools.css') }}?v={{ filemtime(public_path('css/other-tools.css')) }}">
    @endif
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
                        @auth <a href="{{ route('pro.dashboard') }}">Mon espace pro</a> @endauth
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
                    @auth <a href="{{ route('pro.dashboard') }}">Mon espace pro</a> @endauth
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
                @php($providerFeed = auth()->user()->isProfessionnel() || auth()->user()->isServiceProvider())
                <a class="secondary tool-feed" href="{{ route('feed', ['mode' => $providerFeed ? 'provider' : 'client']) }}">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M3 10 12 3l9 7v11h-7v-7h-4v7H3z"/></svg>
                    <span>Fil {{ $providerFeed ? 'prestataire' : 'particulier' }}</span>
                </a>
            @else
                @if(isset($kind) && in_array($kind, ['quote','invoice'], true))
                    <details class="pk-ident" data-guest-auth>
                        <summary class="pk-ident__toggle">S'identifier</summary>
                        <div class="pk-ident__menu">
                            @foreach(['login' => 'Connexion', 'register' => 'Inscription'] as $action => $text)
                                <button form="{{ isset($document) ? 'continue-document' : 'commercial-form' }}" type="submit"
                                    class="pk-ident__btn" formnovalidate
                                    formaction="{{ isset($document) ? route('tool-documents.continue', [$document, $action, 'stay' => 1]) : route('tool-documents.draft', [$kind, $action, 'stay' => 1]) }}">{{ $text }}</button>
                            @endforeach
                        </div>
                    </details>
                    @isset($document)<form id="continue-document" method="post" hidden>@csrf</form>@endisset
                @else
                    @include('partials.guest-identify', ['toolAuthParams' => ['from_tool' => $tool]])
                @endif
            @endauth
        </nav>
    </header>
    <main id="content" @class(['hub' => in_array($tool, ['index','convert'], true)])>
        <nav class="crumbs" aria-label="Fil d’Ariane">
            <a href="{{ route('homepage') }}">Accueil</a><span aria-hidden="true">›</span>
            @if($tool !== 'index')
                <a href="{{ route('tools.index') }}">Prokejem Outils</a><span class="tool-current" aria-hidden="true">›</span>
            @endif
            <span aria-current="page" @class(['tool-current' => $tool !== 'index'])>{{ $meta['name'] }}</span>
            @unless($privateDocument ?? false)
                @include('tools.share')
            @endunless
        </nav>
        @if($tool !== 'index' && !($privateDocument ?? false))
            @include('tools.other-tools')
        @endif
        @if($tool === 'index')
            @if(auth()->check() && !auth()->user()->isAdmin())
                @include('partials.member-assistance')
            @else
                <style>.assist-notice:not(:target) { display:none }</style>
                <p id="partage-rubrique" class="assist-notice" style="margin-bottom:16px">
                    @guest
                        <a href="{{ route('login', ['from_tool' => 'index']) }}">Connectez-vous avec votre compte membre</a>
                        pour activer le partage de rubrique avec l’assistance.
                    @else
                        Pour activer le partage, ouvrez Prokejem Outils avec un compte membre. Vous utilisez actuellement un compte administrateur.
                    @endguest
                </p>
            @endif
        @endif
        @yield('content')
        @if($downloadGate ?? false)
            @include('tools.download-access')
        @endif
    </main>
    <footer>
        <span>© {{ date('Y') }} Prokejem</span>
        <a href="{{ route('ads.index') }}">Annonces</a>
        <a href="{{ route('providers.index') }}">Prestataires</a>
        <a href="{{ route('about') }}">Qui sommes-nous ?</a>
        <a href="{{ route('contact.index') }}">Contact</a>
        <a href="{{ route('legal.privacy') }}">Confidentialité</a>
        @if(auth()->check() && !auth()->user()->isAdmin())
            <a href="{{ route('tools.index') }}#partage-rubrique">Partager ma rubrique avec l’assistance</a>
        @endif
        <a href="{{ route('legal.mentions') }}">Mentions légales</a>
    </footer>
    @stack('shareDialog')
    @include('partials.guest-presence')
    @include('partials.user-presence', ['presenceOnly' => true])
</body>
</html>
