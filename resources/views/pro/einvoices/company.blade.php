@extends('pro.einvoices.layout')
@section('workspace')
@if(!$user->isAdmin() && $user->email_verified_at && \App\Services\EInvoicing\OperationApproval::enforced())
    <div style="text-align:right"><a href="#alertes">Mes alertes de validation ↓</a></div>
@endif
@php
    $labels = \App\Models\SuperPdpConnection::LABELS;
    $lines = $ready ? $link->addresses : null;
    $resume = in_array($journey?->stage, ['started','expired','cancelled','interrupted'], true);
    $canCollect = $receiving && in_array('active', $lines ?? [], true);
    $milestone = ! $siren ? 1 : (! $available ? 2 : (! $current ? 3 : ($ready ? (($sending || $canCollect) ? 6 : 5) : 4)));
@endphp
<div class="fx-head">
    <h1>Mon accès à SUPER&nbsp;PDP</h1>
    <span class="fx-state {{ $sending ? '' : 'alerted' }}">{{ $sending ? 'Envoi disponible' : 'Envoi réel fermé' }}</span>
</div>
@unless($plan['readonly'])
    <ol class="fx-journey" aria-label="Raccordement de l’entreprise">
        @foreach([1 => 'Profil', 2 => 'Accès', 3 => 'Connexion', 4 => 'Vérification', 5 => 'Activation'] as $i => $title)
            <li @class(['passed' => $i < $milestone]) @if($i === $milestone) aria-current="step" @endif>
                <span aria-hidden="true">{{ $i < $milestone ? '✓' : $i }}</span>
                @if($i < $milestone)<span class="visually-hidden">Terminé · </span>@endif{{ $title }}
            </li>
        @endforeach
    </ol>
@endunless
@if(config('einvoicing.controlled') && $ready && ($privatePilot || $publisher))
    <section class="fx-card">
        <div class="fx-kicker">Production contrôlée · SIREN {{ $siren }}</div>
        <h2>{{ ($sending || $receiving) ? 'Vos autorisations d’échange' : ($link->controlled_ref ? 'Votre demande de passage en production' : 'Passer aux échanges réels') }}</h2>
        <p>L’administration autorise chaque sens. Vous confirmez chaque envoi. La relève et les déclarations programmées demandent votre accord séparé.</p>
        @if(!$link->request_reception)
            <p>Votre connexion actuelle ne prévoit pas la réception. Pour recevoir, une nouvelle connexion avec la réception demandée sera nécessaire. Ne modifiez pas l’annuaire pour effectuer un essai.</p>
        @endif
        <form class="fx-stack" method="post" action="{{ route('pro.einvoices.partner.consent') }}">
            @csrf
            <input type="hidden" name="connection" value="{{ $link->id }}">
            <label class="fx-check"><input name="confirm" type="checkbox" required>
                {{ $link->controlled_ref ? 'Je veux fermer les échanges de cet espace.' : 'Je demande l’ouverture contrôlée des échanges pour mon entreprise.' }}
            </label>
            <button class="fx-btn" name="choice" value="{{ $link->controlled_ref ? 'stop' : 'request' }}">{{ $link->controlled_ref ? 'Revenir en vérification seule' : 'Demander la production contrôlée' }}</button>
        </form>
    </section>
@endif
@if($privatePilot && $verificationOnly)
    <section class="fx-card">
        <div class="fx-kicker">Espace indépendant · Vérification seule</div>
        <h2>{{ $privatePilot->identity['company_name'] }} · SIREN {{ $privatePilot->siren }}</h2>
        @if(!$available)
            <p>Vérification suspendue. Si vous avez modifié votre profil, contrôlez le SIRET et l’adresse d’invitation avant de continuer.</p>
        @elseif(!$link)
            <p>Vérifiez le SIREN chez SUPER PDP avant toute autorisation. Laissez décochée toute inscription d’adresse. Interrompez la démarche si un autre établissement, une souscription ou un changement de routage est proposé.</p>
        @else
            <p>Le contrôle porte sur l’identité, l’entreprise et ses adresses. L’accès aux factures et aux déclarations reste fermé dans Prokejem.</p>
        @endif
    </section>
