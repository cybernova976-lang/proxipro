{{--
    Ce que le document portera comme identité d'émetteur : exactement ce que le
    membre a renseigné (User::commercialIdentitySnapshot). Sans SIRET renseigné,
    aucun numéro n'est ajouté ; l'absence de SIRET ne bloque pas les documents offerts.
    Paramètre : $documentLabel (« ce devis », « cette facture »).
--}}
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
        Aucun SIRET n’est renseigné : aucun numéro d’immatriculation n’y figurera.
        Ajoutez celui de votre établissement dans le formulaire.
    @endif
    <a href="{{ $pkEditUrl }}">Modifier mes informations</a>
</details>
