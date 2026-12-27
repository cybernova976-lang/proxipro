@php($time = \Carbon\Carbon::parse($trace->occurred_at, 'UTC')->timezone('Indian/Mayotte'))
<div class="trace-entry trace-{{ $item['risk'] }}">
    <header class="trace-heading">
        @if($isLatest)
            <i aria-hidden="true" class="fas fa-{{ $item['symbol'] }}"></i>
        @endif
        <div>
            @if($isLatest)<h4>{{ $item['name'] }}</h4>@endif
            <div class="trace-meta">
                @if($isLatest)<span class="visually-hidden">Dernier {{ $unit }}</span>@endif
                <time datetime="{{ $time->toIso8601String() }}">{{ $time->format('d/m · H:i:s') }}</time>
                @if($trace->hit_count > 1)
                    <span>· {{ $trace->hit_count }} passages dans la minute</span>
                @endif
            </div>
        </div>
        <span class="trace-level">{{ $item['level'] }}</span>
    </header>
    <div class="trace-content">
        <div class="trace-route">
            <b>{{ $item['page'] }}</b>
            @if($trace->public_path)<small>{{ $trace->public_path }}</small>@endif
        </div>
        @if($isLatest || $item['activity'] !== $latest['activity'])
            <div class="trace-activity">{{ $item['activity'] }}</div>
        @endif
    </div>
    <div class="trace-footer">
        <span class="trace-origin origin-{{ $trace->origin_state }}">
            <i aria-hidden="true" class="fas fa-{{ in_array($trace->origin_state, ['verified', 'internal'], true) ? 'circle-check' : 'circle-info' }}"></i>
            {{ $item['source'] }}
        </span>
        <span>{{ $item['result'] }}</span>
        @if($isLatest)
            <span class="trace-totals">
                @if($group->flagged && $activity !== 'review')
                    <a href="{{ route('admin.security-activity', $base + ['robot' => $group->agent_key, 'activity' => 'review']) }}#service-{{ $group->agent_key }}"
                       aria-label="Voir les passages à vérifier pour {{ $item['name'] }}">{{ $group->flagged }} à vérifier</a>
                @endif
                <strong>{{ $group->hits }} {{ $unit }}{{ $group->hits > 1 ? 's' : '' }}</strong>
            </span>
        @endif
    </div>
</div>
