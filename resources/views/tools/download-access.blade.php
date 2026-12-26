<dialog id="tool-access" class="ta-modal" aria-labelledby="ta-title" aria-describedby="ta-message"
        data-tool="{{ $tool }}" data-token="{{ csrf_token() }}" data-member="{{ (int) auth()->check() }}"
        data-session="{{ route('tool-download.session', [], false) }}" data-endpoint="{{ route('tool-download.store', [], false) }}">
    <button id="ta-close" type="button" aria-label="Fermer">×</button>
    <div class="ta-icon" aria-hidden="true">
        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12m-5-5 5 5 5-5M4 16v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"/></svg>
    </div>
    <h2 id="ta-title"></h2>
    <p id="ta-message" role="status"></p>
    <div id="ta-auth" class="ta-actions" hidden>
        <a class="primary" target="_blank" rel="noopener" href="{{ route('register', ['from_tool' => $tool, 'reprise' => 1]) }}">Créer mon compte gratuit</a>
        <a class="secondary" target="_blank" rel="noopener" href="{{ route('login', ['from_tool' => $tool, 'reprise' => 1]) }}">J’ai déjà un compte</a>
    </div>
    <a class="primary" id="ta-plans" href="{{ route('pro.subscription', ['from_tool' => $tool]) }}" target="_blank" rel="noopener" hidden>Choisir mon abonnement</a>
    <button id="ta-resume" class="secondary" type="button">Reprendre le téléchargement</button>
    <small id="ta-hint">Gardez cet onglet ouvert. Votre document reste sur cet appareil.</small>
</dialog>
