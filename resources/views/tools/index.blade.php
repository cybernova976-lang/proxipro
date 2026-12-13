@extends('tools.layout')
@section('title', 'Prokejem Outils – Éditeur de PDF scanné, PDF en Word et services')
@section('description', 'Corrigez un PDF scanné en conservant la mise en page, récupérez du texte dans Word ou préparez une demande de service sur Prokejem.')
@section('content')
    <div class="intro">
        <h1>Prokejem <span>Outils</span></h1>
        <p>Des outils pratiques pour vos documents, votre activité et vos travaux.</p>
    </div>
    <section class="feature card">
        <div>
            <p class="category">Documents et PDF</p>
            <h2>Modifier un PDF scanné</h2>
            <p>Corrigez une ligne ou remplissez un formulaire directement sur le scan. Téléchargez une copie PDF qui garde la mise en page d’origine.</p>
            <a class="primary" href="{{ route('tools.pdf-editor') }}">Modifier mon PDF <span aria-hidden="true">→</span></a>
            <small>Gratuit · Sans inscription · Sur votre appareil</small>
        </div>
        <div class="feature-art">@include('tools.edit-symbol')</div>
    </section>
    <div class="related word-link">
        <span>Vous souhaitez récupérer le texte seul ?</span>
        <a href="{{ route('tools.pdf-converter') }}">Convertir un PDF en Word <span aria-hidden="true">→</span></a>
    </div>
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
