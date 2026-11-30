@php
    $homeCategoryNames = ['Bricolage & Travaux', 'Nettoyage & Entretien', 'Jardinage & Extérieur', 'Transport & Déménagement', 'Informatique & Tech', 'Aide à domicile', 'Cours & Formation', 'Beauté & Bien-être'];
@endphp
<section class="ph-block ph-block--alt home-categories" id="services" aria-labelledby="home-services-title">
    <div class="ph-wrap">
        <div class="ph-head">
            <div>
                <p class="ph-eyebrow">Services</p>
                <h2 class="ph-title" id="home-services-title">Explorez les services</h2>
                <p class="ph-intro">Une catégorie, puis les métiers qui vous correspondent.</p>
            </div>
            <a class="ph-more" href="{{ route('services.index') }}">Explorer tous les services <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
        </div>
        <div class="ph-cats">
            @foreach($homeCategoryNames as $catName)
                @if(isset($categoriesWithSubs[$catName]))
                <a href="{{ route('services.category', \App\Support\ServicePageCatalog::slug($catName)) }}" class="ph-cat">
                    <span class="ph-cat__ic"><i class="{{ $categoriesWithSubs[$catName]['icon'] }}" aria-hidden="true"></i></span>
                    <span>{{ $catName }}</span>
                    <i class="fas fa-chevron-right" aria-hidden="true"></i>
                </a>
                @endif
            @endforeach
        </div>
    </div>
</section>
