@props(['context'])
@pushOnce('head', 'invoice-journey')
    <link rel="stylesheet" href="{{ asset('css/invoice-journey.css') }}?v={{ filemtime(public_path('css/invoice-journey.css')) }}">
    <script defer src="{{ asset('js/invoice-journey.js') }}?v={{ filemtime(public_path('js/invoice-journey.js')) }}"></script>
@endPushOnce

@php
    use App\Services\DocumentAccess;
    use App\Services\EInvoicing\PartnerAccess;

    $user = auth()->user();
    $editor = in_array($context, ['generator', 'create'], true);
    $sending = config('einvoicing.partner.send') === true;
    $readonly = $user && DocumentAccess::for($user)['readonly'];
    $eligible = $sending && $user && ! $readonly && PartnerAccess::enabled($user);
    $connection = $eligible ? PartnerAccess::link($user) : null;
    $checked = $eligible && PartnerAccess::verified($user, $connection);
    $ready = $checked && \App\Services\EInvoicing\PartnerGrants::allows($user, $connection, 'send');
@endphp

<div class="ij" id="parcours-facture">
    <div class="ij-intro">
        @if($context !== 'guide')
            <h2>Comment fonctionne la facturation électronique ?</h2>
        @endif
        <p><strong>Vous envoyez vos factures par e-mail ?</strong> En France, la facturation électronique devient <strong>obligatoire</strong> entre entreprises, <a href="{{ $context === 'guide' ? '' : route('tools.e-invoicing') }}#cas-particuliers" @if($context !== 'guide') target="_blank" rel="noopener" @endif>sauf exceptions</a>.</p>
        <p>Vous envoyez et recevez vos factures via une <strong>plateforme agréée par l’État</strong>, dans un format que votre logiciel peut lire sans ressaisie.</p>
        <div class="ij-deadlines">
            <div class="ij-deadline-heading">
                <h3>PME et micro-entreprises</h3>
                @if($context === 'guide')
                    <a class="fe-mobile-plan" href="#calendrier">Mon cas ↓</a>
                @endif
            </div>
            <ul role="list">
                <li>
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12m-5-5 5 5 5-5M4 15v4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4"/></svg>
                    <div>
                        <time datetime="2026-09-01">Depuis le 1er septembre 2026</time>
                        Vous devez pouvoir <strong>recevoir</strong> les factures de vos fournisseurs, même si tous vos clients sont des particuliers.
                    </div>
                </li>
                <li>
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15V3m-5 5 5-5 5 5M4 15v4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4"/></svg>
                    <div>
                        <time datetime="2027-09-01">Dès le 1er septembre 2027</time>
                        Vous devez aussi <strong>envoyer</strong> vos factures électroniques aux entreprises établies en France. Un PDF par e-mail ne suffit plus.
                    </div>
                </li>
            </ul>
        </div>
    </div>
    <figure class="ij-map">
        <figcaption class="ij-heading">
            <div>
                <span class="ij-kicker">Exemple · {{ $sending ? 'Entreprises en France' : 'Envoi bientôt disponible' }}</span>
                <h2>Avec Prokejem, Julien facture 120 € à un restaurant</h2>
            </div>
            <button type="button" class="ij-play" aria-haspopup="dialog" aria-controls="ij-tour" hidden>
                <svg width="17" height="17" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M5 3.8a1.4 1.4 0 0 1 2.1-1.2l10 6.2a1.4 1.4 0 0 1 0 2.4l-10 6.2A1.4 1.4 0 0 1 5 16.2Z"/></svg>
                Voir pas à pas
            </button>
        </figcaption>
        <ol class="ij-flow" role="list">
            <li class="ij-step ij-start">
                <span class="ij-art ij-electrician" aria-hidden="true"></span>
                <div>
                    <h3><span>1</span> Création</h3>
                    <p>Julien, électricien, saisit le dépannage et son prix dans <strong>Prokejem</strong>.</p>
                </div>
            </li>
            <li class="ij-step ij-file">
                <span class="ij-art ij-document" aria-hidden="true"></span>
                <div>
                    <h3><span>2</span> Vérification</h3>
                    <p>Prokejem vérifie la facture et réunit le PDF et les données dans un fichier <strong>Factur-X</strong>.</p>
                </div>
            </li>
            <li class="ij-send">
                <div class="ij-step">
                    <span class="ij-art ij-cloud" aria-hidden="true"></span>
                    <div>
                        <h3><span>3</span> Envoi</h3>
                        <p>Julien confirme l’envoi via <strong>SUPER PDP</strong>, la plateforme agréée.</p>
                    </div>
                </div>
                <ul class="ij-branches" aria-label="Les deux destinataires" role="list">
                    <li>
                        <span class="ij-art ij-restaurant" aria-hidden="true"></span>
                        <div>
                            <h4>Le restaurant</h4>
                            <p>Il reçoit la <strong>facture</strong> sur sa propre plateforme agréée, sans compte Prokejem.</p>
                        </div>
                    </li>
                    <li>
                        <span class="ij-art ij-tax" aria-hidden="true"></span>
                        <div>
                            <h4>Les impôts</h4>
                            <p>Ils reçoivent les <strong>données obligatoires</strong>, dont 100 € HT et 20 € de TVA.</p>
                        </div>
                    </li>
                </ul>
            </li>
            <li class="ij-follow">
                <span class="ij-art ij-laptop" aria-hidden="true"></span>
                <div>
                    <h3><span>4</span> Suivi dans Prokejem</h3>
                    <p>Julien consulte le statut de sa facture dans son espace Pro.</p>
                </div>
                <div class="ij-states" aria-label="Exemple de progression">
                    <span>Déposée</span><b aria-hidden="true">→</b><span>Reçue</span><b aria-hidden="true">→</b><span>Approuvée</span>
                </div>
            </li>
        </ol>
    </figure>

    <div class="ij-next">
        <div>
            @if($readonly)
                <strong>Votre espace est en lecture seule.</strong>
                Consultez vos documents et les statuts déjà reçus.
            @elseif($ready)
                <strong>Votre entreprise est reliée à SUPER PDP.</strong>
                Vérifiez le destinataire de votre Factur-X avant de confirmer l’envoi.
            @elseif($checked)
                <strong>Votre entreprise est vérifiée. L’envoi reste à activer.</strong>
                Consultez vos autorisations et vos demandes de validation avant de transmettre une facture.
            @elseif($eligible)
                <strong>Vérifiez votre entreprise pour activer l’envoi.</strong>
                Reliez votre espace Pro à SUPER PDP avant votre premier envoi.
            @elseif($sending && config('einvoicing.controlled'))
                <strong>Envoyez et recevez vos factures via SUPER PDP après activation.</strong>
                Dans votre espace Pro, renseignez votre SIRET puis choisissez les échanges à autoriser. La réception nécessite une adresse active.
            @elseif($sending)
                <strong>L’envoi via SUPER PDP est réservé aux entreprises pilotes vérifiées.</strong>
                @guest
                    Connectez-vous pour vérifier votre accès.
                @else
                    Pour vos envois réels, utilisez votre plateforme agréée.
                @endguest
            @else
                <strong>Préparez votre Factur-X dans Prokejem et repérez les informations manquantes avant l’envoi.</strong>
                En attendant l’activation de l’envoi via SUPER PDP, utilisez votre plateforme agréée.
            @endif
        </div>
        @if($editor)
            <a class="ij-link" href="{{ route('tools.e-invoicing') }}" target="_blank" rel="noopener">Guide complet <span aria-hidden="true">↗</span></a>
        @endif
        @if($context !== 'workspace' && $readonly)
            <a class="ij-action" href="{{ route('pro.einvoices.index', ['tab' => 'archive']) }}">Mes Factur-X →</a>
        @elseif($context !== 'workspace' && $ready)
            <a class="ij-action" href="{{ route('pro.einvoices.index') }}" @if($editor) target="_blank" rel="noopener" @endif>Préparer mon envoi →</a>
        @elseif($eligible && ! $ready)
            <a class="ij-action" href="{{ route('pro.einvoices.partner.index') }}" @if($editor) target="_blank" rel="noopener" @endif>{{ $checked ? 'Voir mes autorisations' : 'Vérifier mon entreprise' }} →</a>
        @elseif($sending && $user && ! $readonly && config('einvoicing.controlled'))
            <a class="ij-action" href="{{ route('pro.einvoices.partner.index') }}" @if($editor) target="_blank" rel="noopener" @endif>Préparer mon accès →</a>
        @elseif($sending && ! $user)
            <a class="ij-action" href="{{ route('login', ['continue'=>'e-invoicing', 'from_tool'=>$context === 'generator' ? 'create-invoice' : 'e-invoicing']) }}" @if($editor) target="_blank" rel="noopener" @endif>Vérifier mon accès →</a>
        @elseif($context === 'guide')
            <a class="ij-action" href="{{ route('tools.create-invoice') }}">Créer une facture PDF →</a>
        @elseif($editor)
            <a class="ij-action" href="#commercial-form">Retour à ma facture ↑</a>
        @else
            <a class="ij-link" href="{{ route('tools.e-invoicing') }}">Guide complet →</a>
        @endif
    </div>

    <dialog class="ij-tour" id="ij-tour" aria-label="Le trajet de la facture de Julien">
        <div class="ij-tour-head">
            <span class="ij-kicker">Exemple fictif · 120 €</span>
            <button type="button" aria-label="Fermer l’exemple" data-close>×</button>
        </div>
        <div class="ij-slides" aria-live="polite" aria-atomic="true">
            <div>
                <span class="ij-art ij-electrician" aria-hidden="true"></span>
                <small>Étape 1 sur 4</small>
                <h3>Julien crée la facture</h3>
                <p>Il saisit le SIREN du restaurant et décrit le dépannage. Sur Prokejem, il vérifie le total avant de valider sa facture.</p>
                <div class="ij-recap"><span>100 € HT</span> + <span>20 € de TVA</span> = <strong>120 € TTC</strong></div>
            </div>
            <div hidden>
                <span class="ij-art ij-document" aria-hidden="true"></span>
                <small>Étape 2 sur 4</small>
                <h3>Un fichier, deux lectures</h3>
                <p>Dans son espace Pro, Julien choisit sa facture émise. Prokejem vérifie les informations nécessaires et génère le fichier Factur-X.</p>
                <div class="ij-recap">Le restaurateur lit le PDF. Son logiciel lit les données intégrées sans ressaisie.</div>
            </div>
            <div hidden>
                <span class="ij-art ij-cloud" aria-hidden="true"></span>
                <small>Étape 3 sur 4</small>
                <h3>Qui reçoit quoi ?</h3>
                <p>Une fois son entreprise reliée, Julien vérifie l’adresse de facturation électronique et confirme l’envoi. SUPER PDP transmet la facture à la plateforme agréée du restaurant.</p>
                <div class="ij-recap">L’administration fiscale reçoit les données requises. Le restaurant peut utiliser une autre plateforme agréée.</div>
            </div>
            <div hidden>
                <span class="ij-art ij-laptop" aria-hidden="true"></span>
                <small>Étape 4 sur 4</small>
                <h3>Julien suit la réponse</h3>
                <p>Dans « Mes Factur-X », il retrouve les statuts transmis par la plateforme. En cas de rejet ou de refus, il consulte le motif dans le dossier.</p>
                <div class="ij-recap">Une facture reçue peut rester impayée. Julien vérifie le règlement sur son compte bancaire.</div>
            </div>
        </div>
        <div class="ij-nav">
            <button type="button" data-prev disabled>← Retour</button>
            <button type="button" class="ij-action" data-next>Suivant →</button>
        </div>
    </dialog>
</div>
