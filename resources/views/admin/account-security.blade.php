@extends('admin.layouts.app')

@section('title', 'Activité et sécurité')

@push('page-styles')
<link rel="manifest" href="/manifest.webmanifest">
<link rel="apple-touch-icon" href="/pwa/apple-touch-icon.png">
<link rel="stylesheet" href="{{ asset('css/admin-security.css') }}?v={{ filemtime(public_path('css/admin-security.css')) }}">
@endpush

@section('content')
<div class="security-monitor">
    <header class="security-heading">
        <h1 class="h3 fw-bold mb-0">Activité et sécurité</h1>
        <a class="btn btn-outline-primary" href="{{ request()->fullUrl() }}"><i class="fas fa-rotate-right me-1" aria-hidden="true"></i> Actualiser</a>
    </header>
    <div data-security-alerts aria-live="polite" aria-atomic="true">@include('admin.security.alerts')</div>
    @if(!$account)
        <nav class="security-summary" aria-label="Bilan des 48 dernières heures">
            @foreach([
                ['logins', 'Connexions réussies', 'fa-check-circle', ['action' => 'login', 'outcome' => 'success']],
                ['attempts', 'Connexions non abouties', 'fa-circle-exclamation', ['action' => 'login', 'outcome' => 'failures']],
                ['robots', 'Passages de robots', 'fa-robot', ['journal' => 'technique', 'activity' => 'robots']],
            ] as [$key, $label, $icon, $query])
                <a class="security-summary-{{ $key }}" href="{{ route('admin.security-activity', $query) }}#journal-title">
                    <i class="fas {{ $icon }}" aria-hidden="true"></i>
                    <b @if($key === 'robots') data-robot-count="robots" @endif>{{ $summary[$key] }}</b><span>{{ $label }}</span>
                </a>
            @endforeach
        </nav>
        <p class="security-window-note">48 dernières heures · Les connexions réussies du compte principal sont exclues du bilan. Les refus restent surveillés.
            <a href="{{ route('admin.security-activity', ['journal' => 'technique', 'activity' => 'checks']) }}#journal-title">
                <span data-robot-count="checks">{{ $summary['checks'] }}</span> <span data-check-label>{{ $summary['checks'] > 1 ? 'vérifications techniques' : 'vérification technique' }}</span>
            </a>
        </p>
    @endif
    @if($delivery)
        <section class="security-panel mb-3">
            @php
                $ownerFactor = \App\Services\PrincipalFactor::state(auth()->user());
            @endphp
            @include('principal.toggle', ['enabled' => $ownerFactor->secret !== null, 'smart' => (bool) $ownerFactor->smart])
            @if($ownerFactor->secret)
                <a class="btn btn-primary" href="{{ route('principal.devices') }}#cles">Empreinte et clés d’accès</a>
            @endif
            <a class="btn btn-outline-primary" href="{{ route('principal.devices') }}">Gérer mes appareils et sessions</a>
        </section>
        @include('admin.security.push')
        @include('admin.security.notifications')
    @endif
    <section class="security-panel security-visibility mb-4" aria-label="Visibilité de mon profil administrateur">
        @include('settings.partials.admin-visibility', ['user' => auth()->user()])
    </section>
    <section class="security-panel mb-4" aria-labelledby="presence-title" data-presence-url="{{ request()->fullUrl() }}">
        <h2 class="h5 fw-bold" id="presence-title">Membres en ligne <span class="security-online-total" data-online-count @if(!$onlineProfiles->total()) hidden @endif>{{ $onlineProfiles->total() }}</span></h2>
        <p class="text-muted small">Relevé à <span data-checked-at>{{ $now->copy()->timezone('Indian/Mayotte')->format('H:i:s') }}</span> · heure de Mayotte</p>
        <div data-online-profiles>@include('admin.security.online-profiles')</div>
        @if($guestSessions !== null)
            <p class="small text-muted mt-3 mb-0" data-guest-activity @if(!$guestSessions) hidden @endif>
                <b data-guest-count>{{ $guestSessions }}</b> <span data-guest-label>{{ $guestSessions > 1 ? 'sessions sans connexion' : 'session sans connexion' }}</span> dans les 5 dernières minutes.
            </p>
        @endif
    </section>
    @include('admin.security.login-profiles')
    <section class="security-panel mb-4" aria-labelledby="recovery-title">
        <h2 class="h5 fw-bold" id="recovery-title">Réinitialisations de mot de passe par compte</h2>
        <p class="text-muted small">48 dernières heures · heure de Mayotte @if($account) · {{ $account->name }} @endif</p>
        @forelse($recoveries as $recovery)
            <article class="security-recovery">
                <header class="security-recovery-heading">
                    @if($recovery->id)
                        @include('admin.security.profile', ['profile' => $recovery])
                    @else
                        <strong>Tentatives sans compte identifié</strong>
                    @endif
                    <small>Dernière activité le <time datetime="{{ \Carbon\Carbon::parse($recovery->latest_at, 'UTC')->toIso8601String() }}">{{ \Carbon\Carbon::parse($recovery->latest_at, 'UTC')->timezone('Indian/Mayotte')->format('d/m/Y à H:i') }}</time></small>
                </header>
                <dl class="security-steps">
                    @if($recovery->requests)
                        <div>
                            <dt>Demandes de réinitialisation</dt>
                            <dd><b>{{ $recovery->requests }} {{ $recovery->requests > 1 ? 'tentatives' : 'tentative' }}</b>
                                <small>{{ collect([$recovery->email_requests ? $recovery->email_requests.' par e-mail' : null, $recovery->sms_requests ? $recovery->sms_requests.' par SMS' : null])->filter()->implode(' · ') }} · renvois inclus</small>
                            </dd>
                        </div>
                    @endif
                    @if($recovery->code_checks)
                        <div><dt>Vérification du code SMS</dt><dd><b>{{ $recovery->code_checks }} {{ $recovery->code_checks > 1 ? 'essais' : 'essai' }}</b>
                            <small>{{ $recovery->valid_codes ? $recovery->valid_codes.' '.($recovery->valid_codes > 1 ? 'codes acceptés' : 'code accepté') : 'Aucun code accepté' }}</small></dd></div>
                    @endif
                    @if($recovery->submissions)
                        <div><dt>Nouveau mot de passe</dt><dd><b>{{ $recovery->submissions }} {{ $recovery->submissions > 1 ? 'tentatives' : 'tentative' }}</b>
                            <small>{{ $recovery->completions ? $recovery->completions.' '.($recovery->completions > 1 ? 'changements effectués' : 'changement effectué') : 'Aucun changement effectué' }}</small></dd></div>
                    @endif
                </dl>
                @if($recovery->id)
                    <a class="security-history-link" href="{{ route('admin.security-activity', ['account' => $recovery->id, 'action' => 'recovery']) }}#journal-title">Voir le détail des tentatives</a>
                @endif
            </article>
        @empty
            @if($recoveries->total() === 0)
                <p class="security-empty">Aucune tentative de réinitialisation enregistrée dans les dernières 48 heures{{ $account ? ' pour ce compte' : '' }}.</p>
            @else
                <a href="{{ request()->fullUrlWithoutQuery(['recovery_page']) }}#recovery-title">Revenir aux premières tentatives</a>
            @endif
        @endforelse
        @if($recoveries->hasPages())
            {{ $recoveries->links('pagination::simple-bootstrap-5') }}
        @endif
    </section>
    <section class="security-panel" aria-labelledby="journal-title">
        <header class="mb-3">
            <h2 class="h5 fw-bold mb-1" id="journal-title">Journal des 48 dernières heures</h2>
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
        <nav class="security-journals" aria-label="Choisir le journal">
            <a href="{{ route('admin.security-activity', $scope) }}#journal-title" @if(!$technical) aria-current="page" @endif>
                <i class="fas fa-user" aria-hidden="true"></i> Comptes et connexions
            </a>
            <a href="{{ route('admin.security-activity', $scope + ['journal' => 'technique']) }}#journal-title" @if($technical) aria-current="page" @endif>
                <i class="fas fa-robot" aria-hidden="true"></i> Journal technique <span data-robot-count="all">{{ $byAgent->sum() }}</span>
            </a>
        </nav>
        @if($technical)
            @include('admin.security.technical')
        @else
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
        @if($summary['logins'] || $summary['attempts'] || $summary['cancelled'] || $summary['pending'])
            <p class="small text-muted">Sur cette période · {{ $summary['logins'] }} {{ $summary['logins'] > 1 ? 'connexions réussies' : 'connexion réussie' }} ({{ $summary['members'] }} {{ $summary['members'] > 1 ? 'comptes distincts' : 'compte distinct' }}) · {{ $summary['attempts'] }} {{ $summary['attempts'] > 1 ? 'connexions non abouties' : 'connexion non aboutie' }}.</p>
            @if($summary['cancelled'] || $summary['pending'])
                <p class="small text-muted">Comptées séparément · {{ $summary['cancelled'] }} {{ $summary['cancelled'] > 1 ? 'autorisations Google annulées ou refusées' : 'autorisation Google annulée ou refusée' }} · {{ $summary['pending'] }} {{ $summary['pending'] > 1 ? 'demandes de vérification' : 'demande de vérification' }}.</p>
            @endif
        @endif
        <form class="security-filters mb-3" action="{{ route('admin.security-activity') }}#journal-title" method="get">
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
        <p class="text-muted small">{{ $eventCount }} {{ $eventCount > 1 ? 'événements' : 'événement' }} · dernier événement par personne · heure de Mayotte
            @if(!$account)
                · {{ $loginBreakdown ? 'Hors compte principal' : 'Journal de sécurité, compte principal inclus' }}
            @endif
        </p>
        <ol class="security-events">
            @forelse($events as $group)
                <li>
                    @include('admin.security.event', ['event' => $group->first()])
                    @if($group->count() > 1)
                        <details class="security-history">
                            <summary>{{ $group->count() - 1 }} {{ $group->count() > 2 ? 'événements précédents' : 'événement précédent' }}</summary>
                            <div class="security-history-rows">
                                @foreach($group->skip(1) as $previous)
                                    @include('admin.security.event', ['event' => $previous, 'earlier' => true])
                                @endforeach
                            </div>
                        </details>
                    @endif
                </li>
            @empty
                <li class="text-muted">Aucun événement pour cette sélection.</li>
            @endforelse
        </ol>
        @if($events->hasPages())
            <div class="mt-3">{{ $events->onEachSide(1)->links('pagination::simple-bootstrap-5') }}</div>
        @endif
        @endif
    </section>
</div>
<script src="{{ asset('js/admin-security-presence.js') }}?v={{ filemtime(public_path('js/admin-security-presence.js')) }}" defer></script>
<script src="{{ asset('js/admin-security-lookup.js') }}?v={{ filemtime(public_path('js/admin-security-lookup.js')) }}" defer></script>
@endsection
