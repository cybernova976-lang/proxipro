@php
    $weeks = $visitorChart['weeks'];
    $scale = max(1, $weeks[1]['peak'], $weeks[2]['peak']);
@endphp
<div class="visitor-weeks" data-visitor-version="{{ $visitorChart['version'] }}" style="--scale:{{ $scale }}">
    @foreach($weeks as $week)
        <div class="visitor-week" data-visitor-week data-peak="{{ $week['peak'] }}" @if($loop->first) hidden @endif>
            <h5>{{ $week['label'] }} @if($loop->last)<span>En cours</span>@endif</h5>
            <div class="visitor-plot">
                @foreach($week['days'] as $day)
                    <button type="button" data-day="{{ $day['iso'] }}" aria-label="{{ $day['detail'] }}"
                            aria-pressed="{{ $day['current'] ? 'true' : 'false' }}"
                            @if($day['current']) aria-current="date" @endif
                            @if($day['future']) disabled @endif>
                        <span class="visitor-bar" style="--value:{{ $day['high'] }}">
                            @if($day['high'] > $day['low'])
                                <span class="visitor-range" style="height:{{ 100 * ($day['high'] - $day['low']) / $day['high'] }}%"></span>
                            @endif
                            @if($day['high'] > $day['low'] && mb_strlen($day['display']) > 5)
                                <b>{{ $day['low'] }}–<span>{{ $day['high'] }}</span></b>
                            @else
                                <b>{{ $day['display'] }}</b>
                            @endif
                        </span>
                        <span class="visitor-day">{{ $day['weekday'] }} <span>{{ $day['number'] }}</span></span>
                    </button>
                @endforeach
            </div>
        </div>
    @endforeach
</div>
<output data-visitor-detail>{{ collect($weeks[2]['days'])->firstWhere('current', true)['detail'] }}</output>
