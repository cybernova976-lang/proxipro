{{-- Without JavaScript, the links remain ordinary anchors and all sections are readable. --}}
@php
    $paths = [
        'overview' => 'M3 3h7v8H3z M14 3h7v5h-7z M3 15h7v6H3z M14 12h7v9h-7z',
        'shield' => 'M12 2 3.5 5.5V11c0 5 4 9 8.5 11 4.5-2 8.5-6 8.5-11V5.5z M12 7v5m0 4h.01',
        'users' => 'M15 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M12.5 7a4 4 0 1 1-8 0 4 4 0 1 1 8 0 M16 3.5a4 4 0 0 1 0 7.5 M17.5 15a5 5 0 0 1 4.5 5v1',
        'settings' => 'M3 7h3m5 0h10M3 17h10m5 0h3 M11 7a2.5 2.5 0 1 1-5 0 2.5 2.5 0 1 1 5 0 M18 17a2.5 2.5 0 1 1-5 0 2.5 2.5 0 1 1 5 0',
        'sources' => 'M21.5 12a9.5 9.5 0 1 1-19 0 9.5 9.5 0 1 1 19 0 M2.5 12h19 M12 2.5c-5.5 5-5.5 14 0 19 5.5-5 5.5-14 0-19Z',
        'pages' => 'M7 2h10l4 4v12H7z M16 2v5h5 M3 6v16h14 M11 11h6m-6 3h4',
        'activity' => 'M2 12h5l3-9 4 18 3-9h5',
    ];
@endphp
<nav class="admin-tabs" aria-label="{{ $label }}" data-start="{{ $startPanel ?? array_key_first($sections) }}">
    @foreach($sections as $id => [$icon, $title, $short])
        <a href="#{{ $id }}" id="tab-{{ $id }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" width="21" height="21">
                <path d="{{ $paths[$icon] }}"/>
            </svg>
            <span class="admin-tab-full">{{ $title }}</span>
            <span class="admin-tab-short">{{ $short }}</span>
        </a>
    @endforeach
</nav>
