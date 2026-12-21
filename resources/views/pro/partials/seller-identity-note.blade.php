@php
    $pkSellerName = $user->company_name ?: $user->name;
    $pkEditUrl = $user->isProfessionnel() || $user->isServiceProvider() ? route('pro.account-status') : route('profile.edit');
@endphp
<details class="ce-profile" data-seller-identity-note>
    <summary>Coordonnées du compte · {{ $pkSellerName }}</summary>
    <p>Les informations ci-dessous servent à préremplir {{ $documentLabel }}. Les changements effectués dans le formulaire restent propres au document.</p>
    @if(filled($user->siret))
        SIRET du compte · {{ $user->siret }}.
    @else
        Indiquez le SIRET de votre établissement avant l’émission.
    @endif
    <a href="{{ $pkEditUrl }}">Modifier mes informations</a>
</details>
