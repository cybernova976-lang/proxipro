<details id="inc-archive" class="inc-card inc-local inc-fold">
    <summary>
        <span class="inc-top">
            <span class="inc-tag"><i class="fas fa-server" aria-hidden="true"></i> Prokejem</span>
            <span class="inc-level inc-level-1">Historique</span>
        </span>
        <span class="inc-title">Limitations de trafic avant le suivi détaillé</span>
        <span class="inc-caption">{{ $report->earlier }} {{ $report->earlier > 1 ? 'alertes' : 'alerte' }} · Dernier signal le {{ $format($group->last_seen) }}</span>
    </summary>
    <p>Ces alertes indiquent un dépassement de seuil. La source et le nombre exact de requêtes refusées sont inconnus.</p>
    @if($report->earlier > $report->alerts->count())
        <p class="inc-time">5 dernières alertes sur {{ $report->earlier }}</p>
    @endif
    <ol class="inc-history">
        @foreach($report->alerts as $alert)
            <li><strong>{{ $format($alert->occurred_at) }}</strong> · {{ \App\Support\RobotReport::trafficArea($alert->method) }}</li>
        @endforeach
    </ol>
    <a href="{{ route('admin.security-activity.journal', ['journal' => 'technique', 'activity' => 'review']) }}#service-traffic">Consulter le journal technique des 48 dernières heures</a>
</details>
