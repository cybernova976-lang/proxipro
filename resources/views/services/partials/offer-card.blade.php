{{-- Ligne d'une offre de service : titre, lieu et prix tels qu'ils figurent sur l'annonce. --}}
@php
    $pkSvcPhoto = collect($offer->photos ?? [])->first(fn ($path) => is_string($path) && $path !== '');
    $pkSvcPlace = \Illuminate\Support\Str::limit(trim((string) ($offer->city ?: $offer->location)), 42);
    $pkSvcText = \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish(strip_tags(html_entity_decode((string) $offer->description, ENT_QUOTES | ENT_HTML5, 'UTF-8'))), 130);
@endphp
<a class="pk-svc-row" href="{{ route('ads.show', $offer) }}">
    <span class="pk-svc-thumb">
        @if($pkSvcPhoto)
            <img src="{{ storage_url($pkSvcPhoto) }}" alt="" loading="lazy">
        @else
            <i class="fas fa-image" aria-hidden="true"></i>
        @endif
    </span>
    <span class="pk-svc-row__body">
        <strong>{{ $offer->title }}</strong>
        @if($pkSvcPlace !== '')
            <span class="pk-svc-row__meta">{{ $pkSvcPlace }}</span>
        @endif
        @if($pkSvcText !== '')
            <span class="pk-svc-row__text">{{ $pkSvcText }}</span>
        @endif
    </span>
    <span class="pk-svc-row__price">{{ $offer->formatted_price }}</span>
</a>
