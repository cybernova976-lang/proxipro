<nav class="ph-top" id="mainNav" aria-label="Navigation principale">
    <div class="ph-wrap">
        <div class="ph-top__bar">
            <a href="{{ url('/') }}" class="ph-logo">
                <x-brand-mark variant="wordmark" :size="36" :decorative="false" class="ph-logo__word" />
                <x-brand-mark :size="32" :decorative="false" class="ph-logo__symbol" />
            </a>
            <div class="ph-nav">
                <a href="{{ url('/ads') }}">Annonces</a>
                <a href="{{ route('feed.professionals') }}">Prestataires</a>
                <a href="#comment-ca-marche">Comment ça marche</a>
                <a href="{{ route('register', ['continue' => 'provider']) }}">Devenir prestataire</a>
            </div>
            <div class="ph-top__auth">
                <a href="{{ route('login') }}" class="ph-btn-out ph-top__login">Connexion</a>
                <a href="{{ route('register') }}" class="ph-btn-out ph-btn-out--soft ph-top__register">Créer un compte</a>
            </div>
            <button type="button" class="ph-burger" id="navBurger" aria-label="Ouvrir le menu" aria-controls="mobileMenu" aria-expanded="false">
                <i class="fas fa-bars" id="burgerIcon" aria-hidden="true"></i>
            </button>
        </div>
        <div class="ph-menu" id="mobileMenu" aria-hidden="true" hidden>
            <div class="ph-menu__list">
                <a href="{{ url('/ads') }}"><i class="fas fa-bullhorn" aria-hidden="true"></i>Annonces</a>
                <a href="{{ route('feed.professionals') }}"><i class="fas fa-user-group" aria-hidden="true"></i>Prestataires</a>
                <a href="#comment-ca-marche"><i class="fas fa-circle-question" aria-hidden="true"></i>Comment ça marche</a>
                <a href="{{ route('register', ['continue' => 'provider']) }}"><i class="fas fa-toolbox" aria-hidden="true"></i>Devenir prestataire</a>
                <a href="{{ route('guides.index') }}"><i class="fas fa-compass" aria-hidden="true"></i>Conseils</a>
                <a href="{{ route('contact.index') }}"><i class="fas fa-envelope" aria-hidden="true"></i>Contact</a>
                <button type="button" data-site-share-trigger><i class="fas fa-share-nodes" aria-hidden="true"></i>Partager {{ config('app.name', 'Prokejem') }}</button>
            </div>
        </div>
    </div>
</nav>
