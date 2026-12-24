<div class="photo-modes" role="group" aria-label="Retoucher la photo">
    <button data-studio-mode="text" aria-pressed="true">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7V4h16v3M12 4v16m-4 0h8"/></svg>
        <span>Texte<span class="mode-detail"> et logo</span></span>
    </button>
    <button data-studio-mode="retouch" aria-pressed="false">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 18 12-12 3 3-12 12Zm9-9 3 3M5 2v6M2 5h6M19 13v8m-4-4h8M20 2v3m-1.5-1.5h3"/></svg>
        Retoucher
    </button>
    <button data-studio-mode="annotate" aria-pressed="false">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20 20 4M8 4h12v12M4 4h1M4 9h1M20 20h-1M15 20h-1"/></svg>
        Annoter
    </button>
    <button data-studio-mode="draw" aria-pressed="false">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 14 19 3a1.6 1.6 0 0 1 2 2l-11 12M3 21c3-2 0-5 4-7a3 3 0 0 1 3 5q-2 2-7 2Z"/></svg>
        Dessiner
    </button>
    <button data-studio-mode="layers" aria-pressed="false">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m2 8 10-5 10 5-10 5Zm0 5 10 5 10-5M2 17l10 5 10-5"/></svg>
        Calques
    </button>
    <button data-studio-mode="format" aria-pressed="false" title="Recadrer, pivoter ou redimensionner">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3v15h15M3 6h15v15M10 14 21 3"/></svg>
        Format
    </button>
</div>
<div class="photo-ribbon" id="layer-tools" role="group" aria-label="Ajouter un calque" hidden>
    <button id="layer-add-label"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 8V5h13v3M9 5v15m-4 0h8M18 11v7m-3-3.5h6"/></svg>Texte</button>
    <button id="layer-add-image"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 13v7H3V5h11M4 17l5-6 4 4 3-3 4 4M19 3v6m-3-3h6"/></svg>Image</button>
    <button id="layer-add-draw"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m4 15 12-12 5 5L9 20l-6 1 1-6Zm9-9 5 5M4 15l5 5"/></svg>Dessin</button>
    <input id="layer-file" type="file" accept="image/png,image/jpeg" hidden>
</div>
<div class="photo-ribbon" id="retouch-tools" role="group" aria-label="Retouches de la photo" hidden>
    @foreach([
        'cutout' => ['Détourer', 'M4 3h4m8 0h4v4m0 10v4h-4M8 21H4v-4M4 7V3M9 10a3 3 0 1 1 6 0 3 3 0 1 1-6 0ZM6 18q6-8 12 0'],
        'repair' => ['Gomme magique', 'm3 16 11-12 7 7-9 10H8Zm6-6 7 7M5 2v5M2.5 4.5h5M16 21h6'],
        'blur' => ['Flouter', 'M12 2C7 9 5 11 5 15a7 7 0 1 0 14 0c0-4-2-6-7-13ZM9 15q0 3 3 3'],
        'mosaic' => ['Pixéliser', 'M3 3h7v7H3Zm11 0h7v7h-7ZM3 14h7v7H3Zm11 0h7v7h-7Z'],
        'adjust' => ['Réglages', 'M3 7h3m5 0h10M6 4h5v6H6ZM3 17h10m5 0h3m-8-3h5v6h-5Z'],
    ] as $key => [$title,$path])
        <button data-effect="{{ $key }}" aria-pressed="{{ $key === 'adjust' ? 'true' : 'false' }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}"/></svg>{{ $title }}
        </button>
    @endforeach
</div>
<div class="photo-ribbon" id="annotation-actions" hidden>
    <button id="photo-magnet" aria-label="Alignement automatique" aria-pressed="true" title="Alignement automatique. Maintenez Alt pour l’ignorer.">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4v9a7 7 0 1 0 14 0V4h-5v9a2 2 0 1 1-4 0V4ZM5 9h5m4 0h5"/></svg><span>Aimant</span>
    </button>
    <button id="art-multi" aria-label="Sélection multiple" aria-pressed="false" title="Sélection multiple · Maj + clic">
        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="12" height="12" rx="2"/><path d="M9 15v6h12V9h-6"/></svg><span>Plusieurs</span>
    </button>
    <button id="art-group" class="primary" hidden>Grouper</button>
    <button id="art-finish" class="primary" hidden>Fermer le tracé</button>
    <button data-art-action="edit" title="Écrire" aria-label="Écrire">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h14v4m-7-4v16m-4 0h8M5 4v4"/></svg><span>Écrire</span>
    </button>
    <button data-art-action="duplicate" title="Dupliquer" aria-label="Dupliquer">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 8h10a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H9a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1ZM4 15V4h11"/></svg><span>Dupliquer</span>
    </button>
    <button data-art-action="back" title="Descendre d’un calque" aria-label="Descendre d’un calque">↓</button>
    <button data-art-action="front" title="Monter d’un calque" aria-label="Monter d’un calque">↑</button>
    <button data-art-action="remove" title="Supprimer" aria-label="Supprimer">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M9 6V3h6v3m-9 0 1 15h10l1-15m-8 4v7m4-7v7"/></svg><span>Supprimer</span>
    </button>
    <button id="art-properties" aria-controls="annotation-settings" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h3m5 0h10M6 4h5v6H6ZM3 17h10m5 0h3m-8-3h5v6h-5Z"/></svg>Style</button>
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
    <button id="band-close" hidden>Fermer la bande</button>
    <button id="photo-apply-crop" class="primary" disabled>Recadrer</button>
</div>
