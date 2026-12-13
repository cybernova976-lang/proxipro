@extends('tools.layout')
@section('title', 'Prokejem Outils – PDF en Word, devis et demandes de services')
@section('description', 'Convertissez gratuitement un PDF scanné en document Word, découvrez les devis et factures de l’espace Pro ou rédigez une demande de service guidée.')
@section('content')
    <div class="intro">
        <h1>Prokejem <span>Outils</span></h1>
        <p>Des outils pratiques pour vos documents, votre activité et vos travaux.</p>
    </div>
    <section class="feature card">
        <div>
            <p class="category">Documents et PDF</p>
            <h2>Du PDF scanné au Word modifiable</h2>
            <p>Retrouvez le texte d’un scan ou d’une photo. Relisez-le, corrigez-le et téléchargez votre document Word.</p>
            <a class="primary" href="{{ route('tools.pdf-converter') }}">Convertir un PDF en Word <span aria-hidden="true">→</span></a>
            <small>Gratuit · Sans inscription · Sur votre appareil</small>
        </div>
        <div class="feature-art">@include('tools.pdf-symbol')</div>
    </section>
    <div class="others">
        <article class="card">
            <p class="category">Outils professionnels</p>
            <h2>Devis et factures</h2>
            <p>Préparez vos documents professionnels et suivez vos clients depuis l’espace Pro.</p>
            <a href="{{ route('quote-tool.landing') }}">Découvrir l’espace Pro <span aria-hidden="true">→</span></a>
        </article>
        <article class="card">
            <p class="category">Travaux et services</p>
            <h2>Rédaction de ma demande</h2>
            <p>Répondez à quelques questions pour décrire votre besoin à des prestataires.</p>
            <a href="{{ route('demand.create') }}">Préparer ma demande <span aria-hidden="true">→</span></a>
        </article>
    </div>
@endsection
