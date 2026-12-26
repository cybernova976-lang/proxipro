<details class="action">
    <summary>{{ $label }}</summary>
    <form method="post" action="{{ route('principal.manage') }}">
        @csrf
        <input type="hidden" name="action" value="{{ $action }}">
        @isset($reference)<input type="hidden" name="id" value="{{ $reference }}">@endisset
        <p>{{ $help }}</p>
        @if($action !== 'block' && !$enabled)
            <label>Mot de passe actuel de Prokejem
                <input name="security_password" type="password" autocomplete="current-password" required>
            </label>
        @elseif($action !== 'block')
            <label>Code de l’application {{ $action === 'replace' ? 'ou code de secours' : '' }}
                <input name="factor" type="text" autocomplete="one-time-code" maxlength="32" @if($action !== 'replace') inputmode="numeric" pattern="[0-9]{6}" @endif required>
            </label>
        @endif
        <button class="{{ in_array($action, ['block','all','revoke']) ? 'red' : '' }}">{{ $label }}</button>
    </form>
</details>
