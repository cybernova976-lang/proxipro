@php($time = \Carbon\Carbon::parse($trace->occurred_at, 'UTC')->timezone('Indian/Mayotte'))
<div class="trace-entry trace-{{ $item['risk'] }}">
    <div class="trace-meta">
        <div>
            @if($isLatest)<strong>Dernier {{ $unit }}</strong>@endif
            <time datetime="{{ $time->toIso8601String() }}">{{ $time->format('d/m · H:i:s') }}</time>
        </div>
        @if($trace->hit_count > 1)
            <b>{{ $trace->hit_count }} passages dans la minute</b>
        @endif
        <span class="trace-level">{{ $item['level'] }}</span>
    </div>
    <div class="trace-route">
        <b>{{ $item['page'] }}</b>
        @if($trace->public_path)<small>{{ $trace->public_path }}</small>@endif
    </div>
    @if($isLatest || $item['activity'] !== $latest['activity'])
        <div class="trace-activity">{{ $item['activity'] }}</div>
    @endif
    <div class="trace-footer">
        <span class="trace-origin origin-{{ $trace->origin_state }}">
            <i aria-hidden="true" class="fas fa-{{ in_array($trace->origin_state, ['verified', 'internal'], true) ? 'circle-check' : 'circle-info' }}"></i>
            {{ $item['source'] }}
        </span>
        <span>{{ $item['result'] }}</span>
    </div>
</div>
