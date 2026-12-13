<nav class="ph-top" id="mainNav" aria-label="Navigation principale">
    <div class="ph-wrap">
        <div class="ph-top__bar">
            <a href="{{ url('/') }}" class="ph-logo">
                <x-brand-mark variant="wordmark" :size="36" :decorative="false" />
            </a>
            <div class="ph-nav">
                <a href="{{ url('/ads') }}">Annonces</a>
                <a href="{{ route('providers.index') }}">Prestataires</a>
                <a href="{{ route('tools.index') }}">Prokejem Outils</a>
                <a href="#comment-ca-marche">Comment ça marche</a>
                <a href="{{ route('register', ['continue' => 'provider']) }}">Devenir prestataire</a>
            </div>
            <a href="{{ route('contact.index') }}" class="ph-contact">Contact</a>
            @include('partials.guest-identify')
            <button type="button" class="ph-burger" id="navBurger" aria-label="Ouvrir le menu" aria-controls="mobileMenu" aria-expanded="false">
                <i class="fas fa-bars" id="burgerIcon" aria-hidden="true"></i>
            </button>
        </div>
        <div class="ph-menu" id="mobileMenu" aria-hidden="true" hidden>
            <div class="ph-menu__list">
                <a href="{{ url('/ads') }}"><i class="fas fa-bullhorn" aria-hidden="true"></i>Annonces</a>
                <a href="{{ route('providers.index') }}"><i class="fas fa-user-group" aria-hidden="true"></i>Prestataires</a>
                <a href="{{ route('tools.index') }}"><i class="fas fa-toolbox" aria-hidden="true"></i>Prokejem Outils</a>
                <a href="#comment-ca-marche"><i class="fas fa-circle-question" aria-hidden="true"></i>Comment ça marche</a>
                <a href="{{ route('register', ['continue' => 'provider']) }}"><i class="fas fa-toolbox" aria-hidden="true"></i>Devenir prestataire</a>
                <a href="{{ route('guides.index') }}"><i class="fas fa-compass" aria-hidden="true"></i>Conseils</a>
                <a href="{{ route('about') }}"><i class="fas fa-circle-info" aria-hidden="true"></i>Qui sommes-nous ?</a>
                <button type="button" data-site-share-trigger><i class="fas fa-share-nodes" aria-hidden="true"></i>Partager {{ config('app.name', 'Prokejem') }}</button>
                <button type="button" data-pwa-install-trigger><i class="fas fa-download" aria-hidden="true"></i>Installer l'application</button>
            </div>
        </div>
    </div>
</nav>
