<div id="retouch-settings" class="studio-panel" hidden>
    <div class="studio-heading">
        <h2 id="retouch-name">Détourage</h2>
        <button id="retouch-compare" class="text-button" aria-pressed="false" disabled>Voir avant</button>
    </div>
    <div id="retouch-cutout" class="photo-fields">
        <button class="primary" id="cutout-auto">Supprimer l’arrière-plan</button>
        <small>Les fonds unis sont reconnus directement. Le modèle se charge au premier détourage d’une photo et fonctionne sur votre appareil.</small>
        <div id="edge-row" hidden>
            <label for="cutout-edge">Découpe <output id="edge-value" for="cutout-edge"></output></label>
            <input id="cutout-edge" type="range" min="-22" max="22" value="0">
        </div>
        <div class="photo-pair">
            <button id="cutout-remove" aria-pressed="true">Effacer</button>
            <button id="cutout-keep" aria-pressed="false">Restaurer</button>
        </div>
    </div>
    <div id="repair-options" hidden>
        <div class="photo-pair">
            <button id="repair-auto" aria-pressed="true">Automatique</button>
            <button id="repair-pick" aria-pressed="false">Choisir le fond</button>
        </div>
        <small id="repair-help" role="status"></small>
        <div class="photo-pair">
            <button id="repair-paint" aria-pressed="true">Effacer</button>
            <button id="repair-restore" aria-pressed="false" disabled>Restaurer</button>
        </div>
    </div>
    <div id="retouch-brush">
        <label for="retouch-width">Diamètre <output for="retouch-width" id="retouch-size"></output></label>
        <input id="retouch-width" type="range" min="2" max="250" value="45">
        <button class="text-button" id="retouch-back" disabled>Annuler le dernier trait</button>
    </div>
    <div id="retouch-zone" hidden>
        <label for="retouch-strength"><span id="zone-label">Rayon du flou</span> <output for="retouch-strength" id="retouch-amount"></output></label>
        <input id="retouch-strength" type="range" min="3" max="120" value="26">
        <small>Passez du flou à la mosaïque pour comparer. Tracer une autre zone valide la précédente. Pour masquer des données sensibles, utilisez un rectangle opaque.</small>
    </div>
    <div id="retouch-tones" class="photo-fields" hidden>
        <div class="photo-looks" role="group" aria-label="Styles photo">
            @foreach(['clear'=>'Éclat','sun'=>'Soleil','ocean'=>'Océan','print'=>'Noir et blanc','film'=>'Vintage','night'=>'Nuit'] as $preset => $label)
                <button data-look="{{ $preset }}" aria-pressed="false"><canvas width="156" height="90" aria-hidden="true"></canvas>{{ $label }}</button>
            @endforeach
        </div>
        <div id="look-dose" hidden>
            <label for="look-strength">Intensité du style <output id="look-value"></output></label>
            <input id="look-strength" type="range" min="0" max="100" value="100">
        </div>
        @foreach(['light'=>'Luminosité','contrast'=>'Contraste','saturation'=>'Saturation','warmth'=>'Température','shadows'=>'Ombres','highlights'=>'Hautes lumières','vignette'=>'Vignettage','sharp'=>'Netteté'] as $setting => $title)
            <div>
                <label for="tone-{{ $setting }}">{{ $title }} <output id="tone-{{ $setting }}-value" for="tone-{{ $setting }}"></output></label>
                <input data-tone="{{ $setting }}" id="tone-{{ $setting }}" type="range" min="{{ in_array($setting, ['sharp','vignette']) ? 0 : -100 }}" max="100" value="0">
            </div>
        @endforeach
    </div>
    <small id="retouch-status" role="status"></small>
    <div class="photo-pair">
        <button class="secondary" id="retouch-reset">Réinitialiser</button>
        <button class="primary" id="retouch-apply" disabled>Appliquer</button>
    </div>
    <small>Changer d’outil applique la retouche à la photo. Utilisez ↶ pour l’annuler. Les calques ajoutés restent indépendants.</small>
</div>
