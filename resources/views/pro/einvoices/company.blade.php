@extends('pro.einvoices.layout')
@section('workspace')
@php
    $labels = \App\Models\SuperPdpConnection::LABELS;
    $lines = $ready ? $link->addresses : null;
@endphp
<div class="fx-head">
    <h1>Mon accès à SUPER&nbsp;PDP</h1>
    <span class="fx-state {{ $sending ? '' : 'alerted' }}">{{ $sending ? 'Envoi disponible' : 'Envoi réel fermé' }}</span>
</div>
<div class="fx-grid">
    <section class="fx-card fx-tint" aria-labelledby="fx-next">
        <div class="fx-kicker" id="fx-next">Votre prochaine étape</div>
        @switch($step)
            @case('identity')
                <h2>Complétez votre profil professionnel</h2>
                <p>Indiquez le SIRET à 14 chiffres de votre établissement pour identifier l’entreprise qui émet vos factures.</p>
                <div class="fx-actions"><a class="fx-btn" href="{{ route('pro.account-status') }}#siret">Renseigner mon SIRET →</a></div>
                @unless($available)<small>L’activation de SUPER PDP reste réservée aux entreprises pilotes.</small>@endunless
                @break
            @case('preview')
                <h2>Essayez avec une facture fictive</h2>
                <p>Découvrez comment vérifier le destinataire et suivre une facture. Vous pouvez déjà préparer vos fichiers Factur-X. L’envoi réel reste réservé aux entreprises pilotes.</p>
                <div class="fx-actions">
                    <a class="fx-btn" href="{{ route('pro.einvoices.index',['tab'=>'demo']) }}">Essayer sur un exemple →</a>
                    <a class="fx-btn alt" href="{{ route('pro.einvoices.index') }}">Préparer une facture</a>
                </div>
                @break
            @case('authorize')
                <h2>Relier mon entreprise</h2>
                <p>Vérifiez l’entreprise ci-dessous. SUPER PDP vous demandera de confirmer votre identité et votre autorisation. Vous reviendrez ensuite sur Prokejem.</p>
                <div class="fx-receipt">
                    <strong>{{ $user->company_name ?: 'Mon établissement' }}</strong>
                    <small>SIRET {{ $user->siret }}</small>
                </div>
                <form method="post" class="fx-stack" action="{{ route('pro.einvoices.partner.start') }}">@csrf
                    <label class="fx-check"><input type="checkbox" name="consent" required> Je représente cette entreprise et j’autorise sa connexion à Prokejem.</label>
                    <div>
                        <label class="fx-check"><input type="checkbox" name="reception" value="1" aria-describedby="fx-optional"> Examiner aussi la réception</label>
                        <small id="fx-optional">Facultatif. Si vos factures arrivent déjà sur une autre plateforme, laissez cette case vide.</small>
                    </div>
                    <button class="fx-btn">Continuer sur SUPER PDP →</button>
                    <small>Cette connexion n’envoie aucune facture.</small>
                </form>
                @break
            @case('readonly')
                <h2>Consultez vos documents</h2>
                <p>Votre accès est en lecture seule. Vous pouvez récupérer vos documents et consulter leur historique.</p>
                <div class="fx-actions"><a class="fx-btn" href="{{ route('pro.einvoices.index') }}">Retrouver mes documents →</a></div>
                @break
            @case('suspended')
                <h2>Connexion à vérifier</h2>
                <p>La connexion à SUPER PDP est suspendue ou ne correspond plus à votre compte. Vérifiez le SIRET et l’autorisation associée avant de la retirer.</p>
                <div class="fx-actions"><a class="fx-btn" href="{{ route('pro.account-status') }}">Vérifier mon profil →</a></div>
                @break
            @case('send')
            @case('prepare')
                <h2>{{ $sending ? 'Choisissez la facture à envoyer' : 'Vérifiez votre destinataire' }}</h2>
                <p>Ouvrez une facture émise et vérifiez l’adresse de facturation de votre client dans l’annuaire.
                    {{ $sending ? 'Vous devrez ensuite confirmer chaque dépôt.' : 'Vous pourrez confirmer l’envoi dès son ouverture.' }}</p>
                <div class="fx-actions"><a class="fx-btn" href="{{ route('pro.einvoices.index') }}">Mes factures →</a></div>
                @break
            @default
                @if($step === 'review')
                    <h2>Dossier en cours d’examen</h2>
                    <p>SUPER PDP examine votre dossier. Actualisez son état après leur réponse.</p>
                @elseif($step === 'failed')
                    <h2>Un contrôle a été refusé</h2>
                    <p>Consultez le motif chez SUPER PDP et corrigez votre dossier avant d’actualiser les vérifications.</p>
                @else
                    <h2>Terminez la vérification</h2>
                    <p>Ouvrez SUPER PDP pour compléter votre dossier, puis revenez ici pour actualiser les vérifications.</p>
                @endif
                <div class="fx-actions">
                    @unless($step === 'review')<a class="fx-btn" href="https://www.superpdp.tech/app" target="_blank" rel="noopener noreferrer">Ouvrir SUPER PDP ↗</a>@endunless
                    <form method="post" action="{{ route('pro.einvoices.partner.check') }}">@csrf
                        <button class="fx-btn {{ $step === 'review' ? '' : 'alt' }}">Actualiser les vérifications</button>
                    </form>
                </div>
        @endswitch
        @if($link)
            <details>
                <summary>Gérer la connexion</summary>
                <div class="fx-actions">
                    @if($ready && ! $readonly)
                        <form method="post" action="{{ route('pro.einvoices.partner.check') }}">@csrf<button class="fx-btn alt">Actualiser les vérifications</button></form>
                    @endif
                    @unless(in_array($step, ['failed', 'verify'], true))
                        <a href="https://www.superpdp.tech/app" target="_blank" rel="noopener noreferrer">Ouvrir SUPER PDP ↗</a>
                    @endunless
                </div>
                <p>Déconnecter mon entreprise coupe l’accès de Prokejem. Vos copies sont conservées et vos adresses de réception restent gérées chez SUPER PDP.</p>
                <form class="fx-stack" method="post" action="{{ route('pro.einvoices.partner.disconnect') }}">@csrf
                    <label class="fx-check"><input type="checkbox" name="confirm" required> Je souhaite retirer cette autorisation.</label>
                    <button class="fx-btn alt">Révoquer l’accès</button>
                </form>
            </details>
        @endif
    </section>
    <section class="fx-card">
        <h2>Mon dossier d’envoi</h2>
        <ol class="fx-steps">
            <li @class(['done' => $siren])>
                <div><strong>{{ $user->company_name ?: 'Profil professionnel' }}</strong>
                    @if($siren)
                        <p>SIRET {{ $user->siret }}</p>
                        <small>SIREN {{ $siren }}</small>
                        <a href="{{ route('pro.account-status') }}">Vérifier mon profil →</a>
                    @else
                        <p>SIRET à compléter</p>
                    @endif
                </div>
            </li>
            <li @class(['done' => $ready])>
                <div><strong>Identité et autorisation</strong>
                    @if($current)
                        <p>Identité du représentant · {{ $labels[$link->identity_status] }}</p>
                        <p>Autorisation de l’entreprise · {{ $labels[$link->company_status] }}</p>
                        @if($link->checked_at)<small>Contrôle du {{ $link->checked_at->timezone('Europe/Paris')->format('d/m/Y à H:i') }} (Paris)</small>@endif
                    @else
                        <p>{{ $link ? 'Accès suspendu' : 'Entreprise non reliée à SUPER PDP' }}</p>
                    @endif
                </div>
            </li>
            <li @class(['done' => $sending])>
                <div><strong>Envoi des factures</strong>
                    <p>{{ $sending ? 'Disponible sur confirmation de chaque facture.' : 'Aucune facture ne partira de Prokejem pour le moment.' }}</p>
                </div>
            </li>
        </ol>
    </section>
</div>
<div class="fx-grid">
    <section class="fx-card">
        <h2>Réception des factures fournisseurs</h2>
        <p>Vous pouvez conserver votre plateforme actuelle. Le choix de réception est indépendant de l’envoi.</p>
        @if($ready)
            @if($lines === null)
                <p>Annuaire indisponible. Actualisez les vérifications dans « Gérer la connexion ».</p>
            @else
                @forelse($lines as $id => $state)
                    <p>{{ ['active' => 'Adresse active', 'pending' => 'Activation en attente', 'error' => 'Adresse à corriger'][$state] }}</p>
                    <code>{{ $id }}</code>
                @empty
                    <p>Aucune adresse de réception trouvée chez SUPER PDP.</p>
                @endforelse
            @endif
            @if(\App\Services\EInvoicing\PartnerInbox::open($link))
                <a href="{{ route('pro.einvoices.index',['tab'=>'inbox']) }}">Accéder aux factures fournisseurs →</a>
            @elseif(! $link->request_reception)
                <small>Votre autorisation porte uniquement sur l’envoi.</small>
            @else
                <small>La relève des originaux dans Prokejem reste fermée.</small>
            @endif
        @endif
    </section>
    <div class="fx-stack">
        <section class="fx-card">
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
