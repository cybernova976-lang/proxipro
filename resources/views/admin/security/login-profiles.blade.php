<section class="security-panel mb-4" aria-labelledby="logins-title">
    <h2 class="h5 fw-bold" id="logins-title">Connexions par profil</h2>
    <p class="text-muted small">Connexions réussies des 48 dernières heures · heure de Mayotte
        @if($account)
            · {{ $account->name }} · <a href="{{ route('admin.security-activity') }}#logins-title">Retour au bilan</a>
        @else
            · Hors compte principal
            @if(auth()->user()->isPrincipalAdmin())
                · <a href="{{ route('admin.security-activity', ['account' => auth()->id()]) }}#logins-title">Voir mes connexions</a>
            @endif
        @endif
    </p>
    @if($loginProfiles->isNotEmpty())
        <div class="security-login-grid">
            @foreach($loginProfiles as $profile)
                @php($history = $loginHistory->get($profile->id, collect()))
                <article class="security-login-card">
                    <header class="security-login-header">
                        @include('admin.security.profile', ['profile' => $profile])
                        <strong class="security-login-total">{{ $history->count() }} {{ $history->count() > 1 ? 'connexions' : 'connexion' }}</strong>
                    </header>
                    @include('admin.security.login-table', ['logins' => $history->take(1)])
                    @if($history->count() > 1)
                        <details class="security-history">
                            <summary>{{ $history->count() - 1 }} {{ $history->count() > 2 ? 'connexions précédentes' : 'connexion précédente' }}</summary>
                            @include('admin.security.login-table', ['logins' => $history->skip(1)])
                        </details>
                    @endif
                </article>
            @endforeach
        </div>
    @elseif($loginProfiles->total() === 0)
        <p class="security-empty">{{ $account ? 'Aucune connexion réussie pour ce compte sur cette période.' : 'Aucune connexion réussie associée à un profil sur cette période.' }}</p>
    @else
        <a href="{{ request()->fullUrlWithoutQuery(['login_page']) }}#logins-title">Revenir aux premières connexions</a>
    @endif
    @if($loginProfiles->hasPages())
        {{ $loginProfiles->links('pagination::simple-bootstrap-5') }}
    @endif
</section>
