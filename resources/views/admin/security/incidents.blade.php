@extends('admin.layouts.app')

@section('title', 'Incidents de sécurité')

@push('page-styles')
<link rel="stylesheet" href="{{ asset('css/admin-incidents.css') }}?v={{ filemtime(public_path('css/admin-incidents.css')) }}">
@endpush

@section('content')
@php
    $levels = [1 => 'Information', 2 => 'Vigilance', 3 => 'Élevé', 4 => 'Critique'];
    $number = static fn ($value) => $report->coverage ? number_format((int) $value, 0, ',', ' ') : '—';
    $cfNumber = static fn ($value) => $edge->total || ($connected && $sync?->succeeded_at && !$delayed && !$sync->error)
        ? number_format((int) $value, 0, ',', ' ') : '—';
    $filters = array_filter(['origine' => $origin, 'etat' => $filter]);
@endphp
<div class="incidents">
    <a class="inc-back" href="{{ route('admin.security-activity', ['journal' => 'technique', 'activity' => 'review']) }}#journal-title">
        <i class="fas fa-arrow-left" aria-hidden="true"></i> Journal technique
    </a>
    <header class="inc-top">
        <h1>Incidents de sécurité</h1>
        <a class="btn btn-outline-primary" href="{{ request()->fullUrl() }}"><i class="fas fa-rotate-right me-1" aria-hidden="true"></i> Actualiser</a>
    </header>
    @if(session('review_message'))
        <p role="status" class="alert alert-success">{{ session('review_message') }}</p>
    @endif
    <h2 class="inc-period">Bilan des 7 derniers jours</h2>
    <div class="inc-origins">
        <section class="inc-origin inc-local" aria-labelledby="inc-local-title">
            <h2 id="inc-local-title"><i class="fas fa-server" aria-hidden="true"></i> Prokejem</h2>
            <p>Requêtes traitées par l’application</p>
            <dl class="inc-metrics">
                <div><dt>Sources signalées</dt><dd>{{ $number($report->sources) }}</dd></div>
                <div><dt>Refus de trafic</dt><dd>{{ $number($report->blocked) }}</dd></div>
            </dl>
            @if($report->latest)<p class="inc-time">Dernier relevé le {{ $format($report->latest + 1) }}</p>@endif
            @if(!$report->coverage)
                <p role="status">En attente du premier relevé automatique.</p>
            @elseif($report->latest < $now - 3)
                <p class="inc-warning">Collecte en retard. Vérifiez le planificateur Railway.</p>
            @endif
            @if($report->coverage && ($report->coverage < 10080 || $report->omitted || $report->partial_minutes))
                <p class="inc-time">Bilan partiel · {{ $number($report->coverage) }} {{ $report->coverage == 1 ? 'minute relevée' : 'minutes relevées' }} sur 10 080.</p>
            @endif
            @if($report->earlier)
                <a class="inc-archive-link" href="{{ $report->alerts->isEmpty() ? route('admin.security-activity.incidents', ['origine' => 'prokejem']) : '' }}#inc-archive">
                    {{ $report->earlier }} {{ $report->earlier === 1 ? 'alerte antérieure' : 'alertes antérieures' }} à la collecte
                    <i class="fas fa-arrow-down" aria-hidden="true"></i>
                </a>
            @endif
        </section>
        @include('admin.security.cloudflare-report')
    </div>
    <p class="inc-time">Heure de Mayotte · Chaque protection compte ses propres événements. Les deux bilans ne s’additionnent pas.</p>
    @if($report->urgent)
        <p class="inc-critical">Prokejem · {{ $report->urgent }} {{ $report->urgent == 1 ? 'source critique' : 'sources critiques' }} à examiner immédiatement.</p>
    @endif
    @error('export')<p role="alert" class="inc-critical">{{ $message }}</p>@enderror
    <details class="inc-report">
        <summary>Bilan détaillé de Prokejem</summary>
        @if(!$report->coverage)
            <p role="status">En attente du premier relevé automatique.</p>
        @else
            <p>Du {{ $format($report->first_minute) }} au {{ $format($report->latest + 1) }} · Heure de Mayotte</p>
            @if($report->coverage < 10080 || $report->omitted || $report->partial_minutes)
                <p class="inc-warning">Bilan partiel · {{ $number($report->coverage) }} {{ $report->coverage == 1 ? 'minute relevée' : 'minutes relevées' }} sur 10 080.
                    @if($report->omitted || $report->partial_minutes) Capacité atteinte sur certaines minutes. Des données peuvent manquer. @endif
                </p>
            @endif
        @endif
        <dl class="inc-metrics">
            @foreach(['sources' => 'Sources signalées', 'blocked' => 'Refus de trafic (429)', 'probes' => 'Accès techniques tentés',
                'escalated' => 'Refus renforcés', 'refusals' => 'Connexions refusées', 'devices' => 'Nouveaux appareils admin',
                'errors' => 'Erreurs serveur (5xx)', 'pending' => 'Sources à examiner'] as $metric => $label)
                <div><dt>{{ $label }}</dt><dd>{{ $number($report->$metric) }}</dd></div>
            @endforeach
        </dl>
        <details>
            <summary>Comment interpréter ces chiffres ?</summary>
            <p>Le bilan se met à jour chaque minute. Il couvre les requêtes traitées par l’application, hors contrôle de santé. Les refus en amont par Cloudflare ou le serveur web n’y figurent pas. Le journal de 48 h conserve ses propres alertes groupées par seuil.</p>
            <p>Une source désigne une adresse réseau pseudonymisée ou un préfixe IPv6. Elle peut être partagée par plusieurs personnes. Les catégories se recoupent. Un refus renforcé fait déjà partie des refus 429.</p>
            <p>Une connexion refusée correspond à des identifiants refusés ou à une tentative limitée par le service de connexion. Un nouvel appareil correspond à un nouveau navigateur enregistré pour l’administrateur principal.</p>
            <p>Le journal conserve les totaux sur 7 jours et jusqu’à 32 fiches par minute. La collecte est limitée à 65 536 réponses par minute.</p>
        </details>
    </details>
    <section id="sources" aria-labelledby="inc-heading">
        <h2 id="inc-heading">Journal des incidents</h2>
        <div class="inc-filters">
        <nav class="inc-tabs" aria-label="Origine des incidents">
            @foreach(['' => 'Ensemble', 'prokejem' => 'Prokejem', 'cloudflare' => 'Cloudflare'] as $key => $label)
                <a href="{{ route('admin.security-activity.incidents', array_filter(['origine' => $key, 'etat' => $filter])) }}#sources"
                   @if(($origin ?? '') === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <nav class="inc-tabs inc-states" aria-label="État des incidents">
            @foreach(['' => 'Tous', 'ouverts' => 'À examiner', 'examines' => 'Examinés'] as $state => $label)
                <a href="{{ route('admin.security-activity.incidents', array_filter(['origine' => $origin, 'etat' => $state])) }}#sources"
                   @if(($filter ?? '') === $state) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        </div>
        <p class="inc-time">Les groupes à examiner sont classés par priorité, puis du plus récent au plus ancien.</p>
        @forelse($incidents as $item)
            @if($item->origin === 'cloudflare')
                @include('admin.security.cloudflare-event')
                @continue
            @endif
            @php
                $level = $item->severity;
                $reason = match (true) {
                    $item->protected_ok > 0 => 'Réponse inattendue sur une adresse protégée',
                    $item->errors > 0 && $item->severity == 4 => 'Erreurs serveur répétées',
                    $item->escalated > 0 => 'Tentatives répétées sur des adresses protégées',
                    $item->probes > 0 => 'Accès à des adresses techniques protégées',
                    $item->auth_limits > 0 => 'Trafic limité sur les pages de connexion',
                    $item->blocked > 0 => 'Volume de requêtes limité',
                    default => 'Erreur serveur',
                };
            @endphp
            <article class="inc-card inc-local">
                <header class="inc-top">
                    <span class="inc-tag"><i class="fas fa-server" aria-hidden="true"></i> Prokejem</span>
                    <span class="inc-level inc-level-{{ $level }}">Pic · {{ $levels[$level] }}</span>
                </header>
                <h3>{{ $reason }}</h3>
                <span class="inc-id">Source {{ strtoupper(substr($item->source, 0, 10)) }}</span>
                <p>Du {{ $format($item->first_seen) }} au {{ $format($item->last_seen) }}</p>
                <dl class="inc-metrics">
                    @foreach(['requests' => 'Requêtes', 'peak' => 'Pic par seconde', 'blocked' => 'Refus 429', 'missing' => 'Pages absentes (404)'] as $metric => $label)
                        <div><dt>{{ $label }}</dt><dd>{{ $number($item->$metric) }}</dd></div>
                    @endforeach
                </dl>
                <p class="inc-action"><strong>À faire</strong> ·
                    @if($level == 4)
                        Contrôlez immédiatement les journaux Railway et les réponses aux heures indiquées.
                    @elseif($level == 3)
                        Comparez les horaires avec les événements Cloudflare et le journal des connexions.
                    @elseif($level == 2)
                        Vérifiez si ces tentatives se répètent ou si un utilisateur légitime est gêné.
                    @else
                        Surveillez une éventuelle répétition. Aucun blocage manuel recommandé.
                    @endif
                </p>
                <details>
                    <summary>Voir les réponses et les mesures prises</summary>
                    <dl class="inc-details">
                        @foreach(['windows' => 'Minutes signalées', 'paths' => 'Chemins distincts au maximum en une minute',
                            'probes' => 'Requêtes techniques protégées', 'global_limits' => 'Refus pour volume global',
                            'auth_limits' => 'Refus du filtre sur l’authentification', 'escalated' => 'Refus renforcés',
                            'ok' => 'Réponses réussies (2xx)', 'protected_ok' => 'Dont adresses techniques protégées',
                            'admin_ok' => 'Dont espace admin', 'errors' => 'Erreurs serveur (5xx)',
                            'logins' => 'Connexions réussies', 'refusals' => 'Connexions refusées'] as $metric => $label)
                            <div><dt>{{ $label }}</dt><dd>{{ $number($item->$metric) }}</dd></div>
                        @endforeach
                    </dl>
                    @if($item->windows > 1)
                        <h3>Dernières minutes signalées</h3>
                        <ol class="inc-history">
                            @foreach($history->get($item->source, []) as $signal)
                                <li>
                                    <strong>{{ $format($signal->first_seen) }} · {{ $levels[$signal->severity] }}</strong>
                                    <span>{{ $number($signal->requests) }} {{ $signal->requests == 1 ? 'requête' : 'requêtes' }} · {{ $number($signal->paths) }} {{ $signal->paths == 1 ? 'chemin' : 'chemins' }} · {{ $number($signal->blocked) }} refus 429</span>
                                    @if($signal->reviewed_at)<span>Examiné le {{ $format($signal->reviewed_at) }}</span>@endif
                                </li>
                            @endforeach
                        </ol>
                    @endif
                    <p>Seules les minutes signalées sont regroupées. Une réponse 2xx ne prouve aucune connexion. Une activité sur le même réseau ne suffit pas à identifier son auteur.</p>
                    @if($item->escalated)
                        <p>Limitation renforcée sur les seules adresses techniques, pendant 2 puis 10 minutes en cas de récidive.</p>
                    @endif
                    <a href="{{ route('admin.security-activity', ['action' => 'login']) }}#journal-title">Vérifier les connexions des dernières 48 h</a>
                </details>
                @include('admin.security.incident-review')
            </article>
        @empty
            @if($report->alerts->isEmpty())
                <p class="inc-card">{{ $origin === 'cloudflare' && !$sync?->succeeded_at && !$edge->total
                    ? 'Aucun relevé Cloudflare disponible. Consultez l’état de la collecte ci-dessus.'
                    : 'Aucun incident pour cette sélection dans les relevés disponibles.' }}</p>
            @endif
        @endforelse
        @if($report->alerts->isNotEmpty())
            <article id="inc-archive" class="inc-card inc-local">
                <header class="inc-top">
                    <span class="inc-tag"><i class="fas fa-server" aria-hidden="true"></i> Prokejem</span>
                    <span class="inc-level inc-level-1">Historique</span>
                </header>
                <h3>Limitations de trafic avant le suivi détaillé</h3>
                <p>Ces alertes indiquent un dépassement de seuil. La source et le nombre exact de requêtes refusées sont inconnus.</p>
                @if($report->earlier > $report->alerts->count())
                    <p class="inc-time">5 dernières alertes sur {{ $report->earlier }}</p>
                @endif
                <ol class="inc-history">
                    @foreach($report->alerts as $alert)
                        <li><strong>{{ $format($alert->occurred_at) }}</strong> · {{ \App\Support\RobotReport::trafficArea($alert->method) }}</li>
                    @endforeach
                </ol>
                <a href="{{ route('admin.security-activity', ['journal' => 'technique', 'activity' => 'review']) }}#service-traffic">Consulter le journal technique des 48 dernières heures</a>
            </article>
        @endif
        {{ $incidents->links() }}
    </section>
</div>
@endsection
