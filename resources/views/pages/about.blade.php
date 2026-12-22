@extends('layouts.app')
@section('title', 'Qui sommes-nous ? — Prokejem')
@section('meta_description', 'Avec Prokejem, trouvez un prestataire ou proposez vos services partout en France, en métropole et en outre-mer. Découvrez les profils et les avis de mission.')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/about.css') }}?v={{ filemtime(public_path('css/about.css')) }}">
@endpush
@section('content')
<div class="pk-about">
    <a class="pk-about__back" href="{{ route('homepage') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> Accueil</a>
    <header>
        <div>
            <p class="pk-about__label">Qui sommes-nous ?</p>
            <h1>Les savoir-faire <span>près de chez vous.</span></h1>
            <p>Partout en France, en métropole et en outre-mer, Prokejem vous aide à trouver un prestataire près de chez vous ou à proposer vos services, sur place ou à distance.</p>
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
    <section class="pk-about__facts" aria-labelledby="about-company">
        <div>
            <h2 id="about-company">L’entreprise derrière Prokejem</h2>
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
        </div>
    </section>
</div>
@endsection
