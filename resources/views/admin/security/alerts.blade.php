@if($alerts)
    <section class="security-alerts" aria-labelledby="security-alerts-title">
        <h2 id="security-alerts-title"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> À vérifier sur les 48 dernières heures</h2>
        @foreach($alerts as $type => $alert)
            @php
                $query = $alert['agent'] ? ['journal' => 'technique', 'robot' => $alert['agent']]
                    : ['action' => $alert['action'], 'method' => $alert['method'], 'outcome' => $alert['action'] === 'login' ? 'failures' : null];
                $query['account'] = $alert['account'];
            @endphp
            <div class="security-alert-line">
                <div>
                    <strong>{{ $alert['title'] }}</strong>
                    <small>
                        @if($type === \App\Support\RobotSurge::KIND)
                            {{ $alert['hits'] }} passages en {{ $alert['minutes'] }} min · seuil de {{ $alert['limit'] }}
                        @else
                            Au moins {{ $alert['limit'] }} tentatives en 10 min
                        @endif
                        · dernier signal le {{ \Carbon\Carbon::createFromTimestamp($alert['time'], 'Indian/Mayotte')->format('d/m à H:i') }} (Mayotte)
                    </small>
                </div>
                @if($type === \App\Support\RobotSurge::KIND)
                    <a href="{{ route('admin.security-activity', $query) }}#service-other">Voir les passages →</a>
                @else
                    <a href="{{ route('admin.security-activity', $query) }}#journal-title">{{ $alert['agent'] ? 'Voir le journal technique' : 'Examiner les tentatives' }} →</a>
                @endif
            </div>
        @endforeach
        <p>Ces répétitions méritent une vérification. Elles peuvent aussi avoir une cause légitime.</p>
    </section>
@endif
