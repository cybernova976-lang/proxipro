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
                    <small>Au moins {{ $alert['limit'] }} tentatives en 10 min · dernier signal le {{ \Carbon\Carbon::createFromTimestamp($alert['time'], 'Indian/Mayotte')->format('d/m à H:i') }} (Mayotte)</small>
                </div>
                <a href="{{ route('admin.security-activity', $query) }}#journal-title">{{ $alert['agent'] ? 'Voir le journal technique' : 'Examiner les tentatives' }} →</a>
            </div>
        @endforeach
        <p>Ces répétitions méritent une vérification. Un problème de connexion peut aussi les expliquer.</p>
    </section>
@endif
