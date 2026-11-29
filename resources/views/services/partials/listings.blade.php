{{-- Prestataires puis offres réellement présents. Une section vide n'est pas affichée. --}}
{{-- Une seule ligne occupe toute la largeur ; à partir de deux, elles se rangent sur deux colonnes. --}}
@if($providers->isNotEmpty())
    <section class="pk-svc-section" aria-labelledby="pkSvcProviders">
        <h2 id="pkSvcProviders" class="pk-svc-title">{{ $pkSvcProvidersTitle ?? 'Prestataires inscrits' }}</h2>
        <div class="pk-svc-rows {{ $providers->count() === 1 ? 'is-single' : '' }}">
            @foreach($providers as $provider)
                @include('services.partials.provider-card', ['provider' => $provider])
            @endforeach
        </div>
    </section>
@endif

@if($offers->isNotEmpty())
    <section class="pk-svc-section" aria-labelledby="pkSvcOffers">
        <h2 id="pkSvcOffers" class="pk-svc-title">{{ $pkSvcOffersTitle ?? 'Offres de service' }}</h2>
        <div class="pk-svc-rows {{ $offers->count() === 1 ? 'is-single' : '' }}">
            @foreach($offers as $offer)
                @include('services.partials.offer-card', ['offer' => $offer])
            @endforeach
        </div>
    </section>
@endif
