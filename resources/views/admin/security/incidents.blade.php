@extends('admin.layouts.app')

@section('title', 'Incidents de sécurité')

@push('page-styles')
<link rel="stylesheet" href="{{ asset('css/admin-incidents.css') }}?v={{ filemtime(public_path('css/admin-incidents.css')) }}">
@endpush

@section('content')
@php
    $levels = [1 => 'Information', 2 => 'Vigilance', 3 => 'Élevé', 4 => 'Critique'];
    $number = static fn ($value) => $report->coverage ? number_format((int) $value, 0, ',', ' ') : '—';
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
    <section class="inc-report" aria-labelledby="inc-week">
        <h2 id="inc-week">Bilan des 7 derniers jours</h2>
        @if(!$report->coverage)
            <p role="status">En attente du premier relevé automatique.</p>
        @else
            <p>Du {{ $format($report->first_minute) }} au {{ $format($report->latest + 1) }} · Heure de Mayotte</p>
            @if($report->latest < $now - 3)
                <p class="inc-warning">Collecte en retard. Vérifiez le planificateur Railway.</p>
            @endif
            @if($report->coverage < 10080 || $report->omitted || $report->partial_minutes)
                <p class="inc-warning">Bilan partiel · {{ $number($report->coverage) }} minutes relevées sur 10 080.
                    @if($report->omitted || $report->partial_minutes) Capacité atteinte sur certaines minutes. Des données peuvent manquer. @endif
                </p>
            @endif
        @endif
        @if($report->earlier)
            <p><a href="{{ route('admin.security-activity', ['journal' => 'technique', 'activity' => 'review']) }}#service-traffic">
                {{ $report->earlier }} {{ $report->earlier === 1 ? 'alerte antérieure' : 'alertes antérieures' }} à la collecte
            </a> · Les anciens relevés ne permettent pas d’identifier les sources.</p>
        @endif
        <dl class="inc-metrics">
            @foreach(['sources' => 'Sources signalées', 'blocked' => 'Refus de trafic (429)', 'probes' => 'Accès techniques tentés',
                'escalated' => 'Refus renforcés', 'refusals' => 'Connexions refusées', 'devices' => 'Nouveaux appareils admin',
                'errors' => 'Erreurs serveur (5xx)', 'pending' => 'Sources à examiner'] as $metric => $label)
                <div><dt>{{ $label }}</dt><dd>{{ $number($report->$metric) }}</dd></div>
            @endforeach
        </dl>
        @if($report->urgent)
            <p class="inc-critical">Priorité immédiate · {{ $report->urgent }} {{ $report->urgent == 1 ? 'source critique' : 'sources critiques' }} à examiner. Vérifiez les réponses et la disponibilité du site.</p>
        @endif
        <details>
            <summary>Comment interpréter ces chiffres ?</summary>
            <p>Le bilan se met à jour chaque minute. Il couvre les requêtes traitées par l’application, hors contrôle de santé. Les refus en amont par Cloudflare ou le serveur web n’y figurent pas. Le journal de 48 h conserve ses propres alertes groupées par seuil.</p>
            <p>Une source désigne une adresse réseau pseudonymisée ou un préfixe IPv6. Elle peut être partagée par plusieurs personnes. Les catégories se recoupent. Un refus renforcé fait déjà partie des refus 429.</p>
            <p>Une connexion refusée correspond à des identifiants refusés ou à une tentative limitée par le service de connexion. Un nouvel appareil correspond à un nouveau navigateur enregistré pour l’administrateur principal.</p>
            <p>Le journal conserve les totaux sur 7 jours et jusqu’à 32 fiches par minute. La collecte est limitée à 65 536 réponses par minute.</p>
        </details>
    </section>
    <section id="sources" aria-labelledby="inc-heading">
        <h2 id="inc-heading">Incidents par source</h2>
        <nav class="inc-tabs" aria-label="État des incidents">
            @foreach(['' => 'Tous', 'ouverts' => 'À examiner', 'examines' => 'Examinés'] as $state => $label)
                <a href="{{ route('admin.security-activity.incidents', $state ? ['etat' => $state] : []) }}#sources"
                   @if(($filter ?? '') === $state) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        @forelse($incidents as $item)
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
            <article class="inc-card">
                <header class="inc-top">
                    <span class="inc-id">Source {{ strtoupper(substr($item->source, 0, 10)) }}</span>
                    <span class="inc-level inc-level-{{ $level }}">Pic · {{ $levels[$level] }}</span>
                </header>
                <h3>{{ $reason }}</h3>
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
                <footer class="inc-top">
                    @if($item->pending)
                        <strong>{{ $item->pending == $item->windows ? 'À examiner' : 'Nouvelle activité à examiner' }}</strong>
                        @if(auth()->user()->isPrincipalAdmin())
                            <form method="post" action="{{ route('admin.security-activity.review', $item->ticket) }}">
                                @csrf
                                <button class="btn btn-primary" type="submit">Marquer comme examiné</button>
                            </form>
                        @endif
                    @else
                        <strong>Examiné le {{ $format($item->reviewed_at) }}</strong>
                    @endif
                </footer>
            </article>
        @empty
            <p class="inc-card">{{ $report->coverage ? 'Aucun incident pour cette sélection sur la période observée.' : 'La collecte débute à la mise en service. Les alertes antérieures restent dans le journal technique.' }}</p>
        @endforelse
        {{ $incidents->links() }}
    </section>
</div>
@endsection
