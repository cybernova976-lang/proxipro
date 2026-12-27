@unless(\App\Services\UsageAnalytics::isInternal(request()))
<script defer src="{{ asset('js/tool-usage.js') }}?v={{ filemtime(public_path('js/tool-usage.js')) }}"
        data-endpoint="{{ route('tool-usage.store') }}" data-token="{{ csrf_token() }}"
        data-page="{{ $tool }}"
        data-origin="{{ \App\Support\ToolTraffic::origin(request()) }}"
        data-count-view="{{ (int) (!($privateDocument ?? false) || request()->routeIs('tools.quote-to-invoice')) }}"></script>
@endunless
