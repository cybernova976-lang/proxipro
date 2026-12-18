{{-- Mêmes destinations en colonne sur ordinateur et en ligne sur téléphone. --}}
<nav class="pk-rcard pk-personal" aria-labelledby="pkPersonalTitle">
    <h2 id="pkPersonalTitle">Accès rapides</h2>
    <div class="pk-shortcuts">
        <a href="{{ route('pro.opportunities') }}" aria-label="Mes propositions et missions">
            <i class="fas fa-briefcase" aria-hidden="true"></i>
            <span class="pk-personal__long">Mes propositions et missions</span>
            <span class="pk-personal__short">Missions</span>
            <i class="fas fa-chevron-right pk-shortcuts__arrow" aria-hidden="true"></i>
        </a>
        <a href="{{ route('messages.index') }}">
            <i class="far fa-comments" aria-hidden="true"></i>
            <span>Messages</span>
            @if(($pkUnreadMessages ?? 0) > 0)
                <span class="n">{{ $pkUnreadMessages }}<span class="pk-sr"> non lu{{ $pkUnreadMessages > 1 ? 's' : '' }}</span></span>
            @endif
            <i class="fas fa-chevron-right pk-shortcuts__arrow" aria-hidden="true"></i>
        </a>
        <a href="{{ route('saved-ads.index') }}">
            <i class="far fa-bookmark" aria-hidden="true"></i>
            <span>Favoris</span>
            <i class="fas fa-chevron-right pk-shortcuts__arrow" aria-hidden="true"></i>
        </a>
        <a href="{{ route('pro.dashboard') }}">
            <i class="fas fa-chart-line" aria-hidden="true"></i>
            <span class="pk-personal__long">Mon espace Pro<small>Clients, devis et factures</small></span>
            <span class="pk-personal__short">Espace Pro</span>
            <i class="fas fa-chevron-right pk-shortcuts__arrow" aria-hidden="true"></i>
        </a>
    </div>
</nav>
