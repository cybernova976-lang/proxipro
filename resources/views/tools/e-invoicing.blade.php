@extends('tools.layout')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/electronic-guide.css') }}?v={{ filemtime(public_path('css/electronic-guide.css')) }}">
    <script defer src="{{ asset('js/electronic-guide.js') }}?v={{ filemtime(public_path('js/electronic-guide.js')) }}"></script>
@endpush

@section('content')
<article class="fe-guide">
    <div class="fe-intro">
        <h1>Facturation électronique</h1>
        <section class="fe-value" aria-label="Facturer avec Prokejem">
            <div>
                <strong>Du devis accepté à la facture payée</strong>
                <p>Créez une facture Factur-X et suivez son règlement dans l’espace Pro.@if(config('einvoicing.controlled')) L’envoi et la réception via SUPER PDP s’activent séparément avec une formule Premium éligible, après vérification de votre entreprise et accord de Prokejem.@endif</p>
            </div>
            <div class="fe-actions">
                <a class="fe-create" href="{{ route('tools.create-invoice') }}">Créer une facture →</a>
                @auth
                    <a href="{{ route('pro.einvoices.index') }}">Mon suivi et mes accès</a>
                @else
                    <a href="{{ route('register', ['continue'=>'e-invoicing','from_tool'=>'e-invoicing']) }}">Ouvrir mon espace Pro</a>
                @endauth
            </div>
        </section>
        <x-invoice-journey context="guide" />
        <nav class="fe-links" aria-label="Dans ce guide">
            <a href="#exemples">Autres exemples ↓</a>
            <a href="#pilote">{{ config('einvoicing.controlled') ? 'Activer mes échanges' : 'Participer au pilote' }}</a>
            <a class="fe-go" href="#calendrier">Mes démarches ↓</a>
        </nav>
    </div>


    @include('tools.document-protection')
    @include('tools.invoice-plan')

    <section class="fe-reading" aria-labelledby="titre-format">
        <div>
            <h2 id="titre-format">Qu’est-ce que Factur-X ?</h2>
            <p>La facture de Julien contient à la fois un <strong>PDF pour le restaurateur</strong> et des données pour son logiciel de comptabilité. Comparez les deux vues du même fichier.</p>
            <p><a href="https://www.impots.gouv.fr/professionnel/questions/est-ce-quune-facture-envoyee-par-mail-est-une-facture-electronique">Un PDF ordinaire envoyé par e-mail ne suffit pas</a> quand la réforme impose une facture électronique.</p>
        </div>
        @include('tools.invoice-reading')
    </section>

    @include('tools.invoice-stories')

    <section class="fe-start" aria-labelledby="titre-demarrer">
        <div>
            <h2 id="titre-demarrer">Par quoi commencer ?</h2>
            <ol>
                <li><strong>Demandez à votre comptable ou à votre éditeur de logiciel</strong> quelle plateforme reçoit vos factures et où les consulter.</li>
                <li><strong>Si vous n’en avez pas, choisissez une plateforme</strong> dans la <a href="https://www.impots.gouv.fr/je-consulte-la-liste-des-plateformes-agreees">liste officielle</a>. Faites confirmer l’activation de votre adresse de réception dans l’<a href="https://www.economie.gouv.fr/entreprises/quest-ce-que-lannuaire-de-la-facturation-electronique">annuaire de facturation</a>.</li>
                <li><strong>Avant le premier envoi,</strong> vérifiez votre client, les montants et les mentions. Après l’envoi, contrôlez le statut de la facture sur votre plateforme.</li>
            </ol>
            <a href="#calendrier">Revoir les démarches pour mon entreprise ↑</a>
        </div>
        <div class="card fe-checks">
            <h3>Les 4 mentions à vérifier</h3>
            <p>En complément des <a href="https://entreprendre.service-public.gouv.fr/vosdroits/F31808">mentions habituelles</a>, cochez chaque point vérifié ou sans objet.</p>
            <label><input type="checkbox"><span><strong>SIREN du client professionnel</strong>Les 9 chiffres qui identifient l’entreprise française.</span></label>
            <label><input type="checkbox"><span><strong>Nature de la vente</strong>Biens, services ou les deux. Le dépannage de Lina est un service.</span></label>
            <label><input type="checkbox"><span><strong>Adresse de livraison des biens</strong>Si elle diffère de l’adresse de facturation, par exemple un entrepôt.</span></label>
            <label><input type="checkbox"><span><strong>Option de TVA sur les débits</strong>Uniquement si vous l’avez choisie, indiquez « Option pour le paiement de la taxe d’après les débits ».</span></label>
            <div class="fe-progress" hidden>
                <progress aria-label="Points vérifiés" value="0" max="4"></progress>
                <span role="status"></span>
            </div>
        </div>
    </section>

    <section class="faq" id="cas-particuliers">
        <h2>Et dans ma situation ?</h2>
        <details>
            <summary>Comment savoir si ma vente est concernée ?</summary>
            <p>Dans le cas courant, la facture électronique s’applique si vous et votre client êtes deux entreprises établies en France, assujetties à la TVA, et que la vente entre dans le champ de la TVA française. Une entreprise en franchise en base reste assujettie même si elle ne facture pas de TVA.</p>
            <p>Une vente à un particulier suit un autre circuit. Comme pour le dépannage de Paul, vous lui remettez son document et transmettez les données requises aux impôts via votre plateforme. <a href="https://www.impots.gouv.fr/professionnel/je-decouvre-la-facturation-electronique">Voir les opérations concernées</a>.</p>
        </details>
        <details>
            <summary>Que faire quand mon client me paie ?</summary>
            <p>Si la TVA de Lina est due quand elle encaisse le prix du dépannage, elle doit aussi transmettre les données de paiement. Par exemple, si la boulangerie règle les 120 € le 12 octobre, Lina vérifie que la date et le montant encaissé sont bien communiqués via sa plateforme.</p>
            <p>Cette obligation dépend de votre régime et de l’opération. <a href="https://www.impots.gouv.fr/japprofondis-mes-connaissances-sur-la-reforme">Vérifier les règles de déclaration des encaissements</a>.</p>
        </details>
        <details>
            <summary>Je facture sans TVA. Y a-t-il des exceptions ?</summary>
            <p>Oui. Un médecin généraliste, par exemple, n’a pas à émettre de facture électronique pour une consultation exonérée et dispensée de facturation. Il doit quand même pouvoir recevoir la facture électronique d’électricité de son cabinet. <a href="https://www.impots.gouv.fr/professionnel/questions/je-nemets-pas-de-facture-ou-je-facture-sans-tva-suis-je-concerne-par-la">Consulter les exceptions sur impots.gouv.fr</a>.</p>
        </details>
        <details id="client-ue">
            <summary>Je facture une entreprise dans un autre pays de l’Union européenne. Que faire ?</summary>
            <p>Par exemple, si Jules crée un logo pour une société belge, il vérifie quel établissement achète la prestation et peut <a href="https://europa.eu/youreurope/business/finance-and-tax/vat/check-vat-number-vies/index_fr.htm">contrôler le numéro de TVA dans VIES</a>.</p>
            <p>Si ce client n’est pas établi en France pour cette opération, Jules vérifie avec sa plateforme <a href="https://www.impots.gouv.fr/professionnel/je-decouvre-la-facturation-electronique">les données à déclarer en France</a> et les règles de TVA avec son comptable.</p>
        </details>
        <details id="outre-mer">
            <summary>Mon entreprise ou mon client se trouve en outre-mer. Quelles sont les règles ?</summary>
            <p>En Guadeloupe, en Martinique et à La Réunion, les entreprises sont concernées par la réforme. Vérifiez notamment le lieu de livraison des biens ou de la prestation.</p>
            <p>En Guyane et à Mayotte, la TVA ne s’applique pas et les entreprises locales sont en principe hors du champ de la facturation électronique obligatoire. Certaines opérations peuvent relever de l’e-reporting. Consultez la <a href="https://www.impots.gouv.fr/sites/default/files/media/1_metier/2_professionnel/EV/2_gestion/290_facturation_electronique/faq_drom.pdf">fiche de la DGFiP sur l’outre-mer (PDF)</a> ou le <a href="{{ route('tools.mayotte-invoicing') }}">guide pour facturer à Mayotte</a>.</p>
        </details>
    </section>

    <section class="fe-try" id="pilote" aria-labelledby="titre-essai">
        <h2 id="titre-essai">{{ config('einvoicing.controlled') ? 'Comment activer la facturation électronique ?' : 'Essayez avec Prokejem' }}</h2>
        @if(config('einvoicing.controlled'))
            @php($activeOffers = collect(\App\Services\EInvoicing\PartnerCommerce::offers(\App\Services\EInvoicing\PartnerCommerce::rules()))->where('included', true))
            <h3>Choisissez les services utiles à votre entreprise</h3>
            <p>@if($activeOffers->count() === 3) La facturation électronique est incluse dans les trois formules Premium. @else Vérifiez les formules éligibles dans l’espace Pro. @endif L’envoi et la réception s’activent séparément après vérification de votre entreprise et accord de Prokejem.</p>
            <ol>
                <li><strong>Connectez votre entreprise.</strong> Renseignez votre SIRET, choisissez les services souhaités puis faites vérifier votre identité chez SUPER PDP. Conservez votre plateforme de réception actuelle si vous le souhaitez.</li>
                <li><strong>Envoyez une facture.</strong> Par exemple, après une intervention chez un client professionnel en France, créez un Factur-X, vérifiez l’adresse et confirmez le dépôt. Selon votre autorisation, un accord individuel peut être nécessaire.</li>
                <li><strong>Suivez la livraison.</strong> Activez la relève pour récupérer les statuts et, avec une adresse de réception active, vos factures fournisseurs. Prokejem vérifie les nouveautés toutes les cinq minutes dans les limites autorisées.</li>
                <li><strong>Déclarez les opérations éligibles.</strong> Pour une vente à un particulier ou un encaissement concerné, vérifiez les données et choisissez la transmission manuelle ou programmée par dossier. Les cas particuliers nécessitent une vérification séparée.</li>
            </ol>
        @else
        <p>Utilisez les exemples fictifs de l’espace Pro pour tester le parcours sans envoyer de facture réelle. Vous pouvez aussi y classer vos factures fournisseurs et suivre les échéances.</p>
        <h3>Participer au pilote de facturation électronique</h3>
        <p><strong>Déjà invité ?</strong> Connectez-vous avec votre compte professionnel habituel. Vous disposez de 30 jours à partir de votre accord, sans carte ni renouvellement. Retrouvez votre exercice sur ordinateur et téléphone et donnez votre avis.</p>
        <p><a class="primary" href="{{ route('pro.trial.index') }}">Retrouver mon invitation →</a></p>
        <p>Les essais utilisent deux entreprises fictives. Ils ne modifient ni votre annuaire ni votre comptabilité. Tout passage à des échanges réels fera l’objet d’une étape distincte.</p>
        <p>Vous facturez des professionnels en France ? Préparez votre SIRET et indiquez si vous souhaitez envoyer ou recevoir des factures. Vous pourrez demander à être accompagné.</p>
        <p>Après examen de votre demande, retrouvez la décision dans « Mon entreprise ». Si vous êtes sélectionné, vous pourrez vérifier votre identité chez SUPER PDP. Cette étape laisse les échanges réels fermés.</p>
        @endif
        <div class="fe-actions">
            @guest
                <a class="primary" href="{{ route('register',['continue'=>'e-invoicing','from_tool'=>'e-invoicing']) }}">Préparer mon espace Pro</a>
                <a class="secondary" href="{{ route('login',['continue'=>'e-invoicing','from_tool'=>'e-invoicing']) }}">J’ai déjà un compte</a>
            @else
                <a class="primary" href="{{ route('pro.einvoices.partner.index') }}">Mon entreprise</a>
                <a class="secondary" href="{{ route('pro.einvoices.purchases') }}">Mes dépenses</a>
            @endguest
        </div>
        @if(config('einvoicing.controlled'))
            <p>Vous disposez déjà d’une invitation à l’essai de 30 jours ? <a href="{{ route('pro.trial.index') }}">Retrouver mon invitation →</a></p>
        @endif
        <div class="fe-actions">
            <a class="primary" href="{{ route('tools.create-invoice') }}">Créer une facture PDF <span aria-hidden="true">→</span></a>
            <a href="{{ route('tools.create-quote') }}">Créer un devis</a>
        </div>
    </section>
    <small>Guide de Prokejem · Mis à jour le <time datetime="{{ $meta['updated'] }}">{{ \Carbon\Carbon::parse($meta['updated'])->locale('fr')->isoFormat('D MMMM YYYY') }}</time> · Exemples fictifs</small>
    @include('tools.business-links')
</article>
@endsection
