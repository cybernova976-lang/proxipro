{{-- Local stroke icons keep essential navigation usable without an icon font. --}}
@php
    $paths = [
        'menu' => 'M4 6h16M4 12h16M4 18h16',
        'close' => 'M6 6l12 12M6 18L18 6',
        'back' => 'M20 12H4m7-7-7 7 7 7',
        'messages' => 'M5 5h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Zm-1 2 8 6 8-6',
        'bell' => 'M5 11V9a7 7 0 0 1 14 0v2l2 5v1H3v-1l2-5ZM10 20a2.3 2.3 0 0 0 4 0',
        'home' => 'M3 3h7v10H3zM14 3h7v6h-7zM14 13h7v8h-7zM3 17h7v4H3z',
        'quotes' => 'M5 3h9l5 5v5M5 3v18h6M13 3v6h6M8 13h4m2 5 5-5 2 2-5 5-3 1z',
        'invoices' => 'M5 3h14v18l-3.5-2-3.5 2-3.5-2L5 21zM9 8h6M9 12h6M9 16h3',
        'subscription' => 'M3 6l5 4 4-6 4 6 5-4-2 11H5L3 6Zm3 14h12',
    ];
@endphp
<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
    stroke-linejoin="round" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="{{ $paths[$symbol] }}"/></svg>
