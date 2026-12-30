@extends('admin.layouts.app')

@php
    $title = match (true) {
        !$detail => 'Activité et sécurité',
        $technical => match ($activity) {
            'robots' => 'Passages de robots', 'checks' => 'Vérifications techniques',
            'review' => 'Activité technique à vérifier', default => 'Journal technique',
        },
        $loginBreakdown => 'Connexions réussies',
        ($filters['outcome'] ?? '') === 'failures' => 'Connexions non abouties',
        default => 'Comptes et connexions',
    };
@endphp
@section('title', $title)

@push('page-styles')
<link rel="manifest" href="/manifest.webmanifest">
<link rel="apple-touch-icon" href="/pwa/apple-touch-icon.png">
<link rel="stylesheet" href="{{ asset('css/admin-security.css') }}?v={{ filemtime(public_path('css/admin-security.css')) }}">
@if($incidents)
    <link rel="stylesheet" href="{{ asset('css/admin-incidents.css') }}?v={{ filemtime(public_path('css/admin-incidents.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin-section-tabs.css') }}?v={{ filemtime(public_path('css/admin-section-tabs.css')) }}">
    <script defer src="{{ asset('js/admin-section-tabs.js') }}?v={{ filemtime(public_path('js/admin-section-tabs.js')) }}"></script>
@endif
@endpush

