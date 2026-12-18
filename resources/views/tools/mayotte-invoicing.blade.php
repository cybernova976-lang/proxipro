@extends('tools.layout')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/invoicing-guide.css') }}?v={{ filemtime(public_path('css/invoicing-guide.css')) }}">
@endpush

@section('content')
<article class="invoice-guide">
    <header class="guide-hero biz-island">
        <div>
            <p class="guide-label">Guide pratique · 976</p>
            <h1>Facturation électronique à Mayotte</h1>
            <p>Votre entreprise est établie à Mayotte ? La TVA n’y est pas applicable. Vous êtes en principe hors du champ de la facturation électronique obligatoire. Certaines opérations nécessitent tout de même une transmission de données.</p>
            <a class="primary" href="#situations">Trouver mon cas <span aria-hidden="true">↓</span></a>
        </div>
        @include('tools.invoicing-illustration')
    </header>
    <p class="guide-byline">Par Prokejem · Mis à jour le <time datetime="{{ $meta['updated'] }}">18 décembre 2026</time></p>
    <section class="faq" id="situations">
        <h2>Où est établi votre client ?</h2>
        <p>Choisissez le cas qui se rapproche de votre opération. Ces exemples concernent un fournisseur établi à Mayotte.</p>
        <details open name="customer">
            <summary>Je travaille pour une entreprise à Mayotte</summary>
            <p>Pour une prestation locale entre deux entreprises mahoraises, vérifiez l’identité du client, le lieu et la nature de la prestation. Pour une opération locale sans TVA à 650 €, le total à régler reste 650 €. Le générateur indique la mention de TVA locale. Vérifiez à part si votre transaction relève d’une obligation de transmission de données.</p>
        </details>
        <details name="customer">
            <summary>Je fournis un service à une entreprise en métropole</summary>
            <p>Dans le cas décrit par la DGFiP pour un client assujetti établi en métropole, en Guadeloupe, en Martinique ou à La Réunion, le fournisseur mahorais reste hors du circuit de facturation électronique. C’est le client qui transmet les données d’acquisition. Confirmez le lieu d’imposition du service avant de choisir la mention de TVA.</p>
        </details>
        <details name="customer">
            <summary>Je livre des biens ou je vends à un particulier</summary>
            <p>Vérifiez la destination des biens, le lieu de l’opération et le statut du client. Selon la transaction, des données peuvent devoir être transmises à l’administration. Une livraison hors de Mayotte demande une vérification distincte des taxes et des formalités applicables.</p>
        </details>
    </section>
    <section class="card guide-checks">
        <h2>Préparer un document pour une opération locale</h2>
        <p>Les deux formulaires ci-dessous présélectionnent Mayotte et le régime local sans TVA. Vérifiez ces choix avant l’émission.</p>
        <div class="guide-actions">
            <a class="primary" href="{{ route('tools.no-vat-invoice', ['territoire' => 'mayotte']) }}">Créer une facture à Mayotte →</a>
            <a class="secondary" href="{{ route('tools.create-quote', ['territoire' => 'mayotte']) }}">Créer un devis</a>
        </div>
    </section>
    <section>
        <h2>Faut-il suivre le calendrier 2026 et 2027 ?</h2>
        <p>Le <a href="{{ route('tools.e-invoicing') }}">calendrier national de la facturation électronique</a> dépend du champ de la réforme. Distinguez l’envoi de factures structurées entre entreprises de la transmission de données fiscales, appelée <em>e-reporting</em>. Prokejem prépare un PDF. Une éventuelle déclaration reste à effectuer séparément.</p>
        <p>Consultez la <a href="https://www.impots.gouv.fr/sites/default/files/media/1_metier/2_professionnel/EV/2_gestion/290_facturation_electronique/faq_drom.pdf#page=2">fiche officielle de la DGFiP sur Mayotte et la Guyane (PDF, page 2)</a>. En cas de doute, soumettez votre opération à votre service des impôts des entreprises.</p>
    </section>
</article>
@include('tools.business-links')
@endsection
