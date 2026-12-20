<div id="photo-draw-settings" class="studio-panel" hidden>
    <div class="studio-heading">
        <h2 id="brush-name">Crayon</h2>
        <canvas id="brush-example" width="184" height="72" aria-hidden="true"></canvas>
    </div>
    <div id="brush-color">
        <div class="studio-heading">
            <label for="paint-color">Couleur</label>
            <label class="chosen-color"><span id="paint-hex"></span><input type="color" id="paint-color" value="#4f46e5" aria-label="Couleur personnalisée"></label>
        </div>
        <div class="swatches" role="group" aria-label="Palette">
            @foreach([
                '111827' => 'Noir', '64748b' => 'Gris', 'ffffff' => 'Blanc', 'ef3349' => 'Rouge',
                'ff8124' => 'Orange', 'ffd52c' => 'Jaune', '16a34a' => 'Vert', '008575' => 'Sarcelle',
                '0ea5e9' => 'Ciel', '1d4ed8' => 'Bleu', '4f46e5' => 'Indigo', '9333ea' => 'Violet',
                'ec4899' => 'Rose', '924627' => 'Brun',
            ] as $hex => $name)
                <button data-swatch="#{{ $hex }}" style="--swatch:#{{ $hex }}" title="{{ $name }}" aria-label="{{ $name }}" aria-pressed="false"></button>
            @endforeach
        </div>
    </div>
    <div id="brush-width">
        <label for="paint-width">Épaisseur <output for="paint-width" id="paint-px"></output></label>
        <input id="paint-width" type="range" min="1" max="120" value="8">
    </div>
    <div id="bucket-settings" hidden>
        <label for="paint-tolerance">Tolérance <output for="paint-tolerance" id="paint-tolerance-value"></output></label>
        <input id="paint-tolerance" type="range" min="0" max="100" value="16">
        <small>Augmentez la tolérance pour inclure davantage de teintes voisines.</small>
    </div>
    <div id="brush-opacity">
        <label for="paint-opacity">Opacité <output for="paint-opacity" id="paint-percent"></output></label>
        <input id="paint-opacity" type="range" min="5" max="100" step="5" value="100">
    </div>
    <label id="brush-fill" class="erase" hidden><input type="checkbox" id="paint-fill"> Forme pleine</label>
    <div class="ink-actions">
        <button id="repair-photo" class="secondary" hidden>Gomme magique sur la photo</button>
        <button id="clear-ink" class="secondary" disabled>Effacer mes dessins</button>
        <button id="brush-edit-shape" class="secondary" hidden>Modifier cette forme</button>
        <small id="brush-clear-help">La gomme et ce bouton agissent uniquement sur le calque « <span id="draw-layer-name">Dessin</span> ». Utilisez ↶ pour annuler.</small>
    </div>
</div>
<div id="photo-format-settings" class="studio-panel" hidden>
    <h2>Orientation</h2>
    <div class="orientations">
        @foreach([
            'left' => ['90° à gauche', 'M3 4v6h6M3 10a9 9 0 1 1 2 8'],
            'right' => ['90° à droite', 'M21 4v6h-6m6 0a9 9 0 1 0-2 8'],
            'flipX' => ['Miroir horizontal', 'M12 3v18M3 19h6V6ZM21 19h-6V6Z'],
            'flipY' => ['Miroir vertical', 'M3 12h18M5 3v6h13ZM5 21v-6h13Z'],
        ] as $key => [$name, $path])
            <button data-orient="{{ $key }}"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="{{ $path }}"/></svg>{{ $name }}</button>
        @endforeach
    </div>
    <h2>Dimensions</h2>
    <small id="photo-definition"></small>
    <div class="photo-dimensions">
        <label>Largeur (px)<input id="photo-width" type="number" inputmode="numeric" min="1" max="8192" required></label>
        <span aria-hidden="true">×</span>
        <label>Hauteur (px)<input id="photo-height" type="number" inputmode="numeric" min="1" max="8192" required></label>
    </div>
    <label class="erase"><input id="photo-link" type="checkbox" checked> Conserver les proportions</label>
    <small id="resize-info" role="status"></small>
    <button id="photo-resize" class="secondary" disabled>Redimensionner</button>
    <details class="art-extra" id="photo-frame-settings">
        <summary>Bordure et zone de travail</summary>
        <div class="art-settings">
            <label>Bordure en px <input type="number" id="rim" min="0" max="500" value="6"></label>
            <label>Couleur du trait <input type="color" id="rim-color" value="#4f46e5"></label>
            <label>Coins arrondis en px <input type="number" id="rim-radius" min="0" max="2700" value="18"></label>
            <label>Ombre en px <input type="number" id="rim-shadow" min="0" max="120" value="0"></label>
            <label>Marges en px <input type="number" id="rim-space" min="0" max="2700" value="24"></label>
            <label>Fond <input type="color" id="rim-paper" value="#ffffff"></label>
            <label class="erase"><input type="checkbox" id="rim-clear"> Marges transparentes</label>
            <output id="rim-size"></output>
            <button class="secondary" id="rim-add">Appliquer le cadre</button>
        </div>
    </details>
    <details class="art-extra" id="photo-band-settings">
        <summary>Retirer une bande</summary>
        <div class="art-settings">
            <small>Tracez un cadre sur la partie à retirer. La bande traverse toute l’image. Les deux parties seront rapprochées.</small>
            <select id="band-axis" aria-label="Sens de la bande"><option value="y">Horizontale</option><option value="x">Verticale</option></select>
            <output id="band-size"></output>
            <button class="secondary" id="band-remove">Retirer la bande</button>
        </div>
    </details>
    <small id="photo-fix-note" hidden>Changer le format intègre le texte et les logos à la photo. Annulez avec ↶ pour les modifier de nouveau.</small>
</div>
