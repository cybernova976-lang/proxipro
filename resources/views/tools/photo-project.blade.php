<dialog id="project-dialog" aria-labelledby="project-title" data-library="{{ route('pro.creations.index') }}"
        data-create="{{ route('ads.create') }}" data-owner="{{ auth()->id() }}">
    <div class="project-head">
        <h2 id="project-title">Enregistrer ma création</h2>
        <button id="project-close" aria-label="Fermer" type="button">×</button>
    </div>
    <div class="project-content">
        <div class="project-review">
            <canvas id="project-preview" aria-label="Aperçu de votre visuel"></canvas>
            <small id="project-summary"></small>
        </div>
        <div id="project-account" hidden>
            <h3>Gardez cet onglet ouvert</h3>
            <p>Identifiez-vous dans le nouvel onglet, puis revenez ici. Votre création reste sur cet appareil jusqu’à votre confirmation.</p>
            <div class="project-links">
                <a class="primary" href="{{ route('login', ['from_tool'=>'photo-editor']) }}" target="_blank" rel="noopener">Se connecter ↗</a>
                <a class="secondary" href="{{ route('register', ['from_tool'=>'photo-editor']) }}" target="_blank" rel="noopener">Créer un compte ↗</a>
            </div>
            <button type="button" class="text-button" id="project-refresh">Je suis connecté, continuer →</button>
        </div>
        <div id="project-form" hidden>
            <small id="project-user"></small>
            <label for="project-name">Nom de la création</label>
            <input id="project-name" maxlength="100" type="text" autocomplete="off" required>
            <label class="copy-check" id="project-fork-row" hidden>
                <input type="checkbox" id="project-fork"> Enregistrer une nouvelle copie
            </label>
            <div id="project-destinations" hidden>
                <label for="project-target">Où publier votre visuel ?</label>
                <select id="project-target"></select>
                <div id="project-caption-row" hidden>
                    <label for="project-caption">Légende du profil (facultative)</label>
                    <input type="text" id="project-caption" maxlength="140" placeholder="Décrivez votre réalisation">
                </div>
                <small id="project-guidance"></small>
                <a id="project-profile" href="{{ route('profile.edit') }}" target="_blank" rel="noopener" hidden>Gérer mes réalisations ↗</a>
            </div>
            <p class="project-note" id="project-note"></p>
            <button type="button" class="primary" id="project-confirm">Enregistrer dans mon espace</button>
        </div>
    </div>
    <p id="project-status" role="status" hidden></p>
    <div id="project-done" hidden>
        <a id="project-view" class="primary">Voir ma publication</a>
        <button type="button" id="project-continue" class="secondary">Continuer à modifier</button>
    </div>
    <a id="project-library" href="{{ route('pro.creations.index') }}">Mes créations dans l’Espace Pro →</a>
</dialog>
