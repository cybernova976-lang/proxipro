@php
    $base = $scope + ['journal' => 'technique'];
    $selected = $filters['robot'] ?? null;
@endphp
<div class="security-tech">
    <div class="robot-heading">
        <h3>Activité automatisée du site</h3>
        <details>
            <summary>Comment lire ce journal ?</summary>
            <p>Un passage correspond à une requête détectée. Un même service peut revenir plusieurs fois. Afficher la page de connexion ne donne accès à aucun compte.</p>
            <p>Une origine vérifiée correspond au réseau publié par le service. Un nom seul peut être imité. En cas d’écart, vérifiez l’activité avant de conclure à un abus.</p>
            <p>Les vérifications de Prokejem portent un justificatif à usage unique. Les autres contrôles techniques sont indiqués séparément. La rubrique « À vérifier » regroupe aussi les incidents déjà comptés dans les autres catégories.</p>
        </details>
    </div>
    <nav class="robot-groups" aria-label="Filtrer les passages par activité">
        @foreach(['' => 'Tout', 'robots' => 'Robots', 'checks' => 'Contrôles', 'review' => 'À vérifier'] as $group => $label)
            <a href="{{ route('admin.security-activity', $base + ($group ? ['activity' => $group] : [])) }}#journal-title"
               @if(!$selected && ($activity ?? '') === $group) aria-current="page" @endif>
                {{ $label }} <b>{{ $activityCounts[$group] ?? $byAgent->sum() }}</b>
            </a>
        @endforeach
    </nav>
    <div class="robot-toolbar">
        <div>{{ $technicalEvents->total() }} {{ $technicalEvents->total() > 1 ? 'lignes' : 'ligne' }} · Heure de Mayotte</div>
        <details class="robot-filter">
            <summary><i class="fas fa-filter" aria-hidden="true"></i> {{ $selected ? \App\Support\AutomatedTraffic::LABELS[$selected] : 'Filtrer par service' }}</summary>
            <div class="security-agents">
                <a href="{{ route('admin.security-activity', $base) }}#journal-title">Tout afficher</a>
                @foreach($byAgent as $code => $hits)
                    <a href="{{ route('admin.security-activity', $base + ['robot' => $code]) }}#journal-title" @if($selected === $code) aria-current="page" @endif>
                        {{ \App\Support\AutomatedTraffic::LABELS[$code] ?? 'Robot non identifié' }} <b>{{ $hits }}</b>
                    </a>
                @endforeach
            </div>
        </details>
    </div>
    <ol class="security-traces">
        @forelse($technicalEvents as $trace)
            @php
                $item = \App\Support\RobotReport::describe($trace);
                $time = \Carbon\Carbon::parse($trace->occurred_at, 'UTC')->timezone('Indian/Mayotte');
            @endphp
            <li class="trace-{{ $item['risk'] }}">
                <div class="trace-heading">
                    <i aria-hidden="true" class="fas fa-{{ $item['symbol'] }}"></i>
                    <div>
                        <strong>{{ $item['name'] }}</strong>
                        <time datetime="{{ $time->toIso8601String() }}">{{ $time->format('d/m · H:i:s') }}</time>
                    </div>
                    <span class="trace-level">{{ $item['level'] }}</span>
                </div>
                <div class="trace-content">
                    <div class="trace-route">
                        <b>{{ $item['page'] }}</b>
                        @if($trace->public_path)<small>{{ $trace->public_path }}</small>@endif
                    </div>
                    <div>{{ $item['activity'] }}</div>
                </div>
                <div class="trace-footer">
                    <span class="trace-origin origin-{{ $trace->origin_state }}">
                        <i aria-hidden="true" class="fas fa-{{ in_array($trace->origin_state, ['verified', 'internal'], true) ? 'circle-check' : 'circle-info' }}"></i>
                        {{ $item['source'] }}
                    </span>
                    <span>{{ $item['result'] }}</span>
                    <b>{{ $trace->hit_count }} {{ $trace->action === 'traffic_limit' ? 'incident' : ($trace->hit_count > 1 ? 'passages' : 'passage') }}</b>
                </div>
            </li>
        @empty
            <li class="trace-empty">{{ $activity === 'review' ? 'Aucun incident à vérifier sur la période.' : 'Aucun passage enregistré pour cette sélection.' }}</li>
        @endforelse
    </ol>
    <p>Les consultations identiques d’une même minute sont regroupées. Les anciens relevés n’indiquent pas toujours la page ni l’origine.</p>
    @if($technicalEvents->hasPages())
        {{ $technicalEvents->links('pagination::simple-bootstrap-5') }}
    @endif
</div>
