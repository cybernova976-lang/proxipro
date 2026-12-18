{{-- Accueil connecté : découverte au centre, espace personnel et aide dans le rail. --}}
@extends('layouts.app')

@section('title', 'Accueil - Prokejem')

@push('styles')
<link rel="preload" as="image" href="{{ asset($pkRole === 'client' ? 'img/feed/neighbourhood.svg' : 'img/feed/routes.svg') }}">
<link rel="stylesheet" href="{{ asset('css/feed.css') }}?v={{ @filemtime(public_path('css/feed.css')) ?: 1 }}">
@endpush

@section('content')
@php
    // Même lieu dans les deux modes, indépendamment des filtres propres à chaque fil.
    $pkAreaLabel = implode(', ', array_unique(array_filter([
        $geoCity, $pkTerritory?->label ?? $geoCountry,
    ])));
@endphp
<div class="pk-feed pk-feed--{{ $pkRole }}" id="pkFeed">
    <div class="pk-body">

        <div class="pk-welcome">

            @if($pkCanProvide)
                <div class="pk-welcome__line">
                    @if($pkRole === 'provider')
                        <h1 id="pkStateTitle">Votre activité prestataire</h1>
                    @endif
                    <nav class="pk-mode" aria-label="Utilisation de l’accueil">
                        <a href="{{ route('feed', ['mode' => 'client']) }}" @if($pkRole === 'client') aria-current="page" @endif>
                            <i class="fas fa-search" aria-hidden="true"></i> Je cherche un service
                        </a>
                        <a href="{{ route('feed', ['mode' => 'provider']) }}" @if($pkRole === 'provider') aria-current="page" @endif>
                            <i class="fas fa-briefcase" aria-hidden="true"></i> Mon activité prestataire
                        </a>
                    </nav>
                </div>
            @endif

            @if($pkRole === 'client')
                @include('feed.partials.client-welcome')
            @else
                @include('feed.partials.state-card')
            @endif
        </div>

        @if($pkRole === 'provider')
            @include('feed.partials.provider-shortcuts')
        @endif

        <div class="pk-main">
            @if($pkRole === 'client')
                <div id="pkClientActivity" data-refresh-url="{{ route('client-activity.refresh') }}" data-revision="{{ $pkClientActivity['revision'] }}">
                    @include('feed.partials.client-activity')
                </div>
                @include('feed.partials.problem-picker')
                {{-- Les personnes d'abord, puis leurs offres (décision du 22/11/2026). --}}
                @include('feed.partials.providers')
            @endif

            {{-- Zone 4 · le flux adapte au role --}}
            @php $pkShownInGrid = $pkFeedAds->count() + $pkFeedComplement->count(); @endphp
            <section class="pk-listings" id="services" aria-labelledby="pkFeedTitle" data-pk-ads="{{ $pkShownInGrid }}">
                <div class="pk-sechead pk-listings__head">
                    <div>
                        <h2 id="pkFeedTitle">{{ $pkFeedTitle }}</h2>
                        @if($pkRole === 'client')
                            <p class="pk-sechead__sub">
                                @include('feed.partials.territory-scope')
                            </p>
                        @endif
                    </div>
                    <div class="pk-listings__actions">
                        <a href="{{ $pkBrowseUrl }}" class="pk-sechead__more" aria-label="{{ $pkRole === 'provider' ? 'Tout voir – les demandes' : 'Tout voir – les offres' }}">
                            Tout voir <i class="fas fa-arrow-right" aria-hidden="true"></i>
                        </a>
                        @if($pkRole === 'client' && $pkFeedAds->isNotEmpty())
                            @include('feed.partials.ranking-disclosure')
                        @endif
                    </div>
                </div>

                @if($pkRole === 'client' && $pkFeedAds->isEmpty() && $pkEmptyLocal)
                    <div class="pk-feed-list" id="pkFeedList">@include('feed.partials.empty-local')</div>
                    @if($pkEmptyLocal['elsewhere']->isNotEmpty())
                        @include('feed.partials.elsewhere-offers')
                    @endif
                @else
                <div class="pk-feed-list" id="pkFeedList">
                    @forelse($pkFeedAds as $ad)
                        @include('feed.partials.ad-card', ['ad' => $ad, 'pkSaved' => $pkSavedAdIds])
                    @empty
                        <div class="pk-empty">
                            <i class="far fa-compass" aria-hidden="true"></i>
                            <h3>{{ $pkRole === 'provider' ? 'Aucune demande compatible pour le moment' : 'Aucune annonce à afficher pour le moment' }}</h3>
                            <p>
                                @if($pkRole === 'provider')
                                    Consultez toutes les demandes ou vérifiez les métiers indiqués dans votre profil.
                                @else
                                    Décrivez votre besoin : les prestataires inscrits pourront vous faire une proposition.
                                @endif
                            </p>
                            <a href="{{ $pkRole === 'provider' ? route('pro.onboarding') : route('demand.create') }}" class="pk-btn-outline">
                                {{ $pkRole === 'provider' ? 'Compléter mon activité' : 'Publier une demande' }}
                            </a>
                        </div>
                    @endforelse
                    @foreach($pkFeedComplement as $ad)
                        @include('feed.partials.ad-card', ['ad' => $ad, 'pkSaved' => $pkSavedAdIds, 'pkElsewhereAd' => true])
                    @endforeach
                    @if($pkRole === 'client' && $pkFeedAds->count() >= 4 && $pkShownInGrid < 6)
                        @include('feed.partials.feed-filler', ['pkFillerWide' => $pkShownInGrid === 4])
                    @endif
                </div>
                @endif

                @if($pkRole === 'client' && $pkFeedPagination?->hasPages())
                    <nav class="pk-feed-pagination" aria-label="Pages des offres de services">
                        @if($pkFeedPagination->previousPageUrl())
                            <a href="{{ $pkFeedPagination->previousPageUrl() }}" rel="prev"><i class="fas fa-chevron-left" aria-hidden="true"></i> Précédent</a>
                        @else
                            <span></span>
                        @endif
                        <span>Page {{ $pkFeedPagination->currentPage() }} sur {{ $pkFeedPagination->lastPage() }}</span>
                        @if($pkFeedPagination->nextPageUrl())
                            <a href="{{ $pkFeedPagination->nextPageUrl() }}" rel="next">Suivant <i class="fas fa-chevron-right" aria-hidden="true"></i></a>
                        @else
                            <span></span>
                        @endif
                    </nav>
                @endif

                @if($pkFeedAds->isNotEmpty())
                    <a href="{{ $pkBrowseUrl }}" class="pk-seeall">
                        <i class="fas fa-clipboard-list"></i>
                        {{ $pkRole === 'provider'
                            ? 'Voir toutes les demandes, la carte et les filtres'
                            : 'Voir tous les services, la carte et les filtres' }}
                        <i class="fas fa-arrow-right"></i>
                    </a>
                @endif
            </section>


        </div>

        {{-- Les repères restent à gauche pour les particuliers et à droite pour les prestataires. --}}
        @include('feed.partials.rail')

    </div>

    <div class="pk-toast" id="pkToast" role="status" aria-live="polite"></div>
</div>

{{-- La barre d'onglets mobile n'est plus incluse ici : elle est desormais
     rendue par layouts/app.blade.php pour apparaitre sur toutes les pages.
     L'inclure a nouveau ici en afficherait deux. --}}

{{-- Configuration transmise au script : aucune donnee sensible --}}
@php
    $pkFeedConfig = [
        'role' => $pkRole,
        'demandUrl' => route('demand.create'),
        'offerUrl' => route('ads.create'),
        'requestsUrl' => route('ads.index', ['type' => 'demandes']),
        'professionalsUrl' => route('feed.professionals', array_filter(['city' => $geoCity, 'country' => $geoCountry])),
        'saveUrl' => url('/ads/:id/toggle-save'),
        'categories' => $pkSearchIndex,
    ];
@endphp
<script type="application/json" id="pkFeedConfig">{!! Illuminate\Support\Js::encode($pkFeedConfig) !!}</script>
@endsection

@push('scripts')
<script src="{{ asset('js/feed.js') }}?v={{ @filemtime(public_path('js/feed.js')) ?: 1 }}" defer></script>
@if($pkRole === 'client')
<script src="{{ asset('js/pk-search.js') }}?v={{ @filemtime(public_path('js/pk-search.js')) ?: 1 }}" defer></script>
<script src="{{ asset('js/feed-client-activity.js') }}?v={{ @filemtime(public_path('js/feed-client-activity.js')) ?: 1 }}" defer></script>
@endif
@endpush
