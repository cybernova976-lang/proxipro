<form id="photo-blank" class="photo-fields">
    <h2>Toile vierge</h2>
    <div class="photo-dimensions">
        <label>Largeur (px)<input id="blank-w" type="number" inputmode="numeric" min="1" max="5400" value="1080" required></label>
        <span aria-hidden="true">×</span>
        <label>Hauteur (px)<input id="blank-h" type="number" inputmode="numeric" min="1" max="5400" value="1080" required></label>
    </div>
    <div class="blank-paper">
        <label>Fond <input type="color" value="#ffffff" id="blank-color"></label>
        <label><input id="blank-transparent" type="checkbox"> Transparent</label>
    </div>
    <small id="blank-info" role="status">10 mégapixels maximum</small>
    <button class="secondary" id="blank-create" disabled>Créer une toile</button>
</form>