@elseif($publisher)
    <section class="fx-card">
        <div class="fx-kicker">Espace privé · {{ $publisher->company_name }}</div>
        @if(!$publisher->matches($user))
            <h2>Vérifiez votre accès privé</h2>
            <p>Les informations du profil ne correspondent plus à l’invitation. Les échanges sont suspendus. Contactez le support avant de poursuivre.</p>
        @elseif(!$available)
            <h2>Le pilote est suspendu</h2>
            <p>L’espace reste accessible. La connexion à SUPER PDP doit être ouverte pour ce compte sur le serveur.</p>
        @elseif(!$link)
            <h2>Confirmez votre entreprise chez SUPER PDP</h2>
            <p>Choisissez l’entreprise existante {{ $publisher->company_name }} (SIREN {{ $siren }}). Si une inscription dans l’annuaire ou un changement d’adresse vous est proposé, arrêtez-vous et vérifiez le dossier.</p>
        @elseif($ready)
            <h2>Entreprise confirmée par SUPER PDP</h2>
            <p>Consultez ci-dessous l’état de votre adresse de réception. Aucune inscription dans l’annuaire n’est effectuée par Prokejem.</p>
        @else
            <p>La vérification de l’entreprise doit aboutir avant tout échange.</p>
        @endif
    </section>
