@php
    $base = $scope + ['journal' => 'technique'];
    $selected = $filters['robot'] ?? null;
@endphp
<div class="security-tech">
    <div class="robot-heading">
        <h3>Activité automatisée du site</h3>
        <details>
            <summary>Comment lire ce journal ?</summary>
            <p>Chaque ligne regroupe les passages d’un même service sur 48 heures. Le plus récent apparaît en premier. Dépliez l’historique pour voir les autres pages consultées.</p>
            <p>Un passage correspond à une requête détectée. Les passages identiques d’une même minute sont comptés ensemble. Afficher la page de connexion ne donne accès à aucun compte.</p>
            <p>Une origine vérifiée correspond au réseau publié par le service. Un nom seul peut être imité. En cas d’écart, vérifiez l’activité avant de conclure à un abus.</p>
            <p>La courbe additionne les passages de robots par heure sur les dernières 24 heures. Un même robot peut consulter plusieurs pages. Le premier et le dernier créneau ne couvrent que la partie de l’heure comprise dans cette période.</p>
            <p>Le graphique circulaire regroupe les robots sur 48 heures par propriétaire ou par nom déclaré. Quand le réseau ne correspond pas au nom, la vue par propriétaire classe ces passages à part. Les anciens relevés sans nom restent non identifiés.</p>
            <p>Les vérifications de Prokejem portent un justificatif à usage unique. Les autres contrôles techniques sont indiqués séparément. La rubrique « À vérifier » regroupe aussi les incidents déjà comptés dans les autres catégories.</p>
        </details>
    </div>
    <nav class="robot-groups" aria-label="Filtrer les passages par activité">
        @foreach(['' => 'Tout', 'robots' => 'Robots', 'checks' => 'Contrôles', 'review' => 'À vérifier'] as $group => $label)
            <a href="{{ route('admin.security-activity.journal', $base + ($group ? ['activity' => $group] : [])) }}#journal-title"
               @if((!$selected || $activity) && ($activity ?? '') === $group) aria-current="page" @endif>
                {{ $label }} <b data-robot-count="{{ $group ?: 'all' }}">{{ $activityCounts[$group] ?? $byAgent->sum() }}</b>
            </a>
        @endforeach
    </nav>
    @if(!$account && !$selected && in_array($activity, [null, 'review'], true))
        <a class="btn btn-outline-primary d-inline-flex align-items-center gap-2 my-3" href="{{ route('admin.security-activity') }}#sources">
            <i class="fas fa-shield-halved" aria-hidden="true"></i> Voir le journal des incidents
        </a>
    @endif
    @if($distribution)
        <section class="bot-trend" aria-labelledby="robot-trend-title" data-robot-trend>
            <header>
                <h4 id="robot-trend-title">Passages des robots <span>24 dernières heures</span></h4>
                <div class="bot-share-status">
                    <span data-robot-status title="Actualisation toutes les 30 secondes, heure de Mayotte">
                        <span data-robot-state>Relevé à</span> <time data-robot-time>{{ $now->copy()->timezone('Indian/Mayotte')->format('H:i:s') }}</time>
                    </span>
                </div>
            </header>
            <div data-trend-content>@include('admin.security.robot-trend')</div>
        </section>
        <section class="bot-share" aria-labelledby="bot-share-title" data-robot-chart>
            <header>
                <div>
                    <h4 id="bot-share-title">Répartition des robots</h4>
                    <div class="bot-share-status">
                        <span>48 dernières heures</span>
                        <span data-robot-status title="Actualisation toutes les 30 secondes, heure de Mayotte">
                            <span data-robot-state>Relevé à</span> <time data-robot-time>{{ $now->copy()->timezone('Indian/Mayotte')->format('H:i:s') }}</time>
                        </span>
                    </div>
                </div>
                <div class="bot-share-switch" role="group" aria-label="Regrouper les passages">
                    <label><input class="visually-hidden" type="radio" name="robot-view" value="owners" checked><span>Par propriétaire</span></label>
                    <label><input class="visually-hidden" type="radio" name="robot-view" value="robots"><span>Par robot</span></label>
                </div>
            </header>
            <div data-robot-content>@include('admin.security.robot-distribution')</div>
            <div class="bot-share-note">Hors contrôles techniques. Le nom d’un robot ne garantit pas son origine.</div>
        </section>
        <a data-robot-reload hidden href="{{ request()->fullUrl() }}#journal-title">Activité mise à jour · Actualiser la liste détaillée <i class="fas fa-rotate-right" aria-hidden="true"></i></a>
    @endif
    <div class="robot-toolbar">
        <div>{{ $technicalEvents->total() }} {{ $technicalEvents->total() > 1 ? 'groupes' : 'groupe' }} · Heure de Mayotte</div>
        <details class="robot-filter">
            <summary><i class="fas fa-filter" aria-hidden="true"></i> {{ $selected ? \App\Support\AutomatedTraffic::LABELS[$selected] : 'Filtrer par service' }}</summary>
            <div class="security-agents">
                <a href="{{ route('admin.security-activity.journal', $base) }}#journal-title">Tout afficher</a>
                @foreach($byAgent as $code => $hits)
                    <a href="{{ route('admin.security-activity.journal', $base + ['robot' => $code]) }}#journal-title" @if($selected === $code) aria-current="page" @endif>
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
