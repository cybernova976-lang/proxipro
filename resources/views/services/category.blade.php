@extends('layouts.app')

@section('title', $category['name'].' : métiers, prestataires et offres - Prokejem')
@section('meta_description', Str::limit(Str::squish($copy['intro']), 160))

@push('meta')
    @include('partials.structured-data', ['pkStructuredData' => $structuredData])
@endpush

@push('styles')
<link rel="stylesheet" href="{{ asset('css/services.css') }}?v={{ @filemtime(public_path('css/services.css')) ?: 1 }}">
@endpush

@section('content')
@php
    $pkSvcDemandUrl = route('demand.create', ['category' => $category['name']]);
    $pkSvcHasSupply = $trades->contains('hasSupply', true);
@endphp
<main class="pk-svc">
    <div class="pk-svc__shell">
        @include('services.partials.breadcrumb', ['pkSvcTrail' => [
            ['Accueil', route('homepage')],
            ['Services', route('services.index')],
            [$category['name'], route('services.category', $category['slug'])],
        ]])

        <header class="pk-svc-hero">
            <div class="pk-svc-hero__text">
                <span class="pk-svc-hero__icon" aria-hidden="true"><i class="{{ $category['icon'] }}"></i></span>
                <h1>{{ $category['name'] }}</h1>
                <p>{{ $copy['intro'] }}</p>
            </div>
            <div class="pk-svc-hero__actions">
                <a class="pk-svc-btn" href="{{ $pkSvcDemandUrl }}" rel="nofollow">Décrire mon besoin</a>
                <p class="pk-svc-aside">Vous exercez dans ce domaine ? <a href="{{ route('public.provider-offers') }}">Proposer mes services</a></p>
            </div>
        </header>

        <section class="pk-svc-section" aria-labelledby="pkSvcTrades">
            <h2 id="pkSvcTrades" class="pk-svc-title">Métiers</h2>
            @if($pkSvcHasSupply)
                <p class="pk-svc-note">En couleur : des prestataires sont déjà inscrits.</p>
            @endif
            <div class="pk-svc-chips">
                @foreach($trades as $trade)
                    @if($trade['hasSupply'])
                        <a class="pk-svc-chip is-on" href="{{ route('services.trade', [$category['slug'], $trade['slug']]) }}">{{ $trade['name'] }}</a>
                    @else
                        <a class="pk-svc-chip" href="{{ route('services.trade', [$category['slug'], $trade['slug']]) }}" rel="nofollow">{{ $trade['name'] }}</a>
                    @endif
                @endforeach
            </div>
        </section>

        @include('services.partials.listings')
        @include('services.partials.checks')
        @include('services.partials.steps')
        <nav class="pk-svc-section" aria-label="Autres recherches">
            <a href="{{ route('providers.index') }}">Chercher un prestataire par ville</a> ·
            <a href="{{ route('guides.index') }}">Conseils pour préparer une demande</a>
        </nav>
    </div>
</main>
@endsection
