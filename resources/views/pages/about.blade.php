@extends('layouts.app')
@section('title', 'Qui sommes-nous ? – Prokejem, services et outils en France')
@section('meta_description', 'Découvrez comment Prokejem met en relation particuliers et professionnels en France et propose des outils pour les devis, les factures et les PDF.')
@push('meta')
<script type="application/ld+json">{!! \Illuminate\Support\Js::encode(\App\Support\SeoStructuredData::forPlatform(true), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush
@push('styles')
<link rel="stylesheet" href="{{ asset('css/about.css') }}?v={{ filemtime(public_path('css/about.css')) }}">
@endpush
@section('content')
<div class="pk-about">
    <a class="pk-about__back" href="{{ route('homepage') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> Accueil</a>
    <header>
        <div>
            <p class="pk-about__label">Qui sommes-nous ?</p>
            <h1>Prokejem, <span>des services près de chez vous</span></h1>
            <p>{{ \App\Support\SeoStructuredData::IDENTITY }}</p>
            <p>Partout en France, en métropole et en outre-mer, trouvez de l’aide sur place ou à distance.</p>
            <a class="pk-about__button" href="{{ route('providers.index') }}">Découvrir les prestataires <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
        </div>
        <img src="{{ asset('images/home/artisan-maison-panorama-960.webp') }}" width="960" height="480" alt="">
    </header>
    <section aria-labelledby="about-role">
        <h2 id="about-role">Notre rôle au quotidien</h2>
        <div class="pk-about__grid">
            <article>
                <i class="fas fa-pen" aria-hidden="true"></i>
                <h3>Décrire un besoin</h3>
                <p>Un robinet qui fuit, un ordinateur à installer, des cours à domicile… Choisissez un exemple et précisez votre demande avec nos questions guidées.</p>
                <a href="{{ route('demand.create') }}">Publier gratuitement</a>
            </article>
            <article>
                <i class="fas fa-comments" aria-hidden="true"></i>
                <h3>Choisir en confiance</h3>
                <p>Vous échangez par message, puis convenez du prix et de la date ensemble. Le prestataire que vous choisissez réalise la mission.</p>
                <a href="{{ route('legal.platform-rules') }}">Comprendre les règles</a>
            </article>
            <article>
                <i class="fas fa-toolbox" aria-hidden="true"></i>
                <h3>Proposer ses services</h3>
                <p>Particulier ou professionnel, présentez vos compétences et vos réalisations. L’inscription est gratuite. Des options payantes permettent de gagner en visibilité.</p>
                <a href="{{ route('public.provider-offers') }}">Voir les offres prestataires</a>
            </article>
        </div>
    </section>
    <section class="pk-about__tools" aria-labelledby="about-tools">
        <div>
            <h2 id="about-tools">Prokejem Outils, pour vos documents</h2>
            <p>Un client accepte votre devis ? Reprenez ses coordonnées et vos prestations pour établir la facture.
                Vous pouvez aussi remplir un formulaire ou corriger un document scanné, même si vous n’avez publié aucune annonce.</p>
            <a href="{{ route('tools.index') }}">Voir tous les outils <span aria-hidden="true">→</span></a>
        </div>
        <nav aria-label="Accès rapide aux outils">
            <a href="{{ route('tools.create-quote') }}">Créer un devis</a>
            <a href="{{ route('tools.create-invoice') }}">Créer une facture</a>
            <a href="{{ route('tools.e-invoicing') }}">Comprendre la facturation électronique</a>
            <a href="{{ route('tools.pdf-form') }}">Remplir un formulaire PDF</a>
            <a href="{{ route('tools.pdf-editor') }}">Modifier un PDF scanné</a>
        </nav>
    </section>
    <section class="pk-about__questions" aria-labelledby="about-answers">
        <h2 id="about-answers">Questions fréquentes sur Prokejem</h2>
        <details><summary>Où peut-on utiliser Prokejem ?</summary>
            <p>En France métropolitaine et en outre-mer. Pour une intervention à domicile, vérifiez la ville et la zone de déplacement du prestataire.
                Pour des cours ou une assistance informatique, vous pouvez convenir ensemble d’une séance à distance.</p></details>
        <details><summary>Qui réalise la prestation et fixe son prix ?</summary>
            <p>Vous choisissez le prestataire et convenez ensemble du prix, du délai et des travaux à réaliser. Prokejem facilite la mise en relation et les échanges. Le prestataire réalise la mission.</p></details>
        <details><summary>Comment trouver un professionnel pour mon projet ?</summary>
            <p>Parcourez les <a href="{{ route('services.index') }}">services par métier</a> ou <a href="{{ route('demand.create') }}">décrivez votre besoin</a>.
                Pour comparer les propositions, précisez votre commune, les dimensions ou quantités utiles et la date souhaitée.</p></details>
        <details><summary>Comment faire connaître mon activité ?</summary>
            <p>Présentez vos compétences, vos réalisations et votre zone d’intervention dans votre profil. Depuis votre espace, vous pouvez partager le lien de votre profil ou son QR code.
                <a href="{{ route('public.provider-offers') }}">Découvrir les offres prestataires</a>.</p></details>
    </section>
    <section class="pk-about__facts" aria-labelledby="about-company">
        <div>
            <h2 id="about-company">L’entreprise derrière Prokejem</h2>
            <p>En octobre 2026, Hardali SAID a lancé Prokejem après avoir souvent aidé sa voisine à trouver un professionnel pour les travaux qu’il ne pouvait pas réaliser lui-même.</p>
            <p>{{ config('legal.entity_name') }} · {{ config('legal.entity_form') }}</p>
            <p>Siège social au {{ config('legal.address') }}</p>
            <p>SIREN {{ config('legal.registration_number') }}</p>
            <a href="https://annuaire-entreprises.data.gouv.fr/entreprise/{{ preg_replace('/\D/', '', config('legal.registration_number')) }}" rel="noopener noreferrer" target="_blank">Vérifier sur l’Annuaire des Entreprises <i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
        </div>
        <div>
            <h2>Une question ?</h2>
            <p>Besoin d’aide pour une demande ou pour votre profil ?</p>
            <a href="{{ route('contact.index') }}">Contacter l’équipe</a>
            <a href="{{ route('legal.mentions') }}">Mentions légales</a>
            <a href="{{ route('press') }}">Espace presse et logos</a>
            @foreach(\App\Support\SeoStructuredData::socialProfiles() as $network => $url)
                <a href="{{ $url }}" rel="me noopener noreferrer" target="_blank">Prokejem sur {{ $network === 'linkedin' ? 'LinkedIn' : ucfirst($network) }} ↗</a>
            @endforeach
        </div>
    </section>
</div>
@endsection
