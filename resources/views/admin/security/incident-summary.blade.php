@php
    $number = static fn ($value) => $report->coverage ? number_format((int) $value, 0, ',', ' ') : '—';
    $cfNumber = static fn ($value) => $edge->total || ($connected && $sync?->succeeded_at && !$delayed && !$sync->error)
        ? number_format((int) $value, 0, ',', ' ') : '—';
@endphp
<div class="incidents">
    <h2 class="inc-period">Bilan des 7 derniers jours</h2>
    <div class="inc-origins">
        <section class="inc-origin inc-local" aria-labelledby="inc-local-title">
            <h2 id="inc-local-title"><i class="fas fa-server" aria-hidden="true"></i> Prokejem</h2>
            <p>Ce que le site a détecté après le passage par Cloudflare.</p>
            <dl class="inc-metrics">
                <div><dt>Sources de trafic signalées</dt><dd>{{ $number($report->sources) }}</dd></div>
                <div><dt>Requêtes en excès refusées</dt><dd>{{ $number($report->blocked) }}</dd></div>
            </dl>
            @if($report->latest)<p class="inc-time">Dernier relevé le {{ $format($report->latest + 1) }}</p>@endif
            @if(!$report->coverage)
                <p role="status">En attente du premier relevé automatique.</p>
            @elseif($report->latest < $now - 3)
                <p class="inc-warning">Collecte en retard. Vérifiez le planificateur Railway.</p>
            @endif
            @if($report->coverage && ($report->coverage < 10080 || $report->omitted || $report->partial_minutes))
                <p class="inc-time">Bilan partiel · Suivi depuis le {{ $format($report->first_minute) }}.</p>
            @endif
            @if($report->earlier)
                <a class="inc-archive-link" href="{{ $report->archiveUrl }}">
                    {{ $report->earlier }} {{ $report->earlier === 1 ? 'alerte antérieure' : 'alertes antérieures' }} à la collecte
                    <i class="fas fa-arrow-down" aria-hidden="true"></i>
                </a>
            @endif
            <details>
                <summary>Détail du bilan Prokejem</summary>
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
                    @foreach(['sources' => 'Sources signalées', 'blocked' => 'Refus de trafic (429)', 'probes' => 'Tentatives sur des pages protégées',
                        'escalated' => 'Blocages après récidive', 'refusals' => 'Connexions refusées', 'devices' => 'Nouveaux appareils admin',
                        'errors' => 'Erreurs serveur (5xx)', 'pending' => 'Sources à examiner'] as $metric => $label)
                        <div><dt>{{ $label }}</dt><dd>{{ $number($report->$metric) }}</dd></div>
                    @endforeach
                </dl>
                <details>
                    <summary>Comment interpréter ces chiffres ?</summary>
                    <p>Le bilan se met à jour chaque minute. Il couvre les requêtes traitées par l’application, hors contrôle de santé. Les refus en amont par Cloudflare ou le serveur web n’y figurent pas. Le journal de 48 h conserve ses propres alertes groupées par seuil.</p>
                    <p>Une source désigne une adresse réseau pseudonymisée ou un préfixe IPv6. Elle peut être partagée par plusieurs personnes. Les catégories se recoupent. Les blocages après récidive sont inclus dans les refus de trafic.</p>
                    <p>Une connexion refusée correspond à des identifiants refusés ou à une tentative limitée par le service de connexion. Un nouvel appareil correspond à un nouveau navigateur enregistré pour l’administrateur principal.</p>
                    <p>Le journal conserve les totaux sur 7 jours et jusqu’à 32 fiches par minute. La collecte est limitée à 65 536 réponses par minute.</p>
                </details>
            </details>
        </section>
        @include('admin.security.cloudflare-report')
    </div>
    <p class="inc-time">Heure de Mayotte · Une même visite peut déclencher plusieurs contrôles. Seuls les blocages sont additionnés dans la courbe sur 24 heures.</p>
    @if($report->urgent)
        <p class="inc-critical">Prokejem · {{ $report->urgent }} {{ $report->urgent == 1 ? 'source critique' : 'sources critiques' }} à examiner immédiatement.</p>
    @endif
</div>
