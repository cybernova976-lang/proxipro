@extends('tools.layout')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/electronic-guide.css') }}?v={{ filemtime(public_path('css/electronic-guide.css')) }}">
    <script defer src="{{ asset('js/electronic-guide.js') }}?v={{ filemtime(public_path('js/electronic-guide.js')) }}"></script>
@endpush

@section('content')
<article class="fe-guide">
    <header class="fe-intro">
        <div>
            <p class="category">Guide pratique · France</p>
            <h1>Facturation électronique</h1>
            <p>Votre client lit la facture. Son logiciel peut récupérer les montants <strong>sans les recopier</strong>.</p>
            <p>Pour les ventes concernées entre entreprises, la facture passe par une <strong>plateforme agréée</strong>. C’est un service autorisé par l’État qui achemine la facture au bon client.</p>
            <div class="fe-actions">
                <a class="primary" href="#exemples">Voir les exemples <span aria-hidden="true">↓</span></a>
                <a class="secondary" href="#calendrier">Mes échéances</a>
            </div>
        </div>
        @include('tools.invoice-reading')
    </header>
    <div class="fe-pdf">
        <p><strong>Qu’est-ce que Factur-X ?</strong> C’est un format qui réunit le PDF lisible et les données pour le logiciel dans un même fichier. <a href="https://www.impots.gouv.fr/professionnel/questions/est-ce-quune-facture-envoyee-par-mail-est-une-facture-electronique">Un PDF ordinaire envoyé par e-mail ne suffit pas</a> quand la réforme impose une facture électronique.</p>
    </div>

    @include('tools.invoice-stories')

    <section id="calendrier" aria-labelledby="titre-calendrier">
        <h2 id="titre-calendrier">Quand dois-je être prêt ?</h2>
        <p>Recevoir, c’est quand un fournisseur vous facture. Émettre, c’est quand vous facturez votre client.</p>
        <div class="fe-dates">
            <div class="card">
                <h3><time datetime="2026-09-01">1er septembre 2026</time></h3>
                <p>Toutes les entreprises concernées, y compris les micro-entreprises, doivent pouvoir <strong>recevoir</strong> les factures électroniques.</p>
                <p>Les grandes entreprises et les entreprises de taille intermédiaire (ETI) doivent aussi <strong>les émettre</strong>.</p>
            </div>
            <div class="card">
                <h3><time datetime="2027-09-01">1er septembre 2027</time></h3>
                <p>Les petites et moyennes entreprises (PME) et les micro-entreprises doivent à leur tour <strong>émettre</strong> leurs factures électroniques.</p>
                <p>Un artisan qui travaille seul doit donc pouvoir recevoir ses factures un an avant de devoir en émettre.</p>
            </div>
        </div>
        <p>La transmission des données de vente et de paiement aux impôts, quand elle est requise, suit le calendrier d’émission. <a href="https://www.impots.gouv.fr/professionnel/questions/partir-de-quand-suis-je-concerne-par-la-reforme-de-la-facturation">Vérifier le calendrier officiel</a>.</p>
    </section>

    <section class="fe-start" aria-labelledby="titre-demarrer">
        <div>
            <h2 id="titre-demarrer">Par quoi commencer ?</h2>
            <ol>
                <li><strong>Demandez à votre comptable ou à votre éditeur de logiciel</strong> quelle plateforme reçoit vos factures et où les consulter.</li>
                <li><strong>Si vous n’en avez pas, choisissez une plateforme</strong> dans la <a href="https://www.impots.gouv.fr/je-consulte-la-liste-des-plateformes-agreees">liste officielle</a>. Faites confirmer l’activation de votre adresse de réception dans l’<a href="https://www.economie.gouv.fr/entreprises/quest-ce-que-lannuaire-de-la-facturation-electronique">annuaire de facturation</a>.</li>
                <li><strong>Avant le premier envoi,</strong> vérifiez votre client, les montants et les mentions. Après l’envoi, contrôlez le statut de la facture sur votre plateforme.</li>
            </ol>
            <a href="https://www.impots.gouv.fr/professionnel/la-facturation-electronique-quest-ce-que-ca-change-pour-moi">Vérifier mes obligations en 4 questions sur impots.gouv.fr ↗</a>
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

    <section class="fe-try" aria-labelledby="titre-essai">
        <h2 id="titre-essai">Essayez avec Prokejem</h2>
        <p>Préparez vos Factur-X, classez vos factures fournisseurs et suivez les échéances. Vous pouvez essayer le circuit sur des exemples fictifs. L’envoi et la réception avec SUPER PDP sont réservés au pilote après vérification. Pour vos échanges réels, continuez à utiliser votre plateforme agréée tant que la connexion n’est pas confirmée.</p>
        <p>Vous recevez une facture de 120 € à payer dans 30 jours ? Ajoutez son PDF, choisissez « Matériel et fournitures » et indiquez la date limite. Sept jours avant, elle apparaîtra dans les échéances proches. Une fois payée, inscrivez la date du règlement pour la retirer du reste à payer.</p>
        <div class="fe-actions">
            @guest
                <a class="primary" href="{{ route('register',['continue'=>'e-invoicing','from_tool'=>'e-invoicing']) }}">Préparer mon espace Pro</a>
                <a class="secondary" href="{{ route('login',['continue'=>'e-invoicing','from_tool'=>'e-invoicing']) }}">J’ai déjà un compte</a>
            @else
                <a class="primary" href="{{ route('pro.einvoices.partner.index') }}">Mon entreprise</a>
                <a class="secondary" href="{{ route('pro.einvoices.purchases') }}">Mes dépenses</a>
            @endguest
        </div>
        <div class="fe-actions">
            <a class="primary" href="{{ route('tools.create-invoice') }}">Créer une facture PDF <span aria-hidden="true">→</span></a>
            <a class="secondary" href="{{ route('pro.einvoices.index', ['tab' => 'demo']) }}">Tester avec un exemple dans l’espace Pro</a>
            <a href="{{ route('tools.create-quote') }}">Créer un devis</a>
        </div>
    </section>
    <small>Guide de Prokejem · Mis à jour le <time datetime="{{ $meta['updated'] }}">{{ \Carbon\Carbon::parse($meta['updated'])->locale('fr')->isoFormat('D MMMM YYYY') }}</time> · Exemples fictifs</small>
    @include('tools.business-links')
</article>
@endsection
