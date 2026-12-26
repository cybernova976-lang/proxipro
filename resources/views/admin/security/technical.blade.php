<div class="security-tech">
    <h3>Robots et accès directs</h3>
    <p>Les robots sont reconnus d’après le nom qu’ils déclarent. Ce nom seul ne confirme pas leur origine. Les accès directs sans réponse Google sont classés à part.</p>
    <div class="security-agents">
        <a href="{{ route('admin.security-activity', $scope + ['journal' => 'technique']) }}#journal-title" @if(empty($filters['robot'])) aria-current="true" @endif>Tous <b>{{ $byAgent->sum() }}</b></a>
        @foreach($byAgent as $code => $hits)
            <a href="{{ route('admin.security-activity', $scope + ['journal' => 'technique', 'robot' => $code]) }}#journal-title" @if(($filters['robot'] ?? null) === $code) aria-current="true" @endif>
                {{ \App\Support\AutomatedTraffic::LABELS[$code] ?? 'Autre robot' }} <b>{{ $hits }}</b>
            </a>
        @endforeach
    </div>
    <p>Passages regroupés par minute et par zone · heure de Mayotte</p>
    <ol class="security-traces">
        @forelse($technicalEvents as $trace)
            <li>
                <time datetime="{{ \Carbon\Carbon::parse($trace->occurred_at, 'UTC')->toIso8601String() }}">{{ \Carbon\Carbon::parse($trace->occurred_at, 'UTC')->timezone('Indian/Mayotte')->format('d/m/Y · H:i:s') }}</time>
                <div>
                    <strong>{{ \App\Support\AutomatedTraffic::LABELS[$trace->agent_key] ?? 'Autre robot' }}</strong>
                    @if($trace->action === 'exploration')
                        <small>{{ \App\Support\AccountSecurityActivity::VISITS[$trace->method] ?? 'Exploration automatique' }}</small>
                    @elseif($trace->method === 'google' && $trace->outcome === 'expired')
                        <small>Retour Google sans session valide</small>
                    @else
                        <small>{{ \App\Support\AccountSecurityActivity::METHODS[$trace->method] ?? 'Connexion' }} · {{ \App\Support\AccountSecurityActivity::OUTCOMES[$trace->outcome] ?? 'Interrompue' }}</small>
                    @endif
                </div>
                <div>
                    <b>{{ $trace->hit_count }} {{ $trace->hit_count > 1 ? 'passages' : 'passage' }}</b>
                    <small>{{ $trace->action === 'exploration' && in_array($trace->method, ['public_page', 'tools'], true) ? 'Hors audience' : 'Aucune connexion ouverte' }}</small>
                </div>
            </li>
        @empty
            <li>Aucun passage technique enregistré pour cette sélection.</li>
        @endforelse
    </ol>
    @if($technicalEvents->hasPages())
        {{ $technicalEvents->links('pagination::simple-bootstrap-5') }}
    @endif
</div>
