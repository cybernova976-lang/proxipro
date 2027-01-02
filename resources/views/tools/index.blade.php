@extends('tools.layout')
@if($tool === 'index')
    @push('head')
        <link rel="stylesheet" href="{{ asset('css/tools-resume.css') }}?v={{ filemtime(public_path('css/tools-resume.css')) }}">
        @vite('resources/js/pdf-form/hub.js')
    @endpush
@endif
@section('content')
    @php($converting = $tool === 'convert')
    @if($converting)
        <div class="hub-hero">
            <div>
                <h1>Convertir <span>un fichier</span></h1>
                <p>Choisissez ce que vous voulez obtenir. Pour réunir plusieurs photos dans un document, sélectionnez « Image en PDF ».</p>
                <div class="benefits">Sur mobile et ordinateur</div>
            </div>
            @include('tools.illustration')
        </div>
        <section aria-labelledby="catalog-title">
            <div class="catalog-head"><h2 id="catalog-title">Conversions disponibles</h2></div>
            <div class="catalog-grid conversion-grid">
                @foreach($items as $key => $entry)
                    <a class="tool-card card" href="{{ route('tools.'.$key) }}">
                        @include('tools.icon', ['icon' => $key, 'color' => $entry['color']])
                        <div><h3>{{ $entry['name'] }}</h3><p>{{ $entry['short'] }}</p></div>
                        <svg class="tool-arrow" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"><path d="M4 12h16m-7-7 7 7-7 7"/></svg>
                    </a>
                @endforeach
            </div>
        </section>
        <section class="faq">
            <h2>Quel format choisir ?</h2>
            <details open>
                <summary>Je veux reprendre le texte d’un scan dans Word</summary>
                <p>Avec <a href="{{ route('tools.pdf-converter') }}">PDF en Word</a>, la reconnaissance optique de caractères (OCR) vous permet de relire et corriger le texte avant de créer le fichier DOCX. La disposition des colonnes et des tableaux peut changer. Pour corriger quelques mots sur la page, utilisez <a href="{{ route('tools.pdf-editor') }}">l’éditeur PDF</a>.</p>
            </details>
            <details>
                <summary>Je dois joindre plusieurs justificatifs en un seul fichier</summary>
                <p>Choisissez <a href="{{ route('tools.image-pdf') }}">Image en PDF</a>, sélectionnez les photos et classez-les dans l’ordre souhaité. Chaque image occupe une page. Si le site de dépôt limite les pièces jointes à 2 Mo, ouvrez <a href="{{ route('tools.compress') }}">Compresser un fichier</a> et choisissez cette taille maximale.</p>
            </details>
            <details>
                <summary>Je veux une image pour une présentation ou un site web</summary>
                <p>Utilisez le JPG pour une photo, le PNG pour du texte fin ou un logo transparent et le WebP pour le web. Vous pouvez <a href="{{ route('tools.word-image') }}">convertir un document Word en image</a>, <a href="{{ route('tools.pdf-image') }}">extraire une page de PDF</a> ou <a href="{{ route('tools.image-converter') }}">changer le format d’une image</a>. Pour ajouter une légende, choisissez <a href="{{ route('tools.photo-editor') }}">Modifier une photo</a>.</p>
            </details>
        </section>
    @else
        @include('tools.catalog')
        @include('tools.model-dialog')
        @include('tools.business-links')
        <div class="hub-documents">
            <a class="hub-invoicing" href="{{ route('tools.e-invoicing') }}#calendrier">Calendrier de la facturation électronique →</a>
            @auth
                <a href="{{ route('pro.dashboard') }}">Retrouver mes devis et mes factures dans mon espace pro →</a>
            @else
                <a href="{{ route('quote-tool.landing') }}">Découvrir les générateurs et le suivi des règlements →</a>
            @endauth
        </div>
        <section class="more-tools">
            <div><h2>Outils professionnels</h2><a href="{{ route('quote-tool.landing') }}">Découvrir l’espace pro →</a></div>
            <div><h2>Travaux et services</h2><a href="{{ route('demand.create') }}">Déposer une demande de service →</a></div>
            <div><h2>Annuaire des prestataires</h2><a href="{{ route('services.index') }}">Trouver un service par métier →</a></div>
        </section>
    @endif
@endsection
