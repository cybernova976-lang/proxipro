<nav class="card" id="annotation-tools" aria-label="Annotations sur la photo">
    @foreach([
        'select' => ['Sélection', 'm4 3 16 9-7 1 4 7-3 1-4-7-5 5Z'],
        'arrow' => ['Flèche', 'M4 20 20 4M8 4h12v12'],
        'rect' => ['Cadre', 'M3 5h18v14H3Z'],
        'bubble' => ['Bulle', 'M5 4h14a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-7l-6 4v-4H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Zm2 5h10M7 12h6'],
        'step' => ['Étape', 'M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0ZM10 10l2-2v8m-2 0h4'],
        'lens' => ['Loupe', 'M17 10a7 7 0 1 1-14 0 7 7 0 1 1 14 0Zm-2 5 6 6M7 10h6m-3-3v6'],
        'highlight' => ['Surligner', 'M3 21h14M5 17l3-4 3 3-2 1H5Zm2-6 9-10 6 6-10 9Z'],
        'line' => ['Trait', 'm4 20 16-16M3 19h2v2H3ZM19 3h2v2h-2Z'],
        'ellipse' => ['Ellipse', 'M22 12a10 8 0 1 1-20 0 10 8 0 1 1 20 0Z'],
        'triangle' => ['Triangle', 'm12 3 10 17H2Z'],
        'polygon' => ['Polygone', 'm3 9 10-6 8 8-3 9-7-4-7 3Z'],
        'brace' => ['Accolade', 'M16 3C8 3 15 11 7 12c8 1 1 9 9 9'],
    ] as $key => [$title,$path])
        <button type="button" data-annotation="{{ $key }}" title="{{ $title }}" aria-pressed="false">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}"/></svg>{{ $title }}
        </button>
    @endforeach
</nav>
