<section id="cles">
    <small>Connexion rapide</small>
    <h2>Empreinte et clés d’accès</h2>
    <p>Utilisez l’empreinte, la reconnaissance faciale ou le code de déverrouillage de votre appareil à la place du mot de passe. Prokejem ne reçoit aucune donnée biométrique.</p>
    <p>{{ $smart ? 'Sur un appareil inconnu ou si la connexion change, confirmez aussi avec votre application. Vous pouvez également utiliser votre clé après votre mot de passe.' : 'En mode systématique, le code de votre application reste obligatoire après la clé.' }}</p>
    @foreach($keys as $key)
        <article>
            <strong>{{ $key->label }}</strong>
            <p>Ajoutée le {{ $time($key->created_at) }}<br>
                {{ $key->last_used_at ? 'Dernière utilisation le '.$time($key->last_used_at) : 'Pas encore utilisée' }}</p>
            <details class="action">
                <summary>Retirer cette clé</summary>
                <form method="post" action="{{ route('principal.manage') }}">
                    @csrf
                    <input type="hidden" name="action" value="remove_key">
                    <input type="hidden" name="id" value="{{ $key->id }}">
                    <p>Cette clé ne donnera plus accès à Prokejem. Toutes les sessions seront fermées et les appareils reconnus seront oubliés.</p>
                    <label>Mot de passe actuel<input name="security_password" type="password" autocomplete="current-password" required></label>
                    <label>Code de l’application<input type="text" name="factor" inputmode="numeric" pattern="[0-9]{6}" autocomplete="one-time-code" required></label>
                    <button class="red">Retirer et me déconnecter</button>
                </form>
            </details>
        </article>
    @endforeach
    @if($keys->count() < 8)
        <details class="action" @if($keys->isEmpty()) open @endif>
            <summary>Ajouter une clé d’accès</summary>
            <form method="post" action="{{ route('principal.manage') }}" data-key="register" data-options="{{ route('principal.key.options') }}" data-verify="{{ route('principal.key.verify') }}">
                @csrf
                <label>Nom de l’appareil<input type="text" name="label" placeholder="Mon téléphone" maxlength="60" required></label>
                <label>Mot de passe actuel de Prokejem<input type="password" name="security_password" autocomplete="current-password" required></label>
                <label>Nouveau code de l’application
                    <span>Si vous venez d’utiliser un code, attendez le suivant.</span>
                    <input name="factor" type="text" inputmode="numeric" pattern="[0-9]{6}" autocomplete="one-time-code" required>
                </label>
                <button type="submit" hidden>Enregistrer ma clé d’accès</button>
                <p role="status" aria-live="polite" hidden></p>
                <noscript>Activez JavaScript pour enregistrer une clé.</noscript>
            </form>
        </details>
    @endif
    @if($keys->isNotEmpty())
        <p><a href="{{ route('login', ['cle' => 1]) }}">Lien de connexion par clé</a> à conserver dans vos favoris, notamment sur un nouveau navigateur.</p>
    @endif
</section>
