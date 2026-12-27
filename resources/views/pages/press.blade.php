@extends('layouts.app')
@section('title', 'Presse et partage – Présenter Prokejem')
@section('meta_description', 'Retrouvez la présentation officielle de Prokejem, son logo, son visuel, un QR code et des textes à partager pour faire connaître les services et les outils.')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/press.css') }}?v={{ filemtime(public_path('css/press.css')) }}">
@endpush
@push('scripts')
<script defer src="{{ asset('js/press.js') }}?v={{ filemtime(public_path('js/press.js')) }}"></script>
@endpush
@section('content')
@php
    $campaigns = app(\App\Services\CampaignTracker::class);
    $profiles = \App\Support\SeoStructuredData::socialProfiles();
    $story = 'Avant Prokejem, la voisine de Hardali SAID lui demandait régulièrement de l’aide pour des travaux. Il en réalisait certains. Pour les autres, il lui fallait trouver un professionnel à recommander. Cette recherche répétée lui a donné l’idée de Prokejem. Il a lancé le projet seul en octobre 2026 à Mamoudzou, à Mayotte.';
    $example = 'Pour faire monter une armoire, on peut préciser sa commune, les dimensions du meuble et la date souhaitée, puis échanger avec un prestataire. L’artisan peut préparer un devis et le transformer en facture. Les outils restent accessibles même si le client est venu par le bouche-à-oreille.';
    $facts = implode("\n\n", [
        'PROKEJEM — Présentation de l’entreprise',
        \App\Support\SeoStructuredData::IDENTITY.' La plateforme s’adresse à la France métropolitaine et à l’outre-mer.',
        $story, $example,
        'SIREN '.config('legal.registration_number').' · '.config('legal.entity_form'),
        'Contact presse · '.config('site.support_email'),
        route('homepage'), route('press'), ...array_values($profiles),
    ]);
    $materials = [
        ['website', 'Site ou annuaire', 'homepage', \App\Support\SeoStructuredData::IDENTITY.' Sur Prokejem Outils, vous pouvez aussi créer des devis et des factures ou modifier des PDF.'],
        ['facebook', 'Facebook', 'services.index', 'Un meuble à monter, une aide pour le jardin ou un cours à domicile ? Sur Prokejem, trouvez un prestataire près de chez vous ou proposez vos services.'],
        ['linkedin', 'LinkedIn', 'public.provider-offers', 'Vous êtes indépendant ? Présentez votre métier sur Prokejem, échangez avec de futurs clients et préparez vos devis et vos factures en ligne.'],
        ['whatsapp', 'WhatsApp', 'tools.index', 'Voici Prokejem Outils pour préparer un devis, remplir un formulaire ou modifier un PDF depuis ton téléphone ou ton ordinateur.'],
    ];
    $qr = app(\App\Services\ProfileShareKit::class)->svg($campaigns->taggedUrl(route('homepage'), 'qr', 'print', 'presentation'), 'Accéder à Prokejem');
@endphp
<div class="pk-press">
    <nav aria-label="Fil d’Ariane"><a href="{{ route('homepage') }}">Accueil</a> / <a href="{{ route('about') }}">Qui sommes-nous ?</a> / Presse</nav>
    <header>
        <div>
            <span>Presse et partage</span>
            <h1>Présenter Prokejem</h1>
            <p>{{ \App\Support\SeoStructuredData::IDENTITY }}</p>
            <p>En France métropolitaine et en outre-mer, chacun peut <a href="{{ route('services.index') }}">chercher un service</a> ou <a href="{{ route('public.provider-offers') }}">proposer son savoir-faire</a>. <a href="{{ route('tools.index') }}">Prokejem Outils</a> permet aussi de créer des devis et des factures, de remplir un formulaire ou de corriger un PDF scanné.</p>
            <a class="pp-action" href="{{ route('contact.index') }}">Contacter l’équipe <span aria-hidden="true">→</span></a>
            @foreach($profiles as $network => $url)
                <a class="pp-social" href="{{ $url }}" rel="me noopener noreferrer" target="_blank">Prokejem sur {{ $network === 'linkedin' ? 'LinkedIn' : ucfirst($network) }} ↗</a>
            @endforeach
        </div>
        <div class="pp-assets">
            <img src="{{ asset('images/brand/prokejem-logo-transparent.png') }}" alt="Prokejem">
            <a href="{{ asset('images/brand/prokejem-logo-transparent.png') }}" download="prokejem-logo.png">Télécharger le logo (PNG)</a>
            <a href="{{ asset('images/brand/prokejem-symbol-1024.png') }}" download="prokejem-symbole.png">Logo carré (1 024 × 1 024)</a>
            <a href="{{ asset('images/social-card.png') }}" download="prokejem.png">Visuel de partage (1 200 × 630)</a>
            <a href="{{ asset('images/brand/prokejem-services-couverture.png') }}" download>Bannière des services (PNG)</a>
            <a href="{{ asset('images/brand/prokejem-facebook.png') }}" download>Couverture Facebook (PNG)</a>
            <small>Les deux illustrations de métiers ont été créées avec l’aide de l’IA.</small>
            <a href="{{ asset('images/brand/prokejem-linkedin.png') }}" download>Couverture LinkedIn (1 512 × 256)</a>
        </div>
    </header>
    <div class="pp-story" id="histoire">
        <div>
            <h2>Comment est né Prokejem ?</h2>
            <p>{{ $story }}</p>
            <p>{{ $example }} <a href="{{ route('tools.create-quote') }}">Essayer sur un devis</a>.</p>
        </div>
        <aside aria-label="Informations presse">
            <h3>Pour les rédactions</h3>
            <p>Hardali SAID, fondateur<br><a href="mailto:{{ config('site.support_email') }}">{{ config('site.support_email') }}</a></p>
            <a href="data:text/plain;charset=utf-8;base64,{{ base64_encode($facts) }}" download="prokejem-presentation.txt">Télécharger la fiche de présentation (TXT)</a>
        </aside>
    </div>
    <h2>Un texte pour chaque support</h2>
    <p>Copiez le texte et son lien, puis adaptez-les avant publication.</p>
    <div class="pp-grid">
        @foreach($materials as [$source, $name, $destination, $message])
            <article>
                <h3>{{ $name }}</h3>
                <p>{{ $message }}</p>
                <a href="{{ route($destination) }}">{{ parse_url(route($destination), PHP_URL_HOST) }}{{ parse_url(route($destination), PHP_URL_PATH) }}</a>
                <button hidden type="button" class="pp-action" data-copy="{{ $source }}">Copier le texte et le lien</button>
                <textarea hidden readonly aria-label="Texte pour {{ $name }}" rows="6">{{ $message }}{{ "\n\n" }}{{ $source === 'website' ? route($destination) : $campaigns->taggedUrl(route($destination), $source, 'social', 'presentation') }}</textarea>
                <small role="status"></small>
            </article>
        @endforeach
    </div>
    <section>
        {!! $qr !!}
        <div>
            <h2>Sur une affiche ou un dépliant</h2>
            <p>En scannant ce code avec son téléphone, votre lecteur arrive sur l’accueil de Prokejem.</p>
            <a download="prokejem-qr.svg" href="data:image/svg+xml;base64,{{ base64_encode($qr) }}">Télécharger le QR code (SVG)</a>
        </div>
    </section>
    <footer><a href="{{ route('about') }}">L’entreprise et ses coordonnées</a> · <a href="{{ route('legal.mentions') }}">Mentions légales</a></footer>
</div>
@endsection
