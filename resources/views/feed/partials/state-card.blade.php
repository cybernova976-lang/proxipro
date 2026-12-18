<section class="pk-discover" aria-labelledby="pkMatchingTitle">
    <div class="pk-discover__heading">
        <h2 id="pkMatchingTitle">
            @if($pkMatchingCount)
                {{ $pkMatchingCount }} demande{{ $pkMatchingCount > 1 ? 's' : '' }} compatible{{ $pkMatchingCount > 1 ? 's' : '' }}
            @else
                Rechercher une demande
            @endif
        </h2>
        @if($geoCity || $geoCountry)
            <p><i class="fas fa-location-dot" aria-hidden="true"></i> {{ implode(' · ', array_filter([$geoCity, $geoCountry])) }}</p>
        @else
            <p>Explorez les demandes selon vos métiers.</p>
        @endif
    </div>
    @include('feed.partials.intent-bar')
</section>
