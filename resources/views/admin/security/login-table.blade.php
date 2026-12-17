<div class="security-login-list" @if($logins->count() > 10) tabindex="0" role="region" aria-label="Historique des connexions de {{ $profile->name }}" @endif>
    <table data-no-stack>
        <caption class="visually-hidden">Connexions réussies de {{ $profile->name }}, de la plus récente à la plus ancienne</caption>
        <thead><tr><th scope="col">Date et heure</th><th scope="col">Moyen de connexion</th></tr></thead>
        <tbody>
            @foreach($logins as $login)
                @php($time = \Carbon\CarbonImmutable::parse($login->occurred_at, 'UTC')->timezone('Indian/Mayotte'))
                <tr>
                    <td><time datetime="{{ $time->toIso8601String() }}"><span>{{ $time->format('d/m/Y') }}</span> <span>{{ $time->format('H:i:s') }}</span></time></td>
                    <td>{{ \App\Support\AccountSecurityActivity::METHODS[$login->method] ?? 'Moyen non renseigné' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
