@extends('layouts.app')

@section('title', 'Tous les services - Prokejem')
@section('meta_description', 'Bricolage, ménage, jardinage, cours, aide à domicile : parcourez les services de Prokejem par catégorie et par métier, puis décrivez votre besoin.')

@push('meta')
    @include('partials.structured-data', ['pkStructuredData' => $structuredData])
@endpush

@push('styles')
<link rel="stylesheet" href="{{ asset('css/services.css') }}?v={{ @filemtime(public_path('css/services.css')) ?: 1 }}">
@endpush

@section('content')
<main class="pk-svc">
    <div class="pk-svc__shell">
        @include('services.partials.breadcrumb', ['pkSvcTrail' => [['Accueil', route('homepage')], ['Services', route('services.index')]]])

        <header class="pk-svc-hero">
            <div class="pk-svc-hero__text">
                <h1>Tous les services</h1>
                <p>Choisissez une catégorie, puis un métier. Vous avez déjà un nom ou une ville en tête ? Consultez <a href="{{ route('providers.index') }}">l’annuaire des prestataires</a>.</p>
            </div>
            <div class="pk-svc-hero__actions">
                <a class="pk-svc-btn" href="{{ route('demand.create') }}">Décrire mon besoin</a>
            </div>
        </header>

        <section class="pk-svc-section" aria-labelledby="pkSvcCategories">
            <h2 id="pkSvcCategories" class="pk-svc-title">Catégories</h2>
            <div class="pk-svc-catgrid">
                @foreach($categories as $category)
                    <a class="pk-svc-cat" href="{{ route('services.category', $category['slug']) }}">
                        <span class="pk-svc-cat__icon" aria-hidden="true"><i class="{{ $category['icon'] }}"></i></span>
                        <span class="pk-svc-cat__body">
                            <strong>{{ $category['name'] }}</strong>
                            @if($category['description'] !== '')
                                <small>{{ $category['description'] }}</small>
                            @endif
                        </span>
                    </a>
                @endforeach
            </div>
        </section>

        <section class="pk-svc-section" aria-labelledby="svc-advice">
            <h2 class="pk-svc-title" id="svc-advice">Comment comparer deux propositions ?</h2>
            <p>Pour repeindre une pièce, indiquez la surface des murs, leur état et la date souhaitée. Demandez ensuite si la préparation, la peinture et le déplacement sont compris dans le prix.</p>
            <p>Vous réalisez des travaux pour un client ? <a href="{{ route('tools.work-quote') }}">Préparez un devis de travaux</a> en séparant fournitures et main-d’œuvre.</p>
        </section>
        @include('services.partials.steps')
    </div>
</main>
@endsection
