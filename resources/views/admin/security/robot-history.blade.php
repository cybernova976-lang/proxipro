@php
    $series = ['total' => 'Tous les passages', 'named' => 'Identifiés', 'unknown' => 'Non identifiés', 'mismatch' => 'Origine non concordante'];
    $periods = $robotHistory['periods'];
    $limits = $robotHistory['limits'];
    $surge = $robotHistory['surge'];
    $unknownUrl = route('admin.security-activity', ['journal' => 'technique', 'robot' => 'other']).'#service-other';
@endphp
<div data-history-version="{{ $robotHistory['version'] }}">
    @if($surge)
        <div class="rh-alert">
            <strong><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> {{ $surge['title'] }}</strong>
            <span>{{ $surge['hits'] }} passages en {{ $surge['minutes'] }} min le {{ \Carbon\CarbonImmutable::createFromTimestamp($surge['time'], 'Indian/Mayotte')->format('d/m à H:i') }} · seuil de {{ $surge['limit'] }}</span>
            <a href="{{ $unknownUrl }}">Voir les passages →</a>
        </div>
    @endif
    <div class="rh-dates">
        <strong data-history-range>{{ $periods[0]['range'] }}</strong>
        @if(count($periods) > 1)
            <div role="group" aria-label="Parcourir les 90 derniers jours" hidden data-history-nav>
                <button type="button" data-shift="1" aria-label="30 jours précédents">← <span>Précédents</span></button>
                <button type="button" data-shift="-1" aria-label="30 jours suivants" disabled><span>Suivants</span> →</button>
            </div>
        @else
            <span>Totaux conservés 90 jours · Heure de Mayotte</span>
        @endif
    </div>
    @foreach($periods as $index => $period)
        @php
            $peak = max(1, $period['peak']);
            $columns = $period['columns'];
            $digits = strlen((string) $peak);
            $width = max(2.3, $digits * .52 + .65);
        @endphp
        <div data-history-period="{{ $index }}" data-range="{{ $period['range'] }}" @if($index) hidden @endif>
            <div class="rh-filters" role="group" aria-label="Afficher une catégorie de passages">
                @foreach($series as $key => $label)
                    <button type="button" data-series="{{ $key }}" aria-pressed="{{ $key === 'total' ? 'true' : 'false' }}">
                        <span><i aria-hidden="true"></i>{{ $label }}</span>
                        <strong>{{ number_format($period['totals'][$key], 0, ',', ' ') }}</strong>
                    </button>
                @endforeach
            </div>
            <div class="rh-window" data-history-scroll>
                <div class="rh-days" data-mode="total" style="--days:{{ count($columns) }};--width:{{ $width }}rem;--peak:{{ $peak }}">
                    @foreach($columns as $day)
                        @php
                            $detail = $day['date'].($day['state'] ? ' · '.$day['state'] : '');
                            if ($day['state'] === 'Partiel') {
                                $detail .= ' ('.$day['hours'].' h sur 24)';
                            }
                            if ($day['hours']) {
                                $detail .= ' · '.$day['total'].($day['total'] > 1 ? ' passages' : ' passage')
                                    .' · Identifiés '.$day['named'].' (dont '.$day['verified'].' avec réseau vérifié)'
                                    .' · Non identifiés '.$day['unknown'].' · Origine non concordante '.$day['mismatch'];
                            }
                        @endphp
                        <button type="button" data-history-day="{{ $day['iso'] }}" aria-label="{{ $detail }}"
                                aria-pressed="{{ $loop->last ? 'true' : 'false' }}" @if($day['today']) aria-current="date" @endif
                                data-total="{{ $day['total'] }}" data-named="{{ $day['named'] }}"
                                data-unknown="{{ $day['unknown'] }}" data-mismatch="{{ $day['mismatch'] }}"
                                @if(!$day['hours']) disabled @endif>
                            <span class="rh-stack" aria-hidden="true">
                                <b>{{ $day['hours'] ? $day['total'] : '—' }}</b>
                                @foreach(['mismatch', 'unknown', 'named'] as $key)
                                    @if($day[$key])
                                        <i data-series="{{ $key }}" style="--value:{{ $day[$key] }}"></i>
                                    @endif
                                @endforeach
                            </span>
                            <span>{{ $day['short'] }}{{ $day['state'] === 'Partiel' ? '*' : '' }}</span>
                        </button>
                    @endforeach
                </div>
            </div>
            <output class="rh-detail">{{ $detail }}</output>
            @if($period['missing'] || $period['partial'])
                <div class="rh-notice">
                    @if($period['partial'])* Journée partielle.@endif
                    @if($period['firstHour']) Le suivi commence le {{ $period['firstHour'] }} (heure de Mayotte). @endif
                    @if($period['shorterThanJournal']) La répartition sur 48 h peut inclure des passages antérieurs. @endif
                    @if($period['missing'])Un tiret indique un jour sans relevé.@endif
                    @unless($period['shorterThanJournal']) Les totaux couvrent uniquement les heures disponibles. @endunless
                </div>
            @endif
        </div>
    @endforeach
    @if(!$robotHistory['archived'])
        <div class="rh-notice">Archivage en attente. Les relevés récents proviennent du journal de 48 heures.</div>
    @endif
    <div class="rh-footer">
        <a href="{{ $unknownUrl }}">Non identifiés sur 48 h →</a>
        <details>
            <summary>Comptage et seuils d’alerte</summary>
            <p>Chaque envoi compte. Les colonnes regroupent les passages par jour, à l’heure de Mayotte. Sélectionnez une catégorie pour l’isoler, puis une date pour consulter le détail.</p>
            <p>« Identifiés » désigne les services reconnus par leur nom. Seule une partie des réseaux a pu être vérifiée. Un réseau différent de celui attendu est compté séparément. Un robot inconnu peut avoir une activité légitime.</p>
            <p>Prokejem conserve les totaux horaires anonymes pendant 90 jours et les événements détaillés pendant 48 heures. Les contrôles techniques et les requêtes arrêtées avant l’arrivée sur Prokejem sont exclus.</p>
            <p>Une alerte se déclenche dès {{ $limits[10] }} passages non identifiés en 10 minutes ou {{ $limits[60] }} en une heure. Après 24 heures de relevés de référence, chaque seuil vaut au moins trois fois la moyenne sur une durée équivalente, calculée sur les sept jours précédents.</p>
        </details>
    </div>
</div>
