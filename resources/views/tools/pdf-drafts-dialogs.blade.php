<dialog id="pf-login-dialog" aria-labelledby="pf-login-title">
    <h2 id="pf-login-title">Retrouver mon {{ $editing ? 'PDF' : 'formulaire' }} sur mes appareils</h2>
    <p id="pf-login-info">Connectez-vous au même compte Prokejem sur vos deux appareils.</p>
    <div class="pf-dialog-buttons">
        <button type="button" id="pf-login-cancel">Fermer</button>
        <a class="secondary" href="{{ route('register', ['continue'=>$tool,'from_tool'=>$tool]) }}">Créer un compte</a>
        <a class="primary" href="{{ route('login', ['continue'=>$tool,'from_tool'=>$tool]) }}">Se connecter</a>
    </div>
</dialog>
<dialog id="pf-storage-dialog" aria-labelledby="pf-storage-title">
    <h2 id="pf-storage-title">Sauvegarde sur cet appareil</h2>
    <p id="pf-storage-description"></p>
    <div class="pf-dialog-buttons">
        <button type="button" id="pf-storage-cancel">Annuler</button>
        <button type="button" class="primary" id="pf-storage-confirm"></button>
    </div>
</dialog>
