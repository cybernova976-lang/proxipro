<div id="double-authentification" class="mb-3">
    <small class="{{ $enabled ? 'text-success' : 'text-secondary' }}">{{ $enabled ? 'Activée' : 'Désactivée' }}</small>
    <h2 class="h5 mt-1 fw-bold">Double authentification</h2>
    <p>{{ $enabled ? 'Un code est demandé après votre mot de passe ou votre connexion Google, même sur vos appareils reconnus.' : 'Ajoutez un code à six chiffres sur votre téléphone pour protéger votre compte, même si quelqu’un connaît votre mot de passe.' }}</p>
    <details class="action" @if($errors->has('factor') && in_array(old('action'), ['enable','disable'], true)) open @endif>
        <summary class="fw-semibold {{ $enabled ? 'text-danger' : 'text-primary' }}">{{ $enabled ? 'Désactiver la double authentification' : 'Activer la double authentification' }}</summary>
        <form method="post" action="{{ route('principal.manage') }}" class="mt-2" data-session-logout>
            @csrf
            <input type="hidden" name="action" value="{{ $enabled ? 'disable' : 'enable' }}">
            @if($enabled)
                <p>La désactivation ferme toutes les sessions, oublie les appareils et annule les codes de secours. Vous recevrez une alerte. Vos alertes de connexion restent actives.</p>
            @else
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
