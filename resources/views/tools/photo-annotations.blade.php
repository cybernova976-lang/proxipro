<section class="studio-panel" id="annotation-settings" hidden>
    <div class="studio-heading" id="art-heading">
        <svg class="art-grabber" viewBox="0 0 14 24" aria-hidden="true"><path d="M4 5h.1M10 5h.1M4 12h.1M10 12h.1M4 19h.1M10 19h.1"/></svg>
        <h2 id="art-title">Annotations</h2>
        <button id="art-done" type="button">Terminé</button>
        <button id="art-favorite" aria-label="Mémoriser ce style" title="Mémoriser ce style pour les prochains dessins">☆ Favori</button>
        <button id="art-detach" type="button" aria-pressed="false" title="Détacher les réglages" aria-label="Détacher les réglages">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 5H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-5M10 14 21 3m-8 0h8v8"/></svg>
        </button>
    </div>
    <small id="art-help">Touchez une annotation pour la modifier ou choisissez un outil.</small>
    <div id="art-nudge" role="group" aria-label="Déplacer précisément" hidden>
        <button data-nudge="-1,0" aria-label="Vers la gauche">←</button>
        <button data-nudge="0,-1" aria-label="Vers le haut">↑</button>
        <button data-nudge="0,1" aria-label="Vers le bas">↓</button>
        <button data-nudge="1,0" aria-label="Vers la droite">→</button>
        <select id="art-increment" aria-label="Pas de déplacement"><option value="1">1 px</option><option value="5">5 px</option><option value="10">10 px</option></select>
    </div>
    <div id="set-arrange" hidden>
        <strong>Aligner</strong>
        <div class="art-arrange">
            @foreach(['x-0'=>'Gauche','x-0.5'=>'Centre','x-1'=>'Droite','y-0'=>'Haut','y-0.5'=>'Milieu','y-1'=>'Bas'] as $action=>$title)
                <button data-arrange="{{ $action }}">{{ $title }}</button>
            @endforeach
        </div>
        <strong>Espacer régulièrement</strong>
        <div class="photo-pair">
            <button data-arrange="x-spread">↔ Horizontal</button>
            <button data-arrange="y-spread">↕ Vertical</button>
        </div>
        <small>Pour répartir les espaces, sélectionnez au moins trois objets.</small>
    </div>
    <div id="art-options">
        <div id="art-variants" role="group" aria-label="Styles"></div>
        <div id="art-pattern" role="group" aria-label="Type de trait" hidden>
            <span>Trait</span>
            @foreach(['solid'=>'Continu','dash'=>'Tirets','dot'=>'Pointillés'] as $value=>$name)
                <button type="button" data-pattern="{{ $value }}" aria-label="{{ $name }}" title="{{ $name }}">
                    <svg viewBox="0 0 32 10" aria-hidden="true"><path d="M2 5h28"/></svg>
                </button>
            @endforeach
        </div>
        <div id="art-step">
            <label>Numéro <input type="number" data-prop="number" min="1" max="999" step="1"></label>
            <button id="art-restart">Repartir à 1</button>
        </div>
        <div id="art-caption">
            <label for="art-text">Texte de l’annotation</label>
            <textarea maxlength="400" id="art-text" rows="2" placeholder="Écrivez ici"></textarea>
            <div class="art-row">
                <select data-prop="font" aria-label="Police de l’annotation">
                    <option value="sans">Arial</option><option value="serif">Georgia</option><option value="round">Trebuchet MS</option>
                    <option value="mono">Courier New</option><option value="script">Segoe Print</option>
                </select>
                <input type="number" data-prop="fontSize" min="6" max="480" aria-label="Taille maximale du texte">
            </div>
            <div class="art-row">
                <button data-flag="bold" aria-label="Gras"><strong>G</strong></button>
                <button data-flag="italic" aria-label="Italique"><i>I</i></button>
                <button data-flag="underline" aria-label="Souligné"><u>S</u></button>
                <select data-prop="align" aria-label="Alignement">
                    <option value="left">Gauche</option><option value="center">Centré</option><option value="right">Droite</option>
                </select>
            </div>
        </div>
        <div class="art-row">
            <label><span id="art-color-name">Couleur</span> <input type="color" data-prop="color"></label>
            <label id="art-ink">Texte <input type="color" data-prop="ink"></label>
            <label id="art-fill"><input type="checkbox" data-prop="fill"> Remplir</label>
        </div>
        <div id="art-colors">
            @foreach(['#ed3144','#ff8634','#ffda32','#9bd53d','#059669','#00b9e8','#2563eb','#6547e7','#182039','#ffffff'] as $color)
                <button data-art-color="{{ $color }}" style="--art-color:{{ $color }}" aria-label="Couleur {{ $color }}"></button>
            @endforeach
        </div>
        @foreach(['zoom'=>['Grossissement',1.25,8,.25],'size'=>['Épaisseur',1,120,1],'opacity'=>['Opacité',1,100,1],
            'fillOpacity'=>['Opacité du fond',0,100,1],'shadow'=>['Ombre',0,100,1],
            'halo'=>['Contour du texte',0,20,1],'glow'=>['Lueur du texte',0,60,1]] as $key=>[$title,$min,$max,$step])
            <div class="art-slider" id="art-{{ $key }}">
                <label for="art-value-{{ $key }}">{{ $title }} <output></output></label>
                <button type="button" data-adjust="-1" aria-label="Diminuer · {{ $title }}">−</button>
                <input id="art-value-{{ $key }}" data-prop="{{ $key }}" type="range" min="{{ $min }}" max="{{ $max }}" step="{{ $step }}">
                <button type="button" data-adjust="1" aria-label="Augmenter · {{ $title }}">+</button>
            </div>
        @endforeach
        <label id="art-glow-color">Contour et lueur <input type="color" data-prop="glowColor"></label>
        <div id="art-focus" hidden>
            <label for="art-value-focus">Assombrir autour <output></output></label>
            <input id="art-value-focus" type="range" min="0" max="90" value="0" data-prop="focus">
        </div>
        <div class="art-row" id="art-gradient">
            <label><input type="checkbox" data-prop="gradient"> Dégradé</label>
            <label id="art-end">Fin <input type="color" data-prop="endColor" value="#6935ec"></label>
        </div>
        <div class="art-row art-reset">
            <button type="button" id="art-default">Par défaut</button>
            <button type="button" id="art-restore">Reprendre le favori</button>
        </div>
    </div>
    <small id="art-status" role="status"></small>
</section>
