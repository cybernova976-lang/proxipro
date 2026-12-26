<div id="double-authentification" class="mb-3">
    <small class="{{ $enabled ? 'text-success' : 'text-secondary' }}">{{ $enabled ? 'Activée' : 'Désactivée' }}</small>
    <h2 class="h5 mt-1 fw-bold">Double authentification</h2>
    @if($enabled)
        <p><strong>{{ $smart ? 'Protection intelligente' : 'Vérification systématique' }}</strong><br>
            {{ $smart ? 'Sur un appareil personnel reconnu, connectez-vous sans code supplémentaire pendant 30 jours. Un nouvel appareil, un changement de navigateur, d’adresse IP ou de pays estimé, ou des échecs récents déclenchent une vérification.' : 'Un code est demandé à chaque connexion, même avec une clé d’accès ou un appareil reconnu.' }}</p>
        <details class="action mb-2" @if(old('action') === 'mode' && $errors->any()) open @endif>
            <summary class="fw-semibold">{{ $smart ? 'Demander un code à chaque connexion' : 'Activer la protection intelligente' }}</summary>
            <form method="post" action="{{ route('principal.manage') }}" class="mt-2">
                @csrf
                <input type="hidden" name="action" value="mode">
                <input type="hidden" name="protection" value="{{ $smart ? 'always' : 'smart' }}">
                <p>Les appareils précédemment reconnus seront oubliés. Vos clés d’accès et vos codes de secours restent valides.</p>
                @unless($smart)
                    <label class="check d-block mb-2"><input type="checkbox" name="trust" value="1"> Reconnaître cet appareil personnel pendant 30 jours</label>
                @endunless
                <label class="d-block mb-2">Mot de passe actuel de Prokejem
                    <input type="password" class="form-control" name="security_password" autocomplete="current-password" required>
                </label>
                <label class="d-block mb-2">Nouveau code de l’application
                    <input type="text" class="form-control" name="factor" inputmode="numeric" pattern="[0-9]{6}" autocomplete="one-time-code" required>
                </label>
                @if(old('action') === 'mode')@error('factor')<p role="alert" class="text-danger">{{ $message }}</p>@enderror @endif
                <button class="btn btn-primary" type="submit">Confirmer le changement</button>
            </form>
        </details>
    @else
        <p>Avec la protection intelligente, un code est demandé sur les appareils inconnus et en cas de connexion inhabituelle. Vous pourrez aussi ajouter une clé d’accès pour vous connecter avec votre empreinte.</p>
    @endif
    <details class="action" @if($errors->has('factor') && in_array(old('action'), ['enable','disable'], true)) open @endif>
        <summary class="fw-semibold {{ $enabled ? 'text-danger' : 'text-primary' }}">{{ $enabled ? 'Désactiver la double authentification' : 'Activer la double authentification' }}</summary>
        <form method="post" action="{{ route('principal.manage') }}" class="mt-2" data-session-logout>
            @csrf
            <input type="hidden" name="action" value="{{ $enabled ? 'disable' : 'enable' }}">
            @if($enabled)
                <p>La désactivation ferme toutes les sessions, oublie les appareils et annule les clés d’accès et les codes de secours. Vous recevrez une alerte. Vos alertes de connexion restent actives.</p>
            @else
                <fieldset class="mb-3">
                    <legend class="h6 fw-bold">Quand vérifier votre identité ?</legend>
                    <label class="d-block mb-2"><input type="radio" name="protection" value="smart" @checked(old('protection', 'smart') === 'smart')> Protection intelligente</label>
                    <label class="d-block mb-2"><input type="radio" name="protection" value="always" @checked(old('protection') === 'always')> À chaque connexion</label>
                </fieldset>
                <p>Préparez votre boîte e-mail et une application d’authentification. Après confirmation du mot de passe, vous quitterez l’administration pour associer votre téléphone. La protection s’active uniquement après vérification du premier code.</p>
            @endif
            <label class="d-block mb-2">Mot de passe actuel de Prokejem
                <input type="password" class="form-control" name="security_password" autocomplete="current-password" required>
            </label>
            @if($enabled)
                <label class="d-block mb-2">Code de l’application ou code de secours
                    <input type="text" class="form-control" name="factor" maxlength="32" autocomplete="one-time-code" required>
                </label>
            @endif
            @if(in_array(old('action'), ['enable','disable'], true))
                @error('factor')<p role="alert" class="text-danger">{{ $message }}</p>@enderror
            @endif
            <button type="submit" class="btn {{ $enabled ? 'btn-danger red' : 'btn-primary' }}">{{ $enabled ? 'Confirmer la désactivation' : 'Associer mon téléphone' }}</button>
        </form>
    </details>
</div>
