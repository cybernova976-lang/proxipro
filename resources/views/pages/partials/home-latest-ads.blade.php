@if($latestAds->isNotEmpty())
<section class="ph-block home-latest-ads" id="publications" aria-labelledby="home-publications-title">
    <div class="ph-wrap">
        <div class="ph-head">
            <div>
                <p class="ph-eyebrow">La communauté</p>
                <h2 class="ph-title" id="home-publications-title">Découvrez les annonces des membres</h2>
                <p class="ph-intro">Des services proposés et des besoins à concrétiser. Échangez directement avec leur auteur.</p>
            </div>
            <a class="ph-more" href="{{ url('/ads') }}">Voir toutes les annonces <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
        </div>
        <div class="home-recent-grid">
            @foreach($latestAds as $ad)
            @php
                $publicationPhotos = $ad->photos ?? [];
                if (is_string($publicationPhotos)) {
                    $publicationPhotos = json_decode($publicationPhotos, true);
                }
                $publicationPhotos = array_values(array_filter(is_array($publicationPhotos) ? $publicationPhotos : [], fn ($photo) => is_string($photo) && trim($photo) !== ''));
            @endphp
            <article class="home-recent-card home-publication-{{ $ad->service_type }}" data-publication-id="{{ $ad->id }}" data-publication-type="{{ $ad->service_type }}">
                <span class="home-publication-type"><i class="fas {{ $ad->service_type === 'demande' ? 'fa-clipboard-list' : 'fa-toolbox' }}" aria-hidden="true"></i> {{ $ad->service_type === 'demande' ? 'Demande de service' : 'Service proposé' }}</span>
                <a href="{{ route('ads.show', $ad) }}" class="home-publication-media" aria-label="Consulter l’annonce : {{ $ad->title }}">
                    @if($publicationPhotos !== [])
                        <img src="{{ storage_url(trim($publicationPhotos[0])) }}" alt="Photo publiée pour : {{ $ad->title }}" width="640" height="360" loading="lazy" decoding="async" data-publication-image>
                        <span class="home-publication-photo-placeholder" data-publication-image-fallback hidden><i class="far fa-image" aria-hidden="true"></i><span>Photo indisponible</span></span>
                        @if(count($publicationPhotos) > 1)
                            <span class="home-publication-photo-count"><i class="far fa-images" aria-hidden="true"></i> {{ count($publicationPhotos) }} photos</span>
                        @endif
                    @else
                        <span class="home-publication-photo-placeholder"><i class="far fa-image" aria-hidden="true"></i><span>Photo non fournie</span></span>
                    @endif
                </a>
                <div class="home-publication-body">
                    <div class="home-recent-meta"><span class="home-publication-category">{{ $ad->category }}</span><time datetime="{{ $ad->created_at->toDateString() }}">{{ $ad->created_at->diffForHumans() }}</time></div>
                    <h3><a href="{{ route('ads.show', $ad) }}">{{ Str::limit($ad->title, 100) }}</a></h3>
                    <p class="home-publication-excerpt">{{ Str::limit(trim(strip_tags($ad->description)), 180) }}</p>
                    <div class="home-publication-details"><span title="{{ $ad->city ?: $ad->location }}"><i class="fas fa-map-marker-alt" aria-hidden="true"></i> {{ $ad->city ?: $ad->location }}</span><strong>{{ $ad->formatted_price }}</strong></div>
                    <div class="home-publication-footer"><span class="home-publication-author" title="{{ $ad->user->name }}">{{ $ad->user->name }}</span><a href="{{ route('login', ['continue' => 'ad', 'ad' => $ad->id]) }}" class="home-publication-contact" aria-label="Se connecter pour contacter l’auteur de : {{ $ad->title }}"><i class="far fa-comment-dots" aria-hidden="true"></i> {{ $ad->service_type === 'demande' ? 'Proposer mon aide' : 'Contacter' }}</a></div>
                </div>
            </article>
            @endforeach
        </div>
        <p class="ph-note"><i class="fas fa-comments" aria-hidden="true"></i>Connectez-vous ou créez un compte gratuitement pour contacter les auteurs dans la messagerie.</p>
    </div>
</section>
@endif
