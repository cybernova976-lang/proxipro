<section class="security-panel" aria-labelledby="journal-title">
    <header class="mb-3">
        <h2 class="h5 fw-bold mb-1" id="journal-title">{{ $detail ? '48 dernières heures' : 'Journal des 48 dernières heures' }}</h2>
        @if($account)
            <div class="security-account-filter">
                <span>{{ $account->name }} · compte n° {{ $account->id }}<small>{{ $account->email }}</small></span>
                @if(!$account->trashed() && \App\Support\AdminAccess::allows(auth()->user(), 'admin.users.show'))
                    <a href="{{ route('admin.users.show', $account->id) }}">Voir la fiche utilisateur</a>
                @endif
                <a href="{{ route('admin.security-activity', \Illuminate\Support\Arr::only($filters, ['action', 'method'])) }}#journal-title">Afficher tous les comptes</a>
            </div>
        @endif
    </header>
    @php
        $scope = $account ? ['account' => $account->id] : [];
    @endphp
    @if($technical)
        @include('admin.security.technical')
    @else
    <details class="security-tools" @if(!$detail || $errors->has('lookup_email') || session('security_lookup_message')) open @endif>
        <summary>Rechercher un compte ou filtrer le journal</summary>
    <div class="security-lookup mb-3" id="security-lookup">
        <form action="{{ route('admin.security-activity.lookup') }}" method="post" id="security-email-search" autocomplete="off">
            @csrf
            <label for="security-email" class="form-label fw-bold">Retrouver un compte par e-mail</label>
            <div class="security-lookup-bar">
                <input type="email" name="lookup_email" id="security-email" class="form-control" placeholder="Adresse e-mail complète"
                       maxlength="254" autocapitalize="none" spellcheck="false" required aria-controls="security-lookup-result">
                <button class="btn btn-primary" type="submit"><i class="fas fa-search me-1" aria-hidden="true"></i> Rechercher</button>
            </div>
        </form>
        <form action="{{ route('admin.security-activity.lookup') }}" method="post" id="security-quick-lookup" hidden>@csrf</form>
        <div id="security-lookup-result" role="status" aria-live="polite" aria-atomic="true" tabindex="-1">
            <div data-lookup-message>{{ $errors->first('lookup_email') ?: session('security_lookup_message') }}</div>
            <div class="security-lookup-member" data-lookup-member hidden>
                <div><strong data-lookup-name></strong><small><bdi data-lookup-email></bdi></small></div>
                <div class="security-lookup-links">
                    <a data-lookup-profile class="btn btn-outline-primary" hidden>Voir la fiche</a>
                    <a data-lookup-journal class="btn btn-outline-primary">Voir le journal</a>
                </div>
            </div>
        </div>
    </div>
    <form class="security-filters mb-3" action="{{ route('admin.security-activity.journal') }}#journal-title" method="get">
        @if($account)<input type="hidden" name="account" value="{{ $account->id }}">@endif
        <div>
            <label for="security-action" class="form-label fw-bold">Événement</label>
            <select id="security-action" name="action" class="form-select">
                <option value="">Tous les événements</option>
                <option value="recovery" @selected(($filters['action'] ?? '') === 'recovery')>Réinitialisation · toutes les étapes</option>
                @foreach(\App\Support\AccountSecurityActivity::ACTIONS as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['action'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="security-method" class="form-label fw-bold">Mode</label>
            <select id="security-method" name="method" class="form-select">
                <option value="">Tous les modes</option>
                @foreach(\App\Support\AccountSecurityActivity::METHODS as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['method'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="security-outcome" class="form-label fw-bold">Résultat</label>
            <select id="security-outcome" name="outcome" class="form-select">
                <option value="">Tous les résultats</option>
                <option value="failures" @selected(($filters['outcome'] ?? '') === 'failures')>Connexions non abouties</option>
                @foreach(\App\Support\AccountSecurityActivity::OUTCOMES as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['outcome'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Filtrer</button>
    </form>
    </details>
    @if(!$detail)
    @if($summary['logins'] || $summary['attempts'] || $summary['cancelled'] || $summary['pending'])
        <p class="small text-muted">Sur cette période · {{ $summary['logins'] }} {{ $summary['logins'] > 1 ? 'connexions réussies' : 'connexion réussie' }} ({{ $summary['members'] }} {{ $summary['members'] > 1 ? 'comptes distincts' : 'compte distinct' }}) · {{ $summary['attempts'] }} {{ $summary['attempts'] > 1 ? 'connexions non abouties' : 'connexion non aboutie' }}.</p>
        @if($summary['cancelled'] || $summary['pending'])
            <p class="small text-muted">Comptées séparément · {{ $summary['cancelled'] }} {{ $summary['cancelled'] > 1 ? 'autorisations Google annulées ou refusées' : 'autorisation Google annulée ou refusée' }} · {{ $summary['pending'] }} {{ $summary['pending'] > 1 ? 'demandes de vérification' : 'demande de vérification' }}.</p>
        @endif
    @endif
    @endif
    @include('admin.security.account-events')
    @endif
</section>
