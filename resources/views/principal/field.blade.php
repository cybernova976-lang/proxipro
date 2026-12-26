@if(\App\Services\PrincipalFactor::appliesTo(auth()->user()) && \App\Services\PrincipalFactor::enabled(auth()->user()))
    <label class="d-block my-2">Code de l’application d’authentification
        <input class="form-control" type="text" name="factor" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" @required(!($optional ?? false))>
        <small>{{ ($optional ?? false) ? 'Uniquement pour changer vos coordonnées ou votre pays.' : 'Utilisez un nouveau code à six chiffres.' }}</small>
    </label>
    @error('factor')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
@elseif(\App\Services\PrincipalFactor::appliesTo(auth()->user()) && !($passwordForm ?? false))
    <label class="d-block my-2">Mot de passe actuel de Prokejem
        <input type="password" class="form-control" name="security_password" autocomplete="current-password" @required(!($optional ?? false))>
        @if($optional ?? false)<small>Uniquement pour changer vos coordonnées ou votre pays.</small>@endif
    </label>
    @error('factor')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
@endif
