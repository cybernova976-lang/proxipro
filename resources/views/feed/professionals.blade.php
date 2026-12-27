@extends('layouts.app')
@section('title', 'Annuaire des prestataires — Prokejem')
@section('meta_description', 'Trouvez des prestataires par métier et par ville. Consultez leurs profils, leurs tarifs publics et leurs réalisations sur Prokejem.')
@push('meta')
    @if(request()->routeIs('providers.index') && request()->hasAny(['category','subcategory','q','city','country','page']))
        <meta name="robots" content="noindex,follow">
    @endif
@endpush
@push('styles')
<link rel="stylesheet" href="{{ asset('css/provider-directory.css') }}?v={{ @filemtime(public_path('css/provider-directory.css')) ?: 1 }}">
@endpush
@section('content')
@php $directoryRoute = request()->routeIs('providers.index') ? 'providers.index' : 'feed.professionals'; @endphp
<div class="container provider-directory">
    <header class="directory-heading">
        <a href="{{ route(auth()->check() ? 'feed' : 'homepage') }}" class="directory-back">← Retour à l’accueil</a>
        <h1>Annuaire des prestataires</h1>
        @guest
            <p>Consultez les profils sans compte. Connectez-vous pour échanger.</p>
            <p>Recherchez un métier et une ville, puis comparez les réalisations et la zone d’intervention.
                Si vous hésitez sur le métier à choisir, <a href="{{ route('services.index') }}">parcourez les services par catégorie</a>.</p>
        @else
            <p>Comparez les services, les réalisations et les avis. Puis échangez avec le prestataire de votre choix.</p>
        @endguest
    </header>
    <form class="directory-search" method="GET" action="{{ route($directoryRoute) }}" role="search" aria-label="Rechercher un prestataire">
        <div class="directory-filter-fields{{ $subcategory ? ' has-specialty' : '' }}">
            <div class="directory-field">
                <label for="directorySearch">Métier ou nom</label>
                <input id="directorySearch" name="q" value="{{ $search }}" maxlength="100" placeholder="Ex. plombier" type="search">
            </div>
            <div class="directory-field">
                <label for="directoryCity">Ville</label>
                <input id="directoryCity" name="city" value="{{ $city }}" maxlength="120" placeholder="Saisissez une ville" aria-describedby="directoryLocationHelp">
            </div>
            <div class="directory-field">
                <label for="directoryCountry">Pays / Département</label>
                <select id="directoryCountry" name="country">
                    <option value="">Tous</option>
                    @foreach($directoryCountries->merge([$country])->filter()->unique()->sort() as $choice)
                        <option value="{{ $choice }}" @selected($country === $choice)>{{ $choice }}</option>
                    @endforeach
                </select>
            </div>
            <div class="directory-field directory-category">
                <label for="proCategoryFilter">Catégorie</label>
                <select id="proCategoryFilter" name="category">
                    <option value="">Toutes</option>
                    @foreach($categories as $catName => $catData)
                        <option value="{{ $catName }}" @selected($category === $catName)>{{ $catName }}</option>
                    @endforeach
                </select>
            </div>
            @if($subcategory)
                <div class="directory-field directory-specialty">
                    <label for="directorySpecialty">Spécialité</label>
                    <select name="subcategory" id="directorySpecialty"><option value="{{ $subcategory }}">{{ $subcategory }}</option><option value="">Toutes les spécialités</option></select>
                </div>
            @endif
        </div>
        <button class="directory-button directory-button-primary" type="submit">Rechercher</button>
        <p id="directoryLocationHelp" class="directory-help">La ville est celle du profil. Confirmez le déplacement avec le prestataire.</p>
    </form>
    <div class="directory-results">
        <div><h2 role="status">{{ $professionals->total() }} profil{{ $professionals->total() > 1 ? 's' : '' }} trouvé{{ $professionals->total() > 1 ? 's' : '' }}</h2>
        <p>Classement par nom, avec ou sans abonnement</p>
        @if($search !== '' || $city !== '' || $country !== '' || $category || $subcategory)
            <p class="directory-applied" aria-label="Filtres appliqués">
                <strong>Filtres appliqués :</strong>
                @foreach(collect([$search, $city, $country, $subcategory ?: $category])->filter()->unique() as $activeFilter)
                    <span>{{ $activeFilter }}</span>
                @endforeach
            </p>
        @endif
        </div>
        @if($search || $city || $country || $category || $subcategory)
            <a href="{{ route($directoryRoute) }}">Effacer les filtres</a>
        @endif
    </div>
    <div class="directory-grid" id="prosGrid">
        @forelse($professionals as $pro)
            @include('profile.partials.directory-card', ['pro' => $pro])
        @empty
            <section class="directory-empty">
                <h2>Aucun profil ne correspond à ces critères</h2>
                <p>Essayez un autre métier ou élargissez vous-même la recherche. Nous n’ajoutons pas de résultats hors de votre sélection.</p>
                <a class="directory-button directory-button-primary" href="{{ route($directoryRoute, ['category' => $category, 'subcategory' => $subcategory, 'q' => $search]) }}">Rechercher sans lieu</a>
                <a class="directory-button" href="{{ route('demand.create') }}">Publier mon besoin</a>
            </section>
        @endforelse
    </div>
    @if($professionals->hasPages())
        <nav class="directory-pagination" aria-label="Pagination des prestataires">
            @if($professionals->onFirstPage())
                <span aria-disabled="true">Précédent</span>
            @else
                <a class="directory-button" href="{{ $professionals->previousPageUrl() }}" rel="prev">Précédent</a>
            @endif
            <span>Page {{ $professionals->currentPage() }} sur {{ $professionals->lastPage() }}</span>
            @if($professionals->hasMorePages())
                <a class="directory-button" href="{{ $professionals->nextPageUrl() }}" rel="next">Suivant</a>
            @else
                <span aria-disabled="true">Suivant</span>
            @endif
        </nav>
    @endif
</div>
@endsection
