<div id="layer-settings" class="studio-panel" hidden>
    <div class="studio-heading"><h2>Calques</h2><small id="layer-count"></small></div>
    <input id="layer-search" type="search" placeholder="Rechercher un calque" aria-label="Rechercher un calque" hidden>
    <small id="layer-empty" hidden>Aucun calque correspondant.</small>
    <div id="layer-list" aria-label="Calques, du premier plan au fond"></div>
    <div id="layer-order">
        <button id="layer-up" title="Monter d’un niveau" aria-label="Monter le calque">↑</button>
        <button id="layer-down" title="Descendre d’un niveau" aria-label="Descendre le calque">↓</button>
        <button id="layer-toggle">Masquer</button>
        <button id="layer-delete">Retirer</button>
    </div>
    <div id="layer-label-settings" class="photo-fields" hidden>
        <label for="layer-text">Texte du calque</label>
        <textarea id="layer-text" rows="2" maxlength="400"></textarea>
        <div class="photo-pair">
            <label>Encre <input type="color" id="layer-color"></label>
            <button id="layer-bold" aria-pressed="false">Gras</button>
        </div>
    </div>
    <button class="secondary" id="layer-replace" hidden>Remplacer l’image</button>
    <button class="secondary" id="layer-annotate" hidden>Modifier l’annotation</button>
    <button class="secondary" id="layer-paint" hidden>Dessiner sur ce calque</button>
    <div>
        <label for="layer-scale">Taille <output for="layer-scale" id="layer-size"></output></label>
        <input id="layer-scale" type="range" min="10" max="300" step="1">
    </div>
    <div>
        <label for="layer-opacity">Opacité <output for="layer-opacity" id="layer-opacity-value"></output></label>
        <input id="layer-opacity" type="range" min="0" max="100">
    </div>
    <div class="photo-dimensions">
        <label>Position X<input id="layer-x" type="number" step="1"></label>
        <label>Position Y<input id="layer-y" type="number" step="1"></label>
    </div>
    <small>La photo de fond se modifie dans « Retoucher ». Les calques visibles sont réunis dans la copie téléchargée.</small>
</div>
