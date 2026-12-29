@php
    $blocked = $blocked ?? false;
    $areaId = $blocked ? 'blocked-area' : 'robot-area';
    $color = $blocked ? '#bd3257' : '#2262cd';
    $points = $trend['points'];
    $peak = $points[$trend['peak']];
    $max = max(1, $peak['count']);
    $num = static fn ($value) => $value === null ? '—' : number_format($value, 0, ',', ' ');
    $segments = [];
    $segment = 0;
    $step = 1000 / count($points);
    foreach ($points as $index => $point) {
        if ($blocked && $point['prokejem'] === null && $point['cloudflare'] === null) {
            $segment++;
            continue;
        }
        $x = round(($index + .5) * $step, 3);
        $segments[$segment]['start'] ??= $x;
        $segments[$segment]['end'] = $x;
        $segments[$segment]['points'][] = $x.','.round(100 - 100 * $point['count'] / $max, 3);
    }
    $unit = max(38, 12 + 8 * mb_strlen($num($max)));
@endphp
<div class="trend-metrics" data-trend-version="{{ $trend['version'] }}">
    @if($blocked)
        <div><span>Total 24 h</span><strong>{{ $segments ? $num($trend['total']) : '—' }}</strong></div>
        <div class="trend-cloud"><span>Cloudflare</span><strong>{{ $num($trend['cloudflare']) }}</strong></div>
        <div class="trend-local"><span>Prokejem</span><strong>{{ $num($trend['prokejem']) }}</strong></div>
    @else
        <div><span>Sur 24 h</span><strong>{{ $num($trend['total']) }}</strong></div>
        <div><span>24 h précédentes</span><strong>{{ $num($trend['previous']) }}</strong></div>
    @endif
    <div class="trend-peak">
        <span>Pic horaire</span>
        @if($peak['count'])
            <button type="button" data-trend-peak="{{ $trend['peak'] }}" title="Voir le pic sur la courbe">
                <strong>{{ $num($peak['count']) }}</strong> {{ $peak['date'] }} · {{ $peak['range'] }}
                <svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                    <circle cx="10" cy="10" r="6.5"/><path d="M10 0v5m0 10v5M0 10h5m10 0h5"/><circle cx="10" cy="10" r="1"/>
                </svg>
            </button>
        @else
            <strong>—</strong>
        @endif
    </div>
</div>
@if($blocked && !$segments)
    <p class="bot-share-empty">En attente des premiers relevés de blocage.</p>
@elseif($blocked && !$trend['total'])
    <p class="bot-share-empty">Aucune requête bloquée dans les relevés disponibles.</p>
@elseif(!$trend['total'])
    <p class="bot-share-empty">Aucun passage de robot sur les 24 dernières heures.</p>
@endif
<div class="trend-viewport" data-trend-scroll>
    <div class="trend-plot" style="--slots:{{ count($points) }};min-width:{{ count($points) * $unit }}px" role="group" aria-label="{{ $blocked ? 'Requêtes bloquées' : 'Passages' }} par heure, heure de Mayotte">
        <svg class="trend-curve" viewBox="0 0 1000 100" preserveAspectRatio="none" aria-hidden="true">
            <defs>
                <linearGradient id="{{ $areaId }}" x1="0" x2="0" y1="0" y2="1">
                    <stop stop-color="{{ $color }}" stop-opacity=".3"/>
                    <stop offset="1" stop-color="{{ $color }}" stop-opacity=".025"/>
                </linearGradient>
            </defs>
            @foreach($segments as $part)
                <path d="M{{ $part['start'] }},100 L{{ implode(' ', $part['points']) }} L{{ $part['end'] }},100 Z" fill="url(#{{ $areaId }})"/>
                <polyline points="{{ implode(' ', $part['points']) }}" fill="none" stroke="{{ $color }}" stroke-width="2.5" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>
            @endforeach
        </svg>
        @foreach($points as $index => $point)
            @php
                $missing = $blocked && $point['prokejem'] === null && $point['cloudflare'] === null;
                $unitLabel = $blocked ? ($point['count'] > 1 ? ' requêtes bloquées' : ' requête bloquée')
                    : ($point['count'] > 1 ? ' passages' : ' passage');
                $detail = $point['date'].' · '.$point['range'].' · '.($missing ? 'Relevé indisponible' : $num($point['count']).$unitLabel);
                if ($blocked && !$missing) {
                    $detail .= ' · Cloudflare '.$num($point['cloudflare']).' · Prokejem '.$num($point['prokejem']);
                    if ($point['partial']) $detail .= ' · Relevé partiel';
                }
            @endphp
            <button type="button" data-trend-hour="{{ $index }}" data-hour-id="{{ $point['date'].'-'.$point['hour'] }}"
                    @if($blocked) data-incidents-url="{{ $point['url'] }}" @endif
                    aria-label="{{ $detail }}" title="{{ $detail }}" aria-pressed="{{ $loop->last ? 'true' : 'false' }}"
                    @class(['trend-point', 'is-missing' => $missing, 'is-peak' => $peak['count'] && $trend['peak'] === $index, 'is-midnight' => $point['hour'] === '00'])
                    style="--level:{{ round(100 * $point['count'] / $max, 3) }}%">
                <span class="trend-dot"><b>{{ $missing ? '—' : $num($point['count']) }}</b></span>
                <span class="trend-hour">{{ $point['hour'] }}h</span>
            </button>
        @endforeach
    </div>
</div>
<div class="trend-navigator" hidden data-trend-nav>
    <button type="button" data-trend-prev aria-label="Heures précédentes">
        <svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M13 3l-7 7 7 7"/></svg>
    </button>
    <div class="trend-mini" data-trend-mini aria-hidden="true">
        <svg viewBox="0 0 1000 100" preserveAspectRatio="none">
            @foreach($segments as $part)
                <polyline points="{{ implode(' ', $part['points']) }}" fill="none" stroke="{{ $color }}" stroke-width="1.5" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>
            @endforeach
        </svg>
        <span></span>
    </div>
    <button type="button" data-trend-next aria-label="Heures suivantes">
        <svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M7 3l7 7-7 7"/></svg>
    </button>
</div>
<div class="trend-legend">
    <output data-trend-detail>{{ $detail }}</output>
    @if($blocked)
        <a data-trend-incidents href="{{ $point['url'] }}">Voir les blocages de ce créneau <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
    @endif
    <span>Heure de Mayotte{{ count($points) > 24 ? ' · Première et dernière heures partielles' : '' }}</span>
</div>
@if($blocked)
    <div class="trend-coverage">
        <span>Tout le site, visiteurs et robots. Chaque envoi bloqué compte, même s’il se répète.</span>
        @if($trend['through'])<span>Cloudflare jusqu’au {{ $trend['through'] }} · Échantillonnage possible.</span>@endif
        @if($trend['cloudState'])<span class="trend-warning">Cloudflare · {{ $trend['cloudState'] }}.</span>@endif
        @if(!$trend['coverage'])
            <span class="trend-warning">Prokejem · Aucun relevé disponible.</span>
        @elseif($trend['coverage'] < 1440 || $trend['gaps'])
            <span class="trend-warning">Prokejem · Relevé partiel, {{ $num($trend['coverage'] - $trend['gaps']) }} minutes complètes sur 1 440.</span>
        @endif
        @if($trend['legacy'])<span>Les anciens relevés Cloudflare comptent un blocage par événement.</span>@endif
    </div>
@endif
