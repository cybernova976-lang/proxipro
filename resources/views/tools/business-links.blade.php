<section class="biz-directory" id="outils-pro" aria-labelledby="biz-directory-title">
    <h2 id="biz-directory-title">{{ $tool === 'index' ? 'Modèles et calculs pour les pros' : 'Autres outils pour les professionnels' }}</h2>
    <div class="biz-grid">
        @foreach(\App\Support\ToolCatalog::items('business') as $key => $item)
            @continue($key === $tool)
            @php($icon = $item['kind'] ?? $key)
            <a class="biz-link card biz-{{ $icon }}" href="{{ route('tools.'.$key) }}"
               @if($tool === 'index') data-search="{{ $item['name'].' '.$item['description'] }}" @endif>
                <span class="biz-icon" aria-hidden="true">
                    <svg width="25" height="25" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        @switch($key)
                            @case('micro-invoice')
                                <circle cx="10" cy="7" r="4"/><path d="M2 21v-2a6 6 0 0 1 6-6h4m2 5 2 2 6-7"/>
                                @break
                            @case('work-quote')
                                <path d="M3 19v-3h18v3H3Zm2-3v-3a7 7 0 0 1 5-7m4 0a7 7 0 0 1 5 7v3M10 10V4h4v6"/>
                                @break
                            @case('no-vat-invoice')
                                <circle cx="7" cy="7" r="3"/><circle cx="17" cy="17" r="3"/><path d="m5 19 14-14"/>
                                @break
                            @case('deposit-invoice')
                                <path d="M10 3a9 9 0 1 0 11 11H10V3Zm4 0v7h7a9 9 0 0 0-7-7Z"/>
                                @break
                            @case('service-quote')
                                <rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V4h8v3M3 12q9 4 18 0m-9 1v3"/>
                                @break
                            @case('mayotte-invoicing')
                                <path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="3"/>
                                @break
                            @case('vat-calculator')
                                <rect x="4" y="2" width="16" height="20" rx="3"/><path d="M8 7h8m-8 5h.2M12 12h.2m3.8 0h.2M8 17h.2m3.8 0h.2m3.8 0h.2"/>
                                @break
                            @default
                                <path d="M3 7h17m-5-5 5 5-5 5m6 5H4m5 5-5-5 5-5"/>
                        @endswitch
                    </svg>
                </span>
                <span><strong>{{ $item['label'] }}</strong><small>{{ $item['short'] }}</small></span>
                <span aria-hidden="true">→</span>
            </a>
        @endforeach
    </div>
</section>