@section('content')
<div @class(['security-monitor', 'admin-tabbed' => $incidents]) @if(!$detail || $distribution) data-presence-url="{{ request()->fullUrl() }}" @endif>
    @if($detail || $account)
        <a class="security-home" href="{{ route('admin.security-activity') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> Activité et sécurité</a>
    @endif
    <header class="security-heading">
        <h1 class="h3 fw-bold mb-0">{{ $title }}</h1>
        <a class="btn btn-outline-primary" aria-label="Actualiser" @if($incidents) data-keep-panel @endif href="{{ request()->fullUrl() }}"><i class="fas fa-rotate-right me-1" aria-hidden="true"></i> <span>Actualiser</span></a>
    </header>
    @if($detail)
        @include('admin.security.activity-journal')
    @elseif($account)
        <div data-security-alerts aria-live="polite">@include('admin.security.alerts')</div>
        @include('admin.security.member-guard')
        <h2 class="security-section-title">Activité des comptes</h2>
        @include('admin.security.account-activity')
    @else
        @php
            $startPanel = match (true) {
                $errors->hasAny(['factor', 'export']) || session('security_delivery_result') || session('factor_message') => 'security-settings',
                session('security_lookup_message') || $errors->has('lookup_email') ||
                    request()->hasAny(['action', 'outcome', 'method', 'page', 'login_page', 'recovery_page', 'guard_page']) => 'comptes',
                request()->hasAny(['origine', 'etat', 'groupe', 'incident_page', 'debut']) || session('review_message') => 'sources',
                default => 'apercu',
            };
        @endphp
        @include('admin.partials.section-tabs', [
            'label' => 'Rubriques de l’activité et de la sécurité',
            'sections' => [
                'apercu' => ['overview', 'Vue d’ensemble', 'Aperçu'],
                'sources' => ['shield', 'Journal des incidents', 'Incidents'],
                'comptes' => ['users', 'Activité des comptes', 'Comptes'],
                'security-settings' => ['settings', 'Paramètres de sécurité', 'Réglages'],
            ],
        ])
        <div class="admin-tab-content">
            <div class="security-tab-panel" id="apercu">
                <nav class="security-summary" aria-label="Présence et activité">
                    <a id="visiteurs" class="security-summary-visitors" href="#guest-title" data-counter>
                        <i class="fas fa-globe" aria-hidden="true"></i>
                        <b data-guest-count>{{ $guestSessions }}</b><span>Visiteurs en ligne</span>
                    </a>
                    <a id="en-ligne" class="security-summary-online" href="#presence-title" data-counter>
                        <i class="fas fa-user-group" aria-hidden="true"></i>
                        <b data-online-count>{{ $onlineProfiles->total() }}</b><span>Membres en ligne</span>
                    </a>
                    @foreach([
                        ['logins', 'connexions-reussies', 'Connexions réussies', 'fa-check-circle', ['action' => 'login', 'outcome' => 'success']],
                        ['attempts', 'connexions-non-abouties', 'Connexions non abouties', 'fa-circle-exclamation', ['action' => 'login', 'outcome' => 'failures']],
                    ] as [$key, $id, $label, $icon, $query])
                        <a id="{{ $id }}" class="security-summary-{{ $key }}" href="{{ route('admin.security-activity.journal', $query) }}" data-counter>
                            <i class="fas {{ $icon }}" aria-hidden="true"></i>
                            <b data-summary-count="{{ $key }}">{{ $summary[$key] }}</b><span>{{ $label }}</span>
                        </a>
                    @endforeach
                    <a id="robots" class="security-summary-robots" data-counter
                       href="{{ route('admin.security-activity.journal', ['journal' => 'technique', 'activity' => 'robots']) }}"
                       title="Un par type de robot détecté par Prokejem sur 60 secondes. Les blocages Cloudflare sont suivis séparément.">
                        <i class="fas fa-robot" aria-hidden="true"></i>
                        <b data-robots-online>{{ $onlineRobots }}</b><span>Robots en ligne</span>
                    </a>
                </nav>
                <p class="security-window-note">Robots détectés par Prokejem sur 60 s, un par type · Connexions sur 48 h · Hors connexions réussies du compte principal ·
                    <a id="controles" data-counter href="{{ route('admin.security-activity.journal', ['journal' => 'technique', 'activity' => 'checks']) }}">
                        <span data-summary-count="checks">{{ $summary['checks'] }}</span> <span data-check-label>{{ $summary['checks'] > 1 ? 'vérifications techniques' : 'vérification technique' }}</span>
                    </a>
                </p>
                <div data-counter-overview>
                    <div class="guard-presence">
                        <span>Membres en ligne</span>
                        <span><b data-guard-count="ordinary">{{ $breakdown['ordinary'] }}</b> sans signal</span>
                        <span><b data-guard-count="isolated">{{ $breakdown['isolated'] }}</b> avec signal isolé</span>
                        <span><b data-guard-count="multiple">{{ $breakdown['multiple'] }}</b> avec indices concordants</span>
                        <a href="#member-guard">Examiner les comptes</a>
                    </div>
                    @include('admin.security.incident-summary', $incidents)
                    <div data-security-alerts aria-live="polite" aria-atomic="true">@include('admin.security.alerts')</div>
                    <a class="security-open-journal" href="#sources">
                        Consulter le journal des incidents <i class="fas fa-arrow-right" aria-hidden="true"></i>
                    </a>
                </div>
                <div class="security-counter-panel" id="counter-panel">
                    <a href="#apercu" class="security-counter-back" hidden><i class="fas fa-arrow-left" aria-hidden="true"></i> Revoir le bilan</a>
                    <section class="security-panel" id="guest-title" aria-labelledby="guest-heading">
                        <div class="guest-heading">
                            <h2 class="h5 fw-bold mb-0" id="guest-heading">Pages consultées en direct</h2>
                            <span class="guest-stamp"><span data-guest-status>Relevé à</span> <time data-guest-time>{{ $visitors['time'] }}</time></span>
                        </div>
                        <p class="text-muted small my-2">Dernière page visible de chaque visiteur non connecté.</p>
                        <div data-guest-pages>@include('admin.security.guest-pages')</div>
                        <details class="guest-help">
                            <summary>Comment sont comptés les visiteurs ?</summary>
                            <p>Chaque session compte une seule fois, même avec plusieurs onglets. Une même personne sur deux appareils peut compter deux fois. Les membres connectés, les robots reconnus et les visiteurs qui désactivent la mesure sont exclus.</p>
                            <p>Le relevé est actualisé toutes les 5 secondes. Sans nouveau signal, la visite expire après 45 secondes. Seul le nom de la page ou de sa rubrique apparaît. Heure de Mayotte.</p>
                        </details>
                    </section>
                    <section class="security-panel" id="presence-title" aria-labelledby="online-title">
                        <h2 class="h5 fw-bold" id="online-title">Membres en ligne</h2>
                        @include('admin.security.presence')
                    </section>
                    <section class="robot-live-info" data-robot-live hidden>
                        <strong>Robots détectés sur les 60 dernières secondes</strong>
                        <p data-robot-names>{{ $activeRobots ? implode(' · ', $activeRobots) : 'Aucun robot détecté par Prokejem.' }}</p>
                        <small>Un par type détecté, même après plusieurs passages. Les requêtes arrêtées par Cloudflare n’arrivent pas sur le site.</small>
                    </section>
                    <section class="security-panel" data-counter-results tabindex="-1" hidden></section>
                </div>
            </div>
            <div class="security-tab-panel" id="sources">
                @include('admin.security.incidents', $incidents)
            </div>
            <div class="security-tab-panel" id="comptes">
                <h2 class="security-section-title">Activité des comptes</h2>
                @include('admin.security.member-guard')
                @include('admin.security.account-activity')
            </div>
            <div class="security-tab-panel" id="security-settings">
                <h2 class="security-section-title">Paramètres de sécurité</h2>
                @error('export')<p role="alert" class="alert alert-danger">{{ $message }} <a href="#inc-import">Revenir à l’import</a></p>@enderror
                @include('admin.security.security-settings')
            </div>
        </div>
    @endif
</div>
@if($incidents)
    <script defer src="{{ asset('js/admin-security-counters.js') }}?v={{ filemtime(public_path('js/admin-security-counters.js')) }}"></script>
@endif
<script src="{{ asset('js/admin-security-presence.js') }}?v={{ filemtime(public_path('js/admin-security-presence.js')) }}" defer></script>
<script src="{{ asset('js/admin-security-lookup.js') }}?v={{ filemtime(public_path('js/admin-security-lookup.js')) }}" defer></script>
@endsection
