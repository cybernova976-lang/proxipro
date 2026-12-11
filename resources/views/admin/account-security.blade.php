@extends('admin.layouts.app')

@section('title', 'Activité et sécurité')

@push('page-styles')
<link rel="stylesheet" href="{{ asset('css/admin-security.css') }}?v={{ filemtime(public_path('css/admin-security.css')) }}">
@endpush

@section('content')
<div class="security-monitor">
    <header class="security-heading">
        <h1 class="h3 fw-bold mb-0">Activité et sécurité</h1>
        <a class="btn btn-outline-primary" href="{{ request()->fullUrl() }}"><i class="fas fa-rotate-right me-1" aria-hidden="true"></i> Actualiser</a>
    </header>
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
                    <span>{{ $account->name }} · compte n° {{ $account->id }}</span>
                    @if(!$account->trashed() && \App\Support\AdminAccess::allows(auth()->user(), 'admin.users.show'))
                        <a href="{{ route('admin.users.show', $account->id) }}">Voir la fiche utilisateur</a>
                    @endif
                    <a href="{{ route('admin.security-activity', \Illuminate\Support\Arr::only($filters, ['action', 'method'])) }}">Afficher tous les comptes</a>
                </div>
            @endif
        </header>
        @if($summary['logins'] || $summary['attempts'])
            <p class="small text-muted">Sur cette période · {{ $summary['logins'] }} {{ $summary['logins'] > 1 ? 'connexions réussies' : 'connexion réussie' }} ({{ $summary['members'] }} {{ $summary['members'] > 1 ? 'comptes distincts' : 'compte distinct' }}) · {{ $summary['attempts'] }} {{ $summary['attempts'] > 1 ? 'connexions non abouties' : 'connexion non aboutie' }}.</p>
        @endif
        <form class="security-filters mb-3" action="{{ route('admin.security-activity') }}" method="get">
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
            <button type="submit" class="btn btn-primary">Filtrer</button>
        </form>
        <p class="text-muted small">{{ $events->total() }} {{ $events->total() > 1 ? 'événements' : 'événement' }} · du plus récent au plus ancien · heure de Mayotte</p>
        <ol class="security-events">
            @forelse($events as $event)
                <li>
                    <div class="security-event-time">
                        <time datetime="{{ \Carbon\Carbon::parse($event->occurred_at, 'UTC')->toIso8601String() }}">{{ \Carbon\Carbon::parse($event->occurred_at, 'UTC')->timezone('Indian/Mayotte')->format('d/m/Y · H:i:s') }}</time>
                    </div>
                    <div class="security-event-user">
                        @if($event->user_id && $event->name)
                            @if(!$account)
                                <a href="{{ route('admin.security-activity', ['account' => $event->user_id]) }}" title="Consulter le journal de ce compte">{{ $event->name }}</a>
                            @else
                                <strong>{{ $event->name }}</strong>
                            @endif
                            @if($event->attempted_email)
                                <small>E-mail utilisé · <bdi>{{ $event->attempted_email }}</bdi></small>
                            @else
                                <small>{{ $event->email }}</small>
                            @endif
                            @if($event->deleted_at)<small>Compte supprimé</small>@endif
                        @elseif($event->attempted_email)
                            <strong><bdi>{{ $event->attempted_email }}</bdi></strong>
                            <small>E-mail utilisé · Compte non identifié</small>
                        @else
                            <span>Compte non identifié</span>
                            @if($event->action === 'login' && in_array($event->outcome, ['invalid', 'limited'], true))
                                <small>E-mail indisponible</small>
                            @endif
                        @endif
                    </div>
                    <div>
                        <b>{{ \App\Support\AccountSecurityActivity::ACTIONS[$event->action] }}</b>
                        <small>{{ \App\Support\AccountSecurityActivity::METHODS[$event->method] ?? 'Autre' }}</small>
                    </div>
                    <span @class(['security-outcome', 'is-ok' => in_array($event->outcome, ['sent', 'success'], true)])>{{ \App\Support\AccountSecurityActivity::OUTCOMES[$event->outcome] ?? $event->outcome }}</span>
                </li>
            @empty
                <li class="text-muted">Aucun événement pour cette sélection.</li>
            @endforelse
        </ol>
        @if($events->hasPages())
            <div class="mt-3">{{ $events->onEachSide(1)->links('pagination::simple-bootstrap-5') }}</div>
        @endif
    </section>
</div>
<script src="{{ asset('js/admin-security-presence.js') }}?v={{ filemtime(public_path('js/admin-security-presence.js')) }}" defer></script>
@endsection
