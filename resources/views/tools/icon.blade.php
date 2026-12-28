<span class="tool-icon icon-{{ $color }}" aria-hidden="true">
    <svg viewBox="0 0 32 32" width="30" height="30" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
        @switch($icon)
            @case('vat-calculator')
                <rect x="5" y="2" width="22" height="28" rx="4"/><path d="M10 9h12m-12 6h1m5 0h1m5 0h.5M10 21h1m5 0h1m5 0v4M10 25h1m5 0h1"/>
                @break
            @case('e-invoicing')
                <path d="M14 28H5V3h15l6 6v5M19 3v7h7M10 12h4m-4 5h5m5 7 3 3 7-8"/>
                @break
            @case('quote-to-invoice')
                <path d="M3 9h24l-5-5m5 5-5 5m7 9H5l5 5m-5-5 5-5"/>
                @break
            @case('create-quote')
                <path d="M13 28H5V3h16l5 5v5M19 3v7h7M10 10h4m-4 5h9m-9 5h4M16 28l1-5 10-10 4 4-10 10-5 1ZM24 16l4 4"/>
                @break
            @case('create-invoice')
                <path d="M5 3h22v26l-4-3-4 3-3-3-3 3-4-3-4 3V3ZM10 8h12m-12 5h4m-4 5h3m8-5c-5-2-6 10 0 8m-6-5h5m-5 2h5"/>
                @break
            @case('pdf-form')
                <rect x="5" y="3" width="22" height="26" rx="3"/><path d="M10 10l2 2 3-4m3 2h5m-13 7 2 2 3-4m3 2h5m-13 7h12"/>
                @break
            @case('pdf-editor')
                <path d="M14 28H7a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h10l6 6v2M16 4v7h7M10 15h5m-5 5h2m4 8 1-5 9-9 4 4-9 9-5 1Z M23 17l4 4"/>
                @break
            @case('scanner')
                <path d="M3 10V4h7m12 0h7v6M3 22v6h7m12 0h7v-6M9 13V8h14v5M9 19v5h14v-5M4 16h24"/>
                @break
            @case('photo-editor')
                <path d="M28 15v10a3 3 0 0 1-3 3H7a3 3 0 0 1-3-3V9a3 3 0 0 1 3-3h10M4 23l7-7 5 5 5-4 7 7"/><circle cx="14" cy="11" r="1.5"/><path d="m25 2 1.5 4.5L31 8l-4.5 1.5L25 14l-1.5-4.5L19 8l4.5-1.5Z" fill="currentColor" stroke="none"/>
                @break
            @case('pdf-converter')
                <path d="M11 28H7a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h12l7 7v2M18 4v8h8"/>
                <rect x="11" y="13" width="19" height="17" rx="3" fill="currentColor" stroke="none"/><path d="m15 18 2.7 8 2.8-7 2.8 7 2.7-8" stroke="white"/>
                @break
            @case('word-image')
                <path d="M8 26H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h13l6 6v2M18 3v6h6M6 11l2 7 2-5 2 5 2-7"/>
                <rect x="14" y="14" width="16" height="15" rx="2" fill="currentColor"/><path d="m16 26 4-5 3 3 2-2 3 4" stroke="white"/><circle cx="25" cy="18.5" r="1.5" fill="white" stroke="none"/>
                @break
            @case('image-pdf')
                <path d="M12 24H6a3 3 0 0 1-3-3V8a3 3 0 0 1 3-3h13a3 3 0 0 1 3 3v3M3 19l7-7 4 4"/><circle cx="16" cy="10" r="1.3"/><path d="M16 14h9l5 5v10H16zM24 14v6h6M20 24h6"/>
                @break
            @case('pdf-image')
                <path d="M10 26H5V3h13l6 6v2m-7-8v7h7"/><rect x="12" y="14" width="18" height="15" rx="2"/><path d="m12 26 6-6 4 4 3-3 5 5"/><circle cx="24" cy="18.5" r="1"/>
                @break
            @case('convert')
            @case('image-converter')
                <path d="M4 12A12.6 12.6 0 0 1 26 8m1-5v6h-6m7 11A12.6 12.6 0 0 1 6 24m-1 5v-6h6"/><rect x="10" y="11" width="12" height="10" rx="2"/><path d="m10 19 5-4 6 5"/>
                @break
            @default
                <path d="m3 3 8 8H5m6 0V5m18-2-8 8h6m-6 0V5M3 29l8-8H5m6 0v6m18 2-8-8h6m-6 0v6"/>
                @if($icon === 'image-compressor')<circle cx="16" cy="16" r="3"/>@endif
        @endswitch
    </svg>
</span>
