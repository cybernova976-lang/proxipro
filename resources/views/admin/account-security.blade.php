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
    <section class="security-panel mb-4" aria-labelledby="presence-title" data-presence-url="{{ route('admin.security-activity') }}">
        <h2 class="h5 fw-bold" id="presence-title">Présence sur la plateforme</h2>
        <p class="text-muted small">Relevé à <span data-checked-at>{{ $now->copy()->timezone('Indian/Mayotte')->format('H:i:s') }}</span> · heure de Mayotte</p>
        <div class="security-metrics">
            <div><strong data-online-count>{{ $online }}</strong><b>Membres en ligne</b><small>Un compte par membre, même avec plusieurs onglets. Signal reçu depuis moins de {{ \App\Services\UserPresence::LEASE_SECONDS }} secondes.</small></div>
            @if($guestSessions !== null)
                <div><strong data-guest-count>{{ $guestSessions }}</strong><b>Sessions sans connexion</b><small>Activité dans les 5 dernières minutes. Un visiteur peut utiliser plusieurs sessions.</small></div>
            @endif
        </div>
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
        <div class="security-metrics security-summary mb-4">
            <div><strong>{{ $summary['logins'] }}</strong><b>Connexions réussies</b><small>{{ $summary['members'] }} {{ $summary['members'] > 1 ? 'comptes distincts' : 'compte distinct' }}</small></div>
            <div><strong>{{ $summary['attempts'] }}</strong><b>Connexions non abouties</b></div>
            <div><strong>{{ $summary['requests'] }}</strong><b>Demandes de réinitialisation</b><small>Renvois inclus</small></div>
            <div><strong>{{ $summary['resets'] }}</strong><b>Mots de passe réinitialisés</b></div>
        </div>
        <form class="security-filters mb-3" action="{{ route('admin.security-activity') }}" method="get">
            @if($account)<input type="hidden" name="account" value="{{ $account->id }}">@endif
            <div>
                <label for="security-action" class="form-label fw-bold">Événement</label>
                <select id="security-action" name="action" class="form-select">
                    <option value="">Tous les événements</option>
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
                            <small>{{ $event->email }}</small>
                            @if($event->deleted_at)<small>Compte supprimé</small>@endif
                        @else
                            <span>Compte non identifié</span>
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
<script src="{{ asset('js/admin-security-presence.js') }}" defer></script>
@endsection
