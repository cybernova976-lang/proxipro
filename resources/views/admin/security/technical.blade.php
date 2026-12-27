@php
    $base = $scope + ['journal' => 'technique'];
    $selected = $filters['robot'] ?? null;
@endphp
<div class="security-tech">
    <div class="robot-heading">
        <h3>Activité automatisée du site</h3>
        <details>
            <summary>Comment lire ce journal ?</summary>
            <p>Chaque fiche regroupe les passages d’un même service sur 48 heures. Le plus récent apparaît en premier. Dépliez l’historique pour voir les autres pages consultées.</p>
            <p>Un passage correspond à une requête détectée. Les passages identiques d’une même minute sont comptés ensemble. Afficher la page de connexion ne donne accès à aucun compte.</p>
            <p>Une origine vérifiée correspond au réseau publié par le service. Un nom seul peut être imité. En cas d’écart, vérifiez l’activité avant de conclure à un abus.</p>
            <p>Les vérifications de Prokejem portent un justificatif à usage unique. Les autres contrôles techniques sont indiqués séparément. La rubrique « À vérifier » regroupe aussi les incidents déjà comptés dans les autres catégories.</p>
        </details>
    </div>
    <nav class="robot-groups" aria-label="Filtrer les passages par activité">
        @foreach(['' => 'Tout', 'robots' => 'Robots', 'checks' => 'Contrôles', 'review' => 'À vérifier'] as $group => $label)
            <a href="{{ route('admin.security-activity', $base + ($group ? ['activity' => $group] : [])) }}#journal-title"
               @if((!$selected || $activity) && ($activity ?? '') === $group) aria-current="page" @endif>
                {{ $label }} <b>{{ $activityCounts[$group] ?? $byAgent->sum() }}</b>
            </a>
        @endforeach
    </nav>
    <div class="robot-toolbar">
        <div>{{ $technicalEvents->total() }} {{ $technicalEvents->total() > 1 ? 'groupes' : 'groupe' }} · Heure de Mayotte</div>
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
        @forelse($technicalEvents as $group)
            @continue(!$group->latest)
            @php
                $latest = \App\Support\RobotReport::describe($group->latest);
                $incident = $group->agent_key === 'traffic';
                $earlier = $group->hits - $group->latest->hit_count;
                $unit = $incident ? 'incident' : 'passage';
            @endphp
            <li class="trace-group {{ $group->flagged ? 'has-review' : '' }}" id="service-{{ $group->agent_key }}">
                <header class="trace-heading">
                    <i aria-hidden="true" class="fas fa-{{ $latest['symbol'] }}"></i>
                    <h4>{{ $latest['name'] }}</h4>
                    <span class="trace-totals">
                        <strong>{{ $group->hits }} {{ $unit }}{{ $group->hits > 1 ? 's' : '' }}</strong>
                        @if($group->flagged && $activity !== 'review')
                            <a href="{{ route('admin.security-activity', $base + ['robot' => $group->agent_key, 'activity' => 'review']) }}#service-{{ $group->agent_key }}"
                               aria-label="Voir les passages à vérifier pour {{ $latest['name'] }}">{{ $group->flagged }} à vérifier</a>
                        @endif
                    </span>
                </header>
                @include('admin.security.trace', ['trace' => $group->latest, 'item' => $latest, 'isLatest' => true])
                @if($earlier > 0)
                    <details class="security-history" id="history-{{ $group->agent_key }}"
                             @if(($filters['history'] ?? null) === $group->agent_key) open @endif>
                        <summary>{{ $earlier }} {{ $unit }}{{ $earlier > 1 ? 's précédents' : ' précédent' }}<span class="visually-hidden"> · {{ $latest['name'] }}</span></summary>
                        <div class="trace-history" role="region" aria-label="Historique de {{ $latest['name'] }}" @if($group->history->count() > 2) tabindex="0" @endif>
                            @foreach($group->history as $previous)
                                @include('admin.security.trace', ['trace' => $previous, 'item' => \App\Support\RobotReport::describe($previous), 'isLatest' => false])
                            @endforeach
                        </div>
                        @if($group->history->hasPages())
                            {{ $group->history->links('pagination::simple-bootstrap-5') }}
                        @endif
                    </details>
                @endif
            </li>
        @empty
            <li class="trace-empty">{{ $activity === 'review' ? 'Aucun incident à vérifier sur la période.' : 'Aucun passage enregistré pour cette sélection.' }}</li>
        @endforelse
    </ol>
    <p>Les passages sont regroupés par nom de service. Les robots non identifiés peuvent provenir de sources différentes. L’origine est indiquée pour chaque relevé.</p>
    @if($technicalEvents->hasPages())
        {{ $technicalEvents->links('pagination::simple-bootstrap-5') }}
    @endif
</div>
