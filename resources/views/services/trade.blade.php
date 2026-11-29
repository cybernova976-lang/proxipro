@extends('layouts.app')

@php
    $pkSvcPlace = $cityName ? \App\Support\ServicePageCatalog::inCity($cityName) : null;
    $pkSvcHeading = $pkSvcPlace ? $trade['name'].' '.$pkSvcPlace : $trade['name'];
    $pkSvcDescription = $hasSupply
        ? $pkSvcHeading.' : consultez les prestataires inscrits et leurs offres sur Prokejem, ou décrivez votre besoin pour recevoir des propositions.'
        : $pkSvcHeading.' : décrivez votre besoin sur Prokejem, comparez les propositions et choisissez le prestataire qui vous convient.';
    $pkSvcDemandUrl = route('demand.create', ['category' => $category['name'], 'subcategory' => $trade['name']]);
    $pkSvcTradeUrl = route('services.trade', [$category['slug'], $trade['slug']]);
    $pkSvcOtherCities = collect($cities)->except($citySlug ?? '');
@endphp

@section('title', $pkSvcHeading.' : prestataires et offres - Prokejem')
@section('meta_description', Str::limit($pkSvcDescription, 160))

@push('meta')
    @if($hasSupply)
        @include('partials.structured-data', ['pkStructuredData' => $structuredData])
    @else
        <meta name="robots" content="noindex,follow">
    @endif
@endpush

@push('styles')
<link rel="stylesheet" href="{{ asset('css/services.css') }}?v={{ @filemtime(public_path('css/services.css')) ?: 1 }}">
@endpush

@section('content')
<main class="pk-svc">
    <div class="pk-svc__shell">
        @include('services.partials.breadcrumb', ['pkSvcTrail' => $breadcrumb])

        <header class="pk-svc-hero {{ mb_strlen($pkSvcHeading) > 48 ? 'is-long' : '' }}">
            <div class="pk-svc-hero__text">
                <a class="pk-svc-hero__kicker" href="{{ route('services.category', $category['slug']) }}"><i class="{{ $category['icon'] }}" aria-hidden="true"></i> {{ $category['name'] }}</a>
                <h1>{{ $pkSvcHeading }}</h1>
                @if($hasSupply)
                    <p>Consultez les prestataires inscrits et leurs offres, ou décrivez votre besoin pour recevoir des propositions.</p>
                @else
                    <p>Aucun prestataire n’est encore inscrit pour ce métier. Vous pouvez tout de même décrire votre besoin : il reste visible des prestataires qui consultent les demandes.</p>
                @endif
            </div>
            <div class="pk-svc-hero__actions">
                <a class="pk-svc-btn" href="{{ $pkSvcDemandUrl }}" rel="nofollow">Décrire mon besoin</a>
                <p class="pk-svc-aside">Vous exercez ce métier ? <a href="{{ route('public.provider-offers') }}">Proposer mes services</a></p>
            </div>
        </header>

        @include('services.partials.listings', [
            'pkSvcProvidersTitle' => $pkSvcPlace ? 'Prestataires inscrits '.$pkSvcPlace : 'Prestataires inscrits',
            'pkSvcOffersTitle' => $pkSvcPlace ? 'Offres de service '.$pkSvcPlace : 'Offres de service',
        ])

        @if($pkSvcOtherCities->isNotEmpty() || $cityName)
            <section class="pk-svc-section" aria-labelledby="pkSvcCities">
                <h2 id="pkSvcCities" class="pk-svc-title">{{ $cityName ? 'Ailleurs' : 'Par ville' }}</h2>
                <div class="pk-svc-chips">
                    @if($cityName)
                        <a class="pk-svc-chip" href="{{ $pkSvcTradeUrl }}">Toutes les villes</a>
                    @endif
                    @foreach($pkSvcOtherCities as $pkSvcCitySlug => $pkSvcCityName)
                        <a class="pk-svc-chip is-on" href="{{ route('services.city', [$category['slug'], $trade['slug'], $pkSvcCitySlug]) }}">{{ $pkSvcCityName }}</a>
                    @endforeach
                </div>
            </section>
        @endif

        @include('services.partials.checks')
        @include('services.partials.steps')

        @if($siblings->isNotEmpty())
            <section class="pk-svc-section" aria-labelledby="pkSvcSiblings">
                <h2 id="pkSvcSiblings" class="pk-svc-title">Autres métiers : {{ $category['name'] }}</h2>
                <div class="pk-svc-chips">
                    @foreach($siblings as $sibling)
                        @if($sibling['hasSupply'])
                            <a class="pk-svc-chip is-on" href="{{ route('services.trade', [$category['slug'], $sibling['slug']]) }}">{{ $sibling['name'] }}</a>
                        @else
                            <a class="pk-svc-chip" href="{{ route('services.trade', [$category['slug'], $sibling['slug']]) }}" rel="nofollow">{{ $sibling['name'] }}</a>
                        @endif
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</main>
@endsection