@endif
<div class="fx-grid">
    <section class="fx-card fx-tint" aria-labelledby="fx-next">
        <div class="fx-kicker" id="fx-next">{{ $step === 'checked' ? 'Votre raccordement' : 'Votre prochaine étape' }}</div>
        @if($current && $journey?->stage === 'check_failed' && ! $readonly)
            <p class="fx-notice">Votre autorisation est enregistrée. Le dernier contrôle a été interrompu. Actualisez les vérifications sans recommencer l’inscription.</p>
        @endif
        @switch($step)
            @case('identity')
                <h2>Complétez votre profil professionnel</h2>
                <p>Indiquez le SIRET à 14 chiffres de votre établissement pour identifier l’entreprise qui émet vos factures.</p>
                @if($user->isProfessionnel() || $user->isServiceProvider())
                    <div class="fx-actions"><a class="fx-btn" href="{{ route('pro.account-status', ['from'=>'einvoice']) }}#siret">Renseigner mon SIRET →</a></div>
                @else
                    <p>Votre compte est encore particulier. Déclarez votre activité professionnelle puis revenez dans « Facturation électronique ».</p>
                    <div class="fx-actions"><a class="fx-btn" href="{{ route('service-provider.start') }}">Compléter mon profil de prestataire →</a></div>
                @endif
                @unless($available)<small>{{ config('einvoicing.controlled') ? 'Préparez votre SIRET pour demander l’activation.' : 'L’activation de SUPER PDP reste réservée aux entreprises pilotes.' }}</small>@endunless
                @break
            @case('preview')
                @if($publisher)
                    <h2>Accès en attente</h2>
                    <p>Vous pouvez consulter l’espace professionnel en attendant la réouverture de la connexion.</p>
                    <a class="fx-btn alt" href="{{ route('pro.dashboard') }}">Mon tableau de bord →</a>
                    @break
                @endif
                @if($canApply)
                    @if($journey?->stage === 'requested')
                        <h2>Demande reçue</h2>
                        <strong>{{ \App\Services\EInvoicing\PartnerOnboarding::GOALS[$journey->goal] ?? 'Participation au pilote' }}</strong>
                        @if($journey->assistance)<p>Accompagnement demandé. Vous pouvez suivre la décision sur cette page.</p>@endif
                        <p>Votre demande pour le SIREN {{ $siren }} est en attente depuis le {{ \Illuminate\Support\Carbon::parse($journey->updated_at)->timezone('Europe/Paris')->format('d/m/Y') }}. Revenez ici pour vous connecter après la sélection de votre entreprise.</p>
                        <form method="post" action="{{ route('pro.einvoices.partner.application') }}">@csrf
                            <button class="fx-btn alt" name="choice" value="withdraw">Retirer ma demande</button>
                        </form>
                    @else
                        @if($journey?->stage === 'declined')
                            <p class="fx-notice">Votre candidature n’a pas été retenue. Vérifiez le SIRET et les coordonnées de l’entreprise avant une nouvelle demande.</p>
                        @endif
                        <h2>Vérifier mon entreprise</h2>
                        <p>{{ $user->company_name }} · SIREN {{ $siren }}. Choisissez l’envoi, la réception ou les deux. La préparation ne crée aucun compte chez SUPER PDP et n’entraîne aucun frais.</p>
                        <form method="post" action="{{ route('pro.einvoices.partner.application') }}" class="fx-actions">@csrf
                            <button class="fx-btn alt" name="choice" value="lookup">Vérifier mon SIRET au registre public</button>
                            <a href="{{ route('pro.account-status', ['from'=>'einvoice']) }}#siret">Corriger mon profil</a>
                        </form>
                        <form method="post" class="fx-stack fx-application" action="{{ route('pro.einvoices.partner.application') }}">@csrf
                            <div class="fx-stack">
                                <label>Mon objectif
                                    <select name="goal" class="form-select">
                                        @foreach(\App\Services\EInvoicing\PartnerOnboarding::GOALS as $key => $label)
                                            <option value="{{ $key }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label>Recevez-vous déjà vos factures sur une plateforme agréée ?
                                    <select name="platform" class="form-select">
                                        <option value="unknown">Je ne sais pas encore</option>
                                        <option value="existing">Oui, je garde ma plateforme</option>
                                        <option value="none">Non, c’est ma première connexion</option>
                                    </select>
                                </label>
                                <small>Si vous êtes déjà équipé, nous vous accompagnons sans transférer votre adresse de réception.</small>
                                @if(!$journey && \App\Services\EInvoicing\PilotAdmission::automatic($user))
                                    <button class="fx-btn" name="choice" value="self">Préparer ma première connexion en autonomie</button>
                                    <small>Le registre public sert à vérifier votre dossier. La validation de votre identité et l’ouverture des échanges restent distinctes.</small>
                                @endif
                                <label class="fx-check"><input type="checkbox" name="assistance" value="1"> J’aimerais être accompagné pour la première vérification.</label>
                                <small>Après sélection, vous confirmerez votre identité chez SUPER PDP. Vous gardez la main sur chaque autorisation.</small>
                            </div>
                            <button class="fx-btn" name="choice" value="apply">{{ config('einvoicing.controlled') ? 'Demander une activation accompagnée' : 'Demander un accès pilote' }}</button>
                        </form>
                    @endif
                @elseif($journey?->stage === 'selected')
                    <h2>Entreprise sélectionnée</h2>
                    <p>La connexion est momentanément suspendue. Votre sélection reste enregistrée, sans envoi ni réception.</p>
                @elseif(! $user->email_verified_at && ! $user->isAdmin())
                    <p>Confirmez votre adresse e-mail pour demander l’activation.</p>
                @endif
                <h2>Préparez vos documents</h2>
                <p>Découvrez comment vérifier le destinataire et suivre une facture. Vous pouvez déjà préparer vos fichiers Factur-X. {{ config('einvoicing.controlled') ? 'L’envoi nécessite une entreprise vérifiée et une autorisation active.' : 'L’envoi réel reste réservé aux entreprises pilotes.' }}</p>
                <div class="fx-actions">
                    <a class="fx-btn alt" href="{{ route('pro.einvoices.index') }}">Préparer une facture</a>
                </div>
                @break
            @case('authorize')
                <h2>{{ $resume ? 'Reprendre la connexion' : 'Relier mon entreprise' }}</h2>
                @if($journey?->stage === 'selected')
                    <p>Votre candidature est retenue pour la vérification seule. Préparez une pièce d’identité et choisissez uniquement l’entreprise correspondant au SIREN {{ $siren }}. Laissez toute inscription d’adresse décochée.</p>
                @endif
                @if($resume)
                    <div class="fx-notice" role="status">
                        @switch($journey->stage)
                            @case('started')
                                Le retour de SUPER PDP est attendu avant {{ $journey->until->timezone('Europe/Paris')->format('H:i') }} (Paris). Si la page est encore ouverte, terminez dans cet onglet. Une nouvelle connexion annule le lien précédent.
                                @break
                            @case('expired')
                                Le lien de retour a expiré après 15 minutes. Votre profil est conservé. Relancez la connexion avec le même compte.
                                @break
                            @case('cancelled')
                                L’autorisation n’a pas abouti. Vérifiez le compte et le SIREN avant de réessayer.
                                @break
                            @default
                                Le retour n’a pas abouti. Vérifiez votre dossier chez SUPER PDP avant de réessayer.
                        @endswitch
                        <p>Si votre identité a déjà été validée, choisissez l’entreprise existante. Ne demandez pas une nouvelle vérification payante.</p>
                    </div>
                @endif
                <p>Vérifiez l’entreprise ci-dessous. SUPER PDP vous demandera de confirmer votre identité et votre autorisation. Vous reviendrez ensuite sur Prokejem.</p>
                <div class="fx-receipt">
                    <strong>{{ $user->company_name ?: 'Mon établissement' }}</strong>
                    <small>SIRET {{ $user->siret }}</small>
                </div>
                <form method="post" class="fx-stack" action="{{ route('pro.einvoices.partner.start') }}">@csrf
                    <p id="fx-consent">SUPER PDP demande l’autorisation de consulter et d’envoyer vos factures et de gérer vos lignes d’annuaire. Vous pourrez retirer cet accès dans « Gérer la connexion ».</p>
                    <label class="fx-check"><input type="checkbox" name="consent" required aria-describedby="fx-consent"> Je représente cette entreprise et j’autorise sa connexion à Prokejem.</label>
                    @if(\App\Services\EInvoicing\PartnerAccess::canRequestReception($user))
                    <div>
                        <label class="fx-check"><input type="checkbox" name="reception" value="1" aria-describedby="fx-optional"> Examiner aussi la réception</label>
                        <small id="fx-optional">Facultatif. Si vos factures arrivent déjà sur une autre plateforme, laissez cette case vide.</small>
                        @if($verificationOnly)<small>Cette nouvelle connexion reste en vérification seule jusqu’à une nouvelle décision.</small>@endif
                    </div>
                    @elseif($verificationOnly)
                        <small>Vérification seule dans Prokejem. Seules votre identité, votre entreprise et ses adresses seront contrôlées. Aucun envoi, aucune collecte de facture ni modification de l’annuaire.</small>
                    @else
                        <small>La collecte des factures et la relève automatique restent fermées.</small>
                    @endif
                    @if($resume)
                        <button class="fx-btn" name="restart" value="1">Reprendre avec SUPER PDP →</button>
                    @else
                        <button class="fx-btn">Continuer sur SUPER PDP →</button>
                    @endif
                    <small>Revenez dans ce navigateur sous 15 minutes. Si vous êtes interrompu, retrouvez cette étape dans « Facturation électronique ».</small>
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
            @case('checked')
                <h2>{{ $lines === null ? 'Entreprise vérifiée, adresse à confirmer' : 'Vérification terminée' }}</h2>
                @if($lines === [])
                    @if(config('einvoicing.controlled'))
                        <p>Pour recevoir vos factures ici, vérifiez l’adresse de réception avec SUPER PDP avant d’activer la relève. L’envoi peut être autorisé séparément.</p>
                    @else
                        <p><strong>Aucune démarche supplémentaire pour ce pilote.</strong> Une adresse sera utile si vous choisissez plus tard de recevoir vos factures ici.</p>
                    @endif
                @elseif(in_array('error', $lines ?? [], true))
                    <p>Une adresse demande un contrôle chez SUPER PDP. Votre identité reste vérifiée.</p>
                @elseif(in_array('pending', $lines ?? [], true))
                    <p>Une adresse est en attente. Laissez SUPER PDP terminer son traitement.</p>
                @endif
                @if(config('einvoicing.controlled') && \App\Services\EInvoicing\PilotAdmission::current($user))
                    <p>Votre identité est vérifiée. L’équipe Prokejem doit maintenant confirmer les droits d’échange. Vous serez averti dans votre espace Pro.</p>
                @else
                    <p>Prokejem vérifie votre entreprise et ses adresses. L’envoi, la collecte et les réponses aux factures restent désactivés.</p>
                @endif
                @if($lines === null)
                    <p>Le dernier contrôle de l’annuaire n’a pas abouti. Actualisez les vérifications pour réessayer.</p>
                @endif
                <div class="fx-actions">
                    <form method="post" action="{{ route('pro.einvoices.partner.check') }}">@csrf
                        <button class="fx-btn">Actualiser les vérifications</button>
                    </form>
                </div>
                @break
            @case('send')
            @case('prepare')
                <h2>{{ $sending ? 'Choisissez la facture à envoyer' : ($canCollect ? 'Recevez vos factures fournisseurs' : ($receiving ? 'Adresse de réception à vérifier' : 'Entreprise vérifiée')) }}</h2>
                @if($sending)
                    <p>Vérifiez l’adresse du client dans l’annuaire, puis confirmez chaque dépôt.</p>
                @elseif($receiving && ! $canCollect)
                    <p>La réception est autorisée. Actualisez les vérifications pour confirmer votre adresse avant la relève.</p>
                @elseif($canCollect)
                    <p>La réception est ouverte. Retrouvez vos factures dans « Réception et suivi » et choisissez la relève manuelle ou automatique selon vos droits.</p>
                @else
                    <p>La connexion est enregistrée. L’envoi et la réception restent fermés jusqu’à leur autorisation individuelle.</p>
                @endif
                <div class="fx-actions">
                    @if($sending)<a class="fx-btn" href="{{ route('pro.einvoices.index') }}#dossiers">Préparer un envoi →</a>@endif
                    @if($canCollect)<a class="fx-btn {{ $sending ? 'alt' : '' }}" href="{{ route('pro.einvoices.index',['tab'=>'inbox']) }}#reception">Mes factures fournisseurs →</a>@endif
                    @if(!$sending && !$canCollect)<a class="fx-btn alt" href="{{ route('pro.einvoices.index') }}">Mes factures →</a>@endif
                </div>
                @break
            @default
                @if($step === 'review')
                    <h2>Dossier en cours d’examen</h2>
                    <p>SUPER PDP examine votre dossier. Actualisez son état après leur réponse.</p>
                @elseif($step === 'failed')
                    <h2>Un contrôle a été refusé</h2>
                    <p>{{ $link->identity_status === 'failed' ? 'Le contrôle d’identité du représentant a échoué.' : 'Le mandat de l’entreprise doit être vérifié.' }}</p>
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
                @if($verificationOnly)
                    <p>Chez SUPER PDP, l’autorisation couvre la consultation et l’envoi de factures ainsi que la gestion des lignes d’annuaire. Dans Prokejem, ce compte reste en vérification seule.</p>
                @endif
                <div class="fx-actions">
                    @if($ready && ! $readonly && $step !== 'checked')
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
        <h2>Mon entreprise et mes accès</h2>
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
            <li @class(['done' => $canCollect])>
                <div><strong>Réception dans Prokejem</strong>
                    <p>{{ $canCollect ? 'Relève disponible.' : ($receiving ? 'Confirmez votre adresse de réception.' : 'Aucune facture fournisseur ne sera collectée.') }}</p>
                </div>
            </li>
        </ol>
    </section>
