@php
    $points = $trend['points'];
    $peak = $points[$trend['peak']];
    $max = max(1, $peak['count']);
    $num = static fn ($value) => number_format($value, 0, ',', ' ');
    $coordinates = [];
    foreach ($points as $index => $point) {
        $coordinates[] = (20 + 40 * $index).','.round(100 - 100 * $point['count'] / $max, 3);
    }
    $line = implode(' ', $coordinates);
    $unit = max(38, 12 + 8 * mb_strlen($num($max)));
@endphp
<div class="trend-metrics" data-trend-version="{{ $trend['version'] }}">
    <div><span>Sur 24 h</span><strong>{{ $num($trend['total']) }}</strong></div>
    <div><span>24 h précédentes</span><strong>{{ $num($trend['previous']) }}</strong></div>
    <div class="trend-peak">
        <span>Pic horaire</span>
        @if($peak['count'])
            <button type="button" data-trend-peak="{{ $trend['peak'] }}" title="Voir le pic sur la courbe">
                <strong>{{ $num($peak['count']) }}</strong> {{ $peak['range'] }}
                <svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                    <circle cx="10" cy="10" r="6.5"/><path d="M10 0v5m0 10v5M0 10h5m10 0h5"/><circle cx="10" cy="10" r="1"/>
                </svg>
            </button>
        @else
            <strong>—</strong>
        @endif
    </div>
</div>
@if(!$trend['total'])
    <p class="bot-share-empty">Aucun passage de robot sur les 24 dernières heures.</p>
@endif
<div class="trend-viewport" data-trend-scroll>
    <div class="trend-plot" style="min-width:{{ count($points) * $unit }}px" role="group" aria-label="Passages par heure, heure de Mayotte">
        <svg class="trend-curve" viewBox="0 0 1000 100" preserveAspectRatio="none" aria-hidden="true">
            <defs>
                <linearGradient id="robot-area" x1="0" x2="0" y1="0" y2="1">
                    <stop stop-color="#4184ef" stop-opacity=".3"/>
                    <stop offset="1" stop-color="#4184ef" stop-opacity=".025"/>
                </linearGradient>
            </defs>
            <path d="M20,100 L{{ $line }} L980,100 Z" fill="url(#robot-area)"/>
            <polyline points="{{ $line }}" fill="none" stroke="#2262cd" stroke-width="2.5" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>
        </svg>
        @foreach($points as $index => $point)
            @php
                $passages = $num($point['count']).($point['count'] > 1 ? ' passages' : ' passage');
                $detail = $point['date'].' · '.$point['range'].' · '.$passages;
            @endphp
            <button type="button" data-trend-hour="{{ $index }}" data-hour-id="{{ $point['date'].'-'.$point['hour'] }}"
                    aria-label="{{ $detail }}" title="{{ $detail }}" aria-pressed="{{ $loop->last ? 'true' : 'false' }}"
                    @class(['trend-point', 'is-peak' => $peak['count'] && $trend['peak'] === $index, 'is-midnight' => $point['hour'] === '00'])
                    style="--level:{{ round(100 * $point['count'] / $max, 3) }}%">
                <span class="trend-dot"><b>{{ $num($point['count']) }}</b></span>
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
            <polyline points="{{ $line }}" fill="none" stroke="#537bb2" stroke-width="1.5" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>
        </svg>
        <span></span>
    </div>
    <button type="button" data-trend-next aria-label="Heures suivantes">
        <svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M7 3l7 7-7 7"/></svg>
    </button>
</div>
<div class="trend-legend">
    <output data-trend-detail>{{ $detail }}</output>
    <span>Heure de Mayotte · Première et dernière heures partielles</span>
</div>
