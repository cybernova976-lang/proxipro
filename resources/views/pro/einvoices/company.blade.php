@extends('pro.einvoices.layout')
@section('workspace')
@php
    $labels = \App\Models\SuperPdpConnection::LABELS;
    $lines = $link?->addresses;
    $current = $link && ! $link->disabled_at && $link->siren === $siren && $available;
    $sending = $ready && config('einvoicing.partner.send') === true && ! $readonly;
@endphp
<div class="fx-head">
    <div><h1>Mon entreprise et SUPER PDP</h1><p>Vérifiez qui peut envoyer vos factures et où vos fournisseurs doivent les adresser.</p></div>
</div>
<div class="fx-grid">
    <section class="fx-card">
        <h2>Mon dossier</h2>
        <ol class="fx-steps">
            <li @class(['done' => $siren])>
                <div><strong>{{ $user->company_name ?: 'Profil professionnel' }}</strong>
                    @if($siren)
                        <p>SIRET {{ $user->siret }}</p>
                        <small>Le SIREN {{ $siren }} identifie votre entreprise.</small>
                    @else
                        <p>Renseignez le SIRET à 14 chiffres de votre établissement dans votre profil professionnel.</p>
                    @endif
                    <a href="{{ route('pro.account-status') }}">Vérifier mon statut et mon SIRET →</a>
                </div>
            </li>
            <li @class(['done' => $ready])>
                <div><strong>Identité et autorisation</strong>
                    @if($current)
                        <p>Identité du représentant · {{ $labels[$link->identity_status] }}<br>Autorisation de l’entreprise · {{ $labels[$link->company_status] }}</p>
                        @if($ready)<small>{{ $link->company_name }} · SIREN {{ $link->siren }}</small>@endif
                    @elseif($link)
                        <p>Accès suspendu. Vérifiez le SIRET du profil et l’autorisation associée.</p>
                    @else
                        <p>SUPER PDP vérifie votre identité et votre droit à agir pour cette entreprise.</p>
                    @endif
                </div>
            </li>
            <li @class(['done' => $ready && in_array('active', $lines ?? [], true)])>
                <div><strong>Réception dans l’annuaire</strong>
                    @if($ready && $lines !== null)
                        @forelse($lines as $id => $state)
                            <p>{{ ['active' => 'Adresse active', 'pending' => 'Activation en attente', 'error' => 'Adresse à corriger'][$state] }}</p>
                            <code>{{ $id }}</code>
                        @empty
                            <p>Aucune adresse de réception trouvée chez SUPER PDP. Si vous recevez déjà vos factures ailleurs, conservez votre choix.</p>
                        @endforelse
                        <a href="{{ route('pro.einvoices.index',['tab'=>'inbox']) }}">Accéder aux factures fournisseurs →</a>
                    @else
                        <p>{{ $ready ? 'État indisponible. Actualisez les vérifications.' : 'Vous pouvez conserver votre plateforme actuelle. La réception chez SUPER PDP est facultative.' }}</p>
                    @endif
                </div>
            </li>
        </ol>
    </section>
    <div class="fx-stack">
        <section class="fx-card fx-tint">
            <div class="fx-kicker">Facturation électronique</div>
            @if($link)
                <h2>{{ $sending ? 'Envoi disponible' : ($ready ? 'Entreprise vérifiée' : 'Activation à compléter') }}</h2>
                @if($ready)
                    <p>{{ $readonly ? 'Votre dossier reste consultable en lecture seule.' : ($sending ? 'Ouvrez une facture émise pour vérifier son destinataire et confirmer son envoi.' : 'Vous pouvez vérifier le destinataire de vos factures. Le dépôt réel reste fermé.') }}</p>
                @elseif(! $current)
                    <p>L’accès est désactivé. Vous pouvez retirer cette connexion sans supprimer vos factures.</p>
                @elseif(in_array('failed', [$link->company_status, $link->identity_status], true))
                    <p>Un contrôle a été refusé. Consultez votre dossier chez SUPER PDP avant de réessayer.</p>
                @elseif(in_array('needs_review', [$link->company_status, $link->identity_status], true))
                    <p>SUPER PDP examine votre dossier. Revenez ici pour actualiser son état.</p>
                @else
                    <p>Terminez la vérification chez SUPER PDP, puis actualisez votre dossier.</p>
                @endif
                @if($link->checked_at)<small>Dernier contrôle d’identité le {{ $link->checked_at->timezone('Europe/Paris')->format('d/m/Y à H:i') }} (Paris)</small>@endif
                <div class="fx-actions">
                    @if($ready)<a class="fx-btn" href="{{ route('pro.einvoices.index') }}">Mes factures →</a>@endif
                    @if($current && ! $readonly)
                        <form method="post" action="{{ route('pro.einvoices.partner.check') }}">@csrf<button class="fx-btn alt">Actualiser les vérifications</button></form>
                    @endif
                    <a href="https://www.superpdp.tech/app" target="_blank" rel="noopener noreferrer">Ouvrir SUPER PDP ↗</a>
                </div>
                <details>
                    <summary>Déconnecter mon entreprise</summary>
                    <p>La connexion à Prokejem sera coupée. Vos copies seront conservées. Pour changer de plateforme de réception, vérifiez aussi vos adresses chez SUPER PDP.</p>
                    <form class="fx-stack" method="post" action="{{ route('pro.einvoices.partner.disconnect') }}">@csrf
                        <label class="fx-check"><input type="checkbox" name="confirm" required> Je souhaite retirer cette autorisation.</label>
                        <button class="fx-btn alt">Révoquer l’accès</button>
                    </form>
                </details>
            @elseif($available && $siren && ! $readonly)
                <h2>Relier mon entreprise</h2>
                <p>Vous allez ouvrir SUPER PDP pour autoriser Prokejem à agir pour votre entreprise. Votre SIREN sera prérempli. Vous reviendrez ici après validation.</p>
                <form method="post" class="fx-stack" action="{{ route('pro.einvoices.partner.start') }}">@csrf
                    <label class="fx-check"><input type="checkbox" name="reception" value="1"> Examiner aussi la réception chez SUPER PDP</label>
                    <small>Vous pourrez choisir une adresse chez SUPER PDP et relever les originaux dans Prokejem. La relève automatique reste facultative.</small>
                    <label class="fx-check"><input type="checkbox" name="consent" required> Je suis habilité à représenter cette entreprise et j’autorise cette connexion.</label>
                    <button class="fx-btn">Continuer sur SUPER PDP →</button>
                </form>
            @else
                <h2>{{ $available ? 'Préparer ma connexion' : 'Ce que je peux déjà faire' }}</h2>
                <p>{{ $available ? 'Vérifiez votre profil et votre accès à la facturation.' : 'L’activation est réservée aux entreprises pilotes. Vous pouvez déjà préparer vos fichiers Factur-X et tester un envoi fictif.' }}</p>
                <div class="fx-actions">
                    <a class="fx-btn" href="{{ route('pro.einvoices.index') }}">Préparer une facture</a>
                    <a class="fx-btn alt" href="{{ route('pro.einvoices.index',['tab'=>'demo']) }}">Essayer sur un exemple</a>
                </div>
            @endif
        </section>
        <section class="fx-card">
            @php($plan = \App\Services\DocumentAccess::for($user))
            <h2>Mon accès Prokejem</h2>
            @if($plan['state'] === 'premium')
                <p>Abonnement actif. Vous pouvez créer et classer vos documents.</p>
            @elseif($plan['state'] === 'trial')
                <p>Essai en cours jusqu’au {{ $plan['end']->timezone('Europe/Paris')->format('d/m/Y à H:i') }} (Paris). Aucun prélèvement automatique à la fin de l’essai.</p>
            @elseif(!$readonly)
                <p>Votre premier enregistrement de dépense démarre un essai de 7 jours sans carte. Après l’essai, vos documents restent consultables et exportables.</p>
            @else
                <p>Lecture seule. Vous pouvez récupérer les originaux et l’export CSV.</p>
            @endif
            <small>L’abonnement Prokejem ne donne pas automatiquement accès aux échanges réels avec SUPER PDP.</small>
            <div class="fx-actions">
                <a class="fx-btn alt" href="{{ route('pro.einvoices.purchases') }}">Mes dépenses</a>
                @if(\App\Support\PlatformFeatures::proSubscriptionsEnabled())<a href="{{ route('pro.subscription') }}">{{ $plan['state'] === 'premium' ? 'Mon abonnement' : 'Voir les abonnements' }} →</a>@endif
            </div>
        </section>
        <section class="fx-card">
            <h2>Mon client utilise une autre plateforme</h2>
            <p>Vous pouvez conserver la vôtre. L’annuaire permet de retrouver son adresse de facturation à partir de son SIREN.</p>
            <a href="{{ url('/outils/facturation-electronique') }}">Voir un exemple étape par étape →</a>
        </section>
    </div>
</div>
@endsection