</div>
@if($ready && ($sending || $receiving))
    @include('pro.einvoices.sync', ['partner' => $link])
@endif
@if($ready && !$verificationOnly)
    <section class="fx-card">
        <h2>Mes échanges réels</h2>
        <p>Vérifiez la dernière vente électronique nationale déposée et la dernière facture fournisseur reçue. Le contrôle utilise vos fichiers conservés dans Prokejem, sans contacter SUPER PDP.</p>
        @if($proof)
            <small>Dernier contrôle le {{ \Carbon\CarbonImmutable::createFromTimestampUTC($proof['checked'])->timezone('Europe/Paris')->format('d/m/Y à H:i') }} (Paris) · visible pendant 24 h</small>
            @if($proof['failed'])<p class="fx-notice">Un dossier demande une vérification. Consultez son historique avant toute nouvelle action.</p>@endif
            <ol class="fx-steps">
                @foreach(['sent' => 'Original, XML et accusé de dépôt concordants', 'delivered' => 'Même vente reçue ou mise à disposition du client (202 ou 203)', 'received' => 'Original fournisseur et provenance vérifiés'] as $key => $label)
                    <li @class(['done' => $proof[$key]])><div><strong>{{ $label }}</strong><p>{{ $proof[$key] ? 'Confirmé' : 'Non confirmé' }}</p></div></li>
                @endforeach
            </ol>
        @endif
        <div class="fx-actions">
            @unless($readonly)<form method="post" action="{{ route('pro.einvoices.partner.proofs') }}">@csrf<button class="fx-btn alt">Contrôler mes échanges</button></form>@endunless
            <a href="{{ route('pro.einvoices.index',['tab'=>'archive']) }}">Mes documents →</a>
        </div>
    </section>
