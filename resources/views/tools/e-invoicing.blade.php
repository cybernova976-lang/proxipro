@extends('tools.layout')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/invoicing-guide.css') }}?v={{ filemtime(public_path('css/invoicing-guide.css')) }}">
@endpush

@section('content')
<article class="invoice-guide">
    <header class="guide-hero">
        <div>
            <p class="guide-label">Guide pratique · France</p>
            <h1>Facturation électronique</h1>
            <p>Quand faut-il recevoir et émettre vos factures électroniques ? Retrouvez votre échéance et les informations à réunir avant l’envoi.</p>
            <a class="primary" href="#calendrier">Voir mon calendrier <span aria-hidden="true">↓</span></a>
        </div>
        @include('tools.invoicing-illustration')
    </header>
    <p class="guide-byline">Par Prokejem · Mis à jour le <time datetime="{{ $meta['updated'] }}">{{ \Carbon\Carbon::parse($meta['updated'])->locale('fr')->isoFormat('D MMMM YYYY') }}</time></p>
    <section>
        <h2>Qui est concerné par la réforme ?</h2>
        <p>La facturation électronique concerne les ventes de biens et les prestations entre entreprises assujetties à la TVA établies en France, pour les opérations qui entrent dans le champ de la TVA française. Les micro-entrepreneurs en franchise en base sont également concernés.</p>
        <p>Une facture électronique contient des données structurées que les logiciels peuvent lire. Une plateforme agréée assure la transmission au client. <a href="#cas-particuliers">Vérifier ma situation selon mon activité et mes clients</a>.</p>
    </section>
    <section id="calendrier">
        <h2>Calendrier de la facturation électronique</h2>
        <div class="guide-dates">
            <div class="card">
                <h3><time datetime="2026-09-01">1er septembre 2026</time></h3>
                <p><strong>Réception pour toutes les entreprises concernées.</strong> Quelle que soit votre taille, vous devez pouvoir recevoir les factures électroniques de vos fournisseurs tenus de les émettre.</p>
                <p>Les grandes entreprises et les entreprises de taille intermédiaire (ETI) doivent aussi les émettre dès cette date.</p>
            </div>
            <div class="card">
                <h3><time datetime="2027-09-01">1er septembre 2027</time></h3>
                <p><strong>Émission pour les PME et les micro-entreprises.</strong> À partir de cette date, vous devez transmettre vos factures électroniques pour les opérations concernées.</p>
                <p>Une petite entreprise peut donc recevoir ses premières factures électroniques avant de devoir en émettre.</p>
            </div>
        </div>
        <p>Pour les opérations concernées, la transmission de données à l’administration, ou <em>e-reporting</em>, suit le calendrier d’émission. <a href="https://www.impots.gouv.fr/professionnel/questions/partir-de-quand-suis-je-concerne-par-la-reforme-de-la-facturation">Consulter le calendrier de la DGFiP</a>.</p>
    </section>
    <section class="guide-checks card">
        <h2>Quatre nouvelles mentions à vérifier</h2>
        <p>En complément des <a href="https://entreprendre.service-public.gouv.fr/vosdroits/F31808">mentions obligatoires d’une facture</a>, cochez chaque point vérifié ou sans objet pour votre opération.</p>
        <label><input type="checkbox"> <span>Le <strong>SIREN du client</strong> professionnel établi en France.</span></label>
        <label><input type="checkbox"> <span>La <strong>nature de l’opération</strong> selon que vous vendez des biens, des services ou les deux.</span></label>
        <label><input type="checkbox"> <span>L’<strong>adresse de livraison des biens</strong> si elle diffère de l’adresse du client.</span></label>
        <label><input type="checkbox"> <span>La mention <strong>« Option pour le paiement de la taxe d’après les débits »</strong> si vous avez exercé cette option.</span></label>
    </section>
    <section>
        <h2>Comment préparer et transmettre votre facture ?</h2>
        <p>Un fichier Factur-X réunit la facture lisible en PDF et ses données XML dans un seul fichier. Dans l’espace Pro, vous pouvez préparer ce format pour les factures compatibles et vérifier les montants. Les envois sont réservés aux essais sur des exemples fictifs.</p>
        <ol>
            <li><strong>Choisissez une plateforme agréée</strong> pour recevoir vos factures et les émettre à l’échéance qui vous concerne. Vérifiez son statut dans la <a href="https://www.impots.gouv.fr/je-consulte-la-liste-des-plateformes-agreees">liste officielle des plateformes agréées</a>.</li>
            <li><strong>Vérifiez les données du client</strong> et préparez les lignes, les montants et la TVA. Prokejem vous aide à les calculer et à produire un document PDF.</li>
            <li><strong>Finalisez l’émission sur la plateforme.</strong> Pour une opération soumise à la réforme, utilisez son outil de saisie ou un logiciel compatible pour créer et transmettre la facture structurée. <a href="https://www.impots.gouv.fr/professionnel/questions/est-ce-quune-facture-envoyee-par-mail-est-une-facture-electronique">Un PDF ordinaire envoyé par e-mail ne suffit pas</a>.</li>
        </ol>
        <div class="guide-actions">
            <a class="primary" href="{{ route('tools.create-invoice') }}">Créer une facture PDF <span aria-hidden="true">→</span></a>
            <a class="secondary" href="{{ route('pro.einvoices.index', ['tab' => 'demo']) }}">Essayer Factur-X dans l’espace Pro</a>
            <a class="secondary" href="{{ route('tools.create-quote') }}">Créer un devis</a>
        </div>
    </section>
    <section class="faq" id="cas-particuliers">
        <h2>Quelles règles s’appliquent à ma situation ?</h2>
        <details>
            <summary>Je facture des particuliers. Dois-je changer mes factures ?</summary>
            <p>Les ventes aux particuliers sont en dehors du circuit de facturation électronique entre entreprises. Il peut néanmoins être nécessaire de transmettre à l’administration des données de transaction et, selon les cas, de paiement. Vérifiez avec votre plateforme les opérations à déclarer, y compris si vous vendez aussi à l’étranger.</p>
        </details>
        <details>
            <summary>Je facture sans TVA. Suis-je dispensé ?</summary>
            <p>La franchise en base ne dispense pas de la réforme. Les opérations exonérées au titre des articles 261 à 261 E du Code général des impôts qui bénéficient d’une dispense de facturation sont en revanche exclues des obligations d’émission et d’e-reporting. Vérifiez séparément vos obligations de réception et vos autres activités. <a href="https://www.impots.gouv.fr/professionnel/questions/je-nemets-pas-de-facture-ou-je-facture-sans-tva-suis-je-concerne-par-la">Consulter les précisions de la DGFiP</a>.</p>
        </details>
        <details id="client-ue">
            <summary>Mon client est une entreprise dans un autre pays de l’Union européenne. Que vérifier ?</summary>
            <p>Identifiez l’établissement du client concerné par la vente et distinguez les biens des services. Par exemple, pour une prestation à une entreprise belge, vous pouvez <a href="https://europa.eu/youreurope/business/finance-and-tax/vat/check-vat-number-vies/index_fr.htm">vérifier son numéro de TVA dans VIES</a>.</p>
            <p>Si le client n’est pas établi en France pour cette opération, vérifiez si vous devez transmettre les données de la transaction à l’administration française. La DGFiP explique <a href="https://www.impots.gouv.fr/professionnel/je-decouvre-la-facturation-electronique">quand l’e-reporting s’applique</a>.</p>
        </details>
        <details id="outre-mer">
            <summary>Mon entreprise ou mon client se trouve en outre-mer. Quelles sont les règles ?</summary>
            <p>En Guadeloupe, en Martinique et à La Réunion, les entreprises sont concernées par la réforme. Le traitement dépend notamment du lieu de livraison des biens ou de la prestation.</p>
            <p>En Guyane et à Mayotte, la TVA ne s’applique pas et les entreprises locales sont en principe hors du champ de la facturation électronique obligatoire. Certaines opérations peuvent relever de l’e-reporting. Consultez la <a href="https://www.impots.gouv.fr/sites/default/files/media/1_metier/2_professionnel/EV/2_gestion/290_facturation_electronique/faq_drom.pdf">fiche de la DGFiP sur l’outre-mer (PDF)</a> ou le <a href="{{ route('tools.mayotte-invoicing') }}">guide pour facturer à Mayotte</a>.</p>
        </details>
    </section>
    @include('tools.business-links')
</article>
@endsection
