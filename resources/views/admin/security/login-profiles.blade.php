<section class="security-panel mb-4" aria-labelledby="logins-title">
    <h2 class="h5 fw-bold" id="logins-title">Connexions par profil</h2>
    <p class="text-muted small">Connexions réussies des 48 dernières heures · heure de Mayotte @if($account) · {{ $account->name }} @endif</p>
    @if($loginProfiles->isNotEmpty())
        <div class="security-login-grid">
            @foreach($loginProfiles as $profile)
                @php($history = $loginHistory->get($profile->id, collect()))
                <article class="security-login-card">
                    <header class="security-login-header">
                        @include('admin.security.profile', ['profile' => $profile])
                        <strong class="security-login-total">{{ $history->count() }} {{ $history->count() > 1 ? 'connexions' : 'connexion' }}</strong>
                    </header>
                    @if($history->count() > 10)
                        <small class="mb-1">Faites défiler la liste pour consulter les {{ $history->count() }} connexions.</small>
                    @endif
                    <div class="security-login-list" @if($history->count() > 10) tabindex="0" role="region" aria-label="Historique des connexions de {{ $profile->name }}" @endif>
                        <table data-no-stack>
                            <caption class="visually-hidden">Connexions réussies de {{ $profile->name }}, de la plus récente à la plus ancienne</caption>
                            <thead><tr><th scope="col">Date et heure</th><th scope="col">Moyen de connexion</th></tr></thead>
                            <tbody>
                                @foreach($history as $login)
                                    @php($time = \Carbon\CarbonImmutable::parse($login->occurred_at, 'UTC')->timezone('Indian/Mayotte'))
                                    <tr>
                                        <td><time datetime="{{ $time->toIso8601String() }}"><span>{{ $time->format('d/m/Y') }}</span> <span>{{ $time->format('H:i:s') }}</span></time></td>
                                        <td>{{ \App\Support\AccountSecurityActivity::METHODS[$login->method] ?? 'Moyen non renseigné' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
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