@endif
<div class="fx-grid">
    <section class="fx-card">
        <h2>Réception des factures fournisseurs</h2>
        <p>Vous pouvez conserver votre plateforme actuelle. Le choix de réception est indépendant de l’envoi.</p>
        @if($ready)
            @if($lines === null)
                <p>Annuaire indisponible. @unless($readonly)Utilisez le bouton « Actualiser les vérifications » {{ $step === 'checked' ? 'en haut de page' : 'dans « Gérer la connexion »' }}.@endunless</p>
            @else
                @forelse($lines as $id => $state)
                    <p>{{ ['active' => 'Adresse active', 'pending' => 'Activation en attente', 'error' => 'Adresse à corriger'][$state] }}</p>
                    <code>{{ $id }}</code>
                @empty
                    <p>Aucune adresse de réception trouvée chez SUPER PDP.</p>
                @endforelse
            @endif
            @if($verificationOnly)
                <small>La présence d’une adresse active ne déclenche aucune relève dans Prokejem.</small>
            @elseif(\App\Services\EInvoicing\PartnerInbox::open($link))
                <a href="{{ route('pro.einvoices.index',['tab'=>'inbox']) }}">Accéder aux factures fournisseurs →</a>
            @elseif(! $link->request_reception)
                <small>Votre autorisation porte uniquement sur l’envoi.</small>
                @if(config('einvoicing.partner.receive') === true)
                    <p>Pour recevoir, renouvelez la connexion via « Gérer la connexion » puis cochez « Examiner aussi la réception » si cette option est proposée. La déconnexion ferme les accès actuels. Une nouvelle autorisation sera nécessaire.</p>
                @endif
            @else
                <small>La relève des originaux dans Prokejem reste fermée.</small>
            @endif
        @endif
    </section>
    <div class="fx-stack">
        <section class="fx-card">
            <h2>Mon accès Prokejem</h2>
            @include('pro.einvoices.volume')
            @if($plan['state'] === 'premium')
                <p>Abonnement actif. Vous pouvez créer et classer vos documents.</p>
            @elseif($plan['state'] === 'trial')
                <p>Essai en cours jusqu’au {{ $plan['end']->timezone('Europe/Paris')->format('d/m/Y à H:i') }} (Paris). Aucun prélèvement automatique à la fin de l’essai.</p>
            @elseif(!$readonly)
                <p>Votre premier enregistrement de dépense démarre un essai de 7 jours sans carte. Après l’essai, vos documents restent consultables et exportables.</p>
            @else
                <p>Lecture seule. Vous pouvez récupérer les originaux et l’export CSV.</p>
            @endif
            @if($commercial['key'] === 'pilot' && ! $commercial['included'])
                <p><strong>Pilote sur invitation.</strong> L’exercice est indépendant du raccordement. Aucun abonnement supplémentaire n’est nécessaire pour le tester.</p>
            @elseif($verificationOnly || (!config('einvoicing.controlled') && ($privatePilot || $publisher)))
                <p><strong>Vérification seule.</strong> Aucun changement d’abonnement n’est nécessaire pour cette vérification.</p>
            @elseif($commercial['included'])
                <p><strong>{{ $commercial['label'] }} · formule éligible.</strong> Une autorisation distincte reste nécessaire pour chaque sens d’échange.</p>
            @elseif($plan['state'] === 'premium')
                <p><strong>{{ $commercial['label'] }}.</strong> Les échanges de factures avec SUPER PDP ne sont pas inclus dans cette formule.</p>
            @else
                <p>Pour les échanges réels, il faut une formule Premium éligible et une autorisation de Prokejem.</p>
            @endif
            @if($commercial['grace'])<small>Votre délai de régularisation est en cours. Vérifiez votre moyen de paiement.</small>@endif
            <small>L’abonnement Prokejem ne donne pas automatiquement accès aux échanges réels avec SUPER PDP.</small>
            <div class="fx-actions">
                <a class="fx-btn alt" href="{{ route('pro.einvoices.purchases') }}">Mes dépenses</a>
                @if(\App\Support\PlatformFeatures::proSubscriptionsEnabled())<a href="{{ route('pro.subscription') }}">{{ $plan['state'] === 'premium' ? 'Mon abonnement' : 'Voir les abonnements' }} →</a>@endif
            </div>
        </section>
        <section class="fx-card">
            <h2>Mon client utilise une autre plateforme</h2>
            <p>Vous pouvez conserver la vôtre. L’annuaire permet de retrouver son adresse de facturation à partir de son SIREN.</p>
            <a href="{{ route('tools.e-invoicing') }}#parcours-facture">Comprendre le trajet de ma facture →</a>
        </section>
    </div>
</div>
@if(!$user->isAdmin() && $user->email_verified_at && \App\Services\EInvoicing\OperationApproval::enforced())
    @include('pro.einvoices.alerts')
@endif
@endsection
