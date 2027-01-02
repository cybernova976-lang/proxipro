<svg class="catalog-icon" aria-hidden="true" viewBox="0 0 64 58" width="60" height="54" fill="none" stroke-linecap="round" stroke-linejoin="round">
    @if(in_array($icon, ['photo-editor', 'image-pdf', 'image-converter', 'image-compressor']))
        <rect x="4" y="9" width="48" height="38" rx="6" fill="#c6f2eb"/>
        <circle cx="18" cy="21" r="5" fill="#f3a528"/>
        <path d="M4 35l12-9 10 8 12-15 14 15v7q0 6-6 6H10q-6 0-6-6Z" fill="#10b6a4"/>
        <path d="m18 47 20-28 14 15v7q0 6-6 6Z" fill="#05847d"/>
    @elseif($icon === 'scanner')
        <path d="M4 16V8q0-4 4-4h8m26 0h8q4 0 4 4v8M4 41v8q0 4 4 4h8m26 0h8q4 0 4-4v-8" stroke="#5146df" stroke-width="4"/>
        <rect x="14" y="9" width="30" height="39" rx="3" fill="#d9dcff"/>
        <path d="M20 17h17m-17 6h12m-12 12h17m-17 6h10" stroke="#7974ea" stroke-width="3"/>
        <path d="M2 29h54" stroke="#5146df" stroke-width="4"/>
    @elseif(in_array($icon, ['convert', 'compress']))
        <rect x="2" y="4" width="36" height="44" rx="5" fill="#b9bbff"/>
        <rect x="17" y="10" width="36" height="44" rx="5" fill="#5a51df"/>
    @else
        @php
            $tone = match ($icon) {
                'word-image' => '#2465d9',
                'create-quote' => '#8151ce',
                'create-invoice', 'e-invoicing' => '#0c997c',
                default => '#e93750',
            };
        @endphp
        <path d="M11 3h23l13 13v33q0 5-5 5H11q-5 0-5-5V8q0-5 5-5Z" fill="{{ $tone }}" opacity=".17"/>
        <path d="M34 3v9q0 4 4 4h9Z" fill="{{ $tone }}" opacity=".6"/>
        @if(in_array($icon, ['pdf-editor', 'pdf-form', 'pdf-converter', 'pdf-compressor', 'pdf-image', 'word-image']))
            <rect x="1" y="18" width="35" height="20" rx="4" fill="{{ $tone }}"/>
            <text x="18.5" y="33" fill="white" text-anchor="middle" font-family="Arial,sans-serif" font-size="13" font-weight="800">{{ $icon === 'word-image' ? 'W' : 'PDF' }}</text>
        @else
            <path d="M14 16h10m-10 8h23m-23 8h15m-15 8h9" stroke="{{ $tone }}" stroke-width="3.5"/>
        @endif
    @endif
    @switch($icon)
        @case('create-quote')
        @case('pdf-editor')
        @case('photo-editor')
            <path d="m34 45 18-21q2-2 4 0l4 4q2 2 0 4L42 52l-11 3Z" fill="#ffb332"/>
            <path d="m50 26 3-3q2-2 4 0l4 4q2 2 0 4l-3 3Z" fill="#fa6d64"/>
            <path d="m34 45 8 7-11 3Z" fill="#323c64"/>
            @break
        @case('image-pdf')
            <rect x="26" y="32" width="37" height="22" rx="4" fill="#e93750"/>
            <text x="44.5" y="48" text-anchor="middle" font-family="Arial,sans-serif" font-size="13" font-weight="800" fill="white">PDF</text>
            @break
        @case('pdf-form')
            <path d="M19 48c11-3 31-31 22-29-8 2-17 34-8 33 8-1 13-16 13-11s-2 9 2 8l12-3" stroke="#2b57b5" stroke-width="3.5"/>
            @break
        @case('pdf-image')
        @case('word-image')
            <rect x="30" y="30" width="32" height="24" rx="4" fill="#13b09e"/>
            <circle cx="39" cy="37" r="3" fill="white"/>
            <path d="m34 50 7-8 4 4 6-9 7 13Z" fill="white"/>
            @break
        @case('pdf-converter')
            <rect x="34" y="29" width="27" height="26" rx="5" fill="#2465d9"/>
            <path d="m39 36 4 13 4-12 4 12 5-13" stroke="white" stroke-width="3"/>
            @break
        @case('convert')
        @case('image-converter')
            <circle cx="45" cy="39" r="16" fill="#3c70ea"/>
            <path d="M36 35h17l-5-5m6 13H37l5 5" stroke="white" stroke-width="3"/>
            @break
        @case('pdf-compressor')
        @case('image-compressor')
        @case('compress')
            <circle cx="46" cy="40" r="16" fill="#9341ca"/>
            <path d="m36 30 7 7h-7m7 0v-7m13 20-7-7h7m-7 0v7" stroke="white" stroke-width="3"/>
            @break
        @case('create-invoice')
            <circle cx="45" cy="39" r="16" fill="#0c997c"/>
            <path d="M51 31c-14-6-14 22 0 16m-14-10h11m-11 4h11" stroke="white" stroke-width="2.8"/>
            @break
        @case('e-invoicing')
            <circle cx="45" cy="39" r="16" fill="#3c70ea"/>
            <path d="m37 39 5 5 11-12" stroke="white" stroke-width="4"/>
    @endswitch
</svg>
