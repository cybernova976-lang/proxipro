<div class="photo-modes" role="group" aria-label="Retoucher la photo">
    <button data-studio-mode="text" aria-pressed="true">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7V4h16v3M12 4v16m-4 0h8"/></svg>
        Texte et logo
    </button>
    <button data-studio-mode="draw" aria-pressed="false">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 14 19 3a1.6 1.6 0 0 1 2 2l-11 12M3 21c3-2 0-5 4-7a3 3 0 0 1 3 5q-2 2-7 2Z"/></svg>
        Dessiner
    </button>
    <button data-studio-mode="format" aria-pressed="false" title="Recadrer, pivoter ou redimensionner">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3v15h15M3 6h15v15M10 14 21 3"/></svg>
        Format
    </button>
</div>
<div class="photo-ribbon" id="photo-tools" role="group" aria-label="Outils de dessin" hidden>
    @foreach([
        'pen' => ['Crayon', 'm4 15 12-12 5 5L9 20l-6 1 1-6Zm9-9 5 5M4 15l5 5'],
        'brush' => ['Pinceau', 'M10 14 19 3a1.6 1.6 0 0 1 2 2l-11 12M3 21c3-2 0-5 4-7a3 3 0 0 1 3 5q-2 2-7 2Z'],
        'marker' => ['Surligneur', 'M3 21h14M5 18l3-4 3 3-2 1H5Zm2-6 9-10 6 6-10 9Z'],
        'eraser' => ['Gomme', 'm4 16 11-13 7 6-9 11H9Zm5-6 7 6M10 20h11'],
        'bucket' => ['Remplir', 'm3 13 10-10 7 7-10 10Zm1-1h14M6 2l7 7M20 15q-4 6 0 6t0-6Z'],
        'picker' => ['Pipette', 'm3 21 4-1L19 8l-3-3L4 17Zm9-15 6 6m-2-7 2-2a2 2 0 0 1 3 3l-2 2'],
        'line' => ['Trait', 'M4 20 20 4'],
        'arrow' => ['Flèche', 'M4 20 20 4M8 4h12v12'],
        'rect' => ['Rectangle', 'M3 5h18v14H3Z'],
        'ellipse' => ['Ellipse', 'M21 12a9 8 0 1 1-18 0 9 8 0 1 1 18 0Z'],
        'triangle' => ['Triangle', 'm12 3 10 17H2Z'],
        'pan' => ['Main', 'M6 12V6a2 2 0 0 1 4 0v5-7a2 2 0 0 1 4 0v7-5a2 2 0 0 1 4 0v6-3a1.8 1.8 0 0 1 3.6 0v6a7 7 0 0 1-7 7H12q-4 0-6-4l-4-6q1-3 4 0Z'],
    ] as $key => [$name, $path])
        <button data-brush="{{ $key }}" title="{{ $name }}" aria-pressed="{{ $key === 'pen' ? 'true' : 'false' }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}"/></svg>{{ $name }}
        </button>
    @endforeach
</div>
<div class="photo-ribbon" id="photo-crop" hidden>
    <select id="photo-ratio" aria-label="Proportions du recadrage">
        <option value="0">Format libre</option>
        <option value="1">Carré · 1:1</option>
        <option value="4/3">Paysage · 4:3</option>
        <option value="3/4">Portrait · 3:4</option>
        <option value="16/9">Écran · 16:9</option>
        <option value="9/16">Story · 9:16</option>
    </select>
    <output id="photo-crop-size" aria-label="Dimensions du cadre"></output>
    <button id="photo-reset-crop" title="Réinitialiser le cadre" aria-label="Réinitialiser le cadre">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4v6h6M3 10a9 9 0 1 1 2 8"/></svg>
    </button>
    <button id="photo-apply-crop" class="primary" disabled>Recadrer</button>
</div>
