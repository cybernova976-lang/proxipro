@if($latestAds->isNotEmpty())
<section class="ph-block home-latest-ads" id="publications" aria-labelledby="home-publications-title">
    <div class="ph-wrap">
        <div class="ph-head">
            <div>
                <p class="ph-eyebrow">La communauté</p>
                <h2 class="ph-title" id="home-publications-title">Découvrez les annonces des membres</h2>
                <p class="ph-intro">Trouvez un service ou proposez votre aide.</p>
            </div>
            <a class="ph-more" href="{{ url('/ads') }}">Voir toutes les annonces <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
        </div>
        <div class="home-recent-grid home-recent-grid--{{ $latestAds->count() }}">
            @foreach($latestAds as $ad)
            @php
                $publicationPhotos = \App\Support\AdPhotoPreview::photos($ad);
                $family = \App\Support\MarketplaceCategoryRegistry::resolveMainCategory($ad->main_category, $ad->category);
                $serviceIcon = $categoriesWithSubs[$family]['icon'] ?? 'fas fa-toolbox';
            @endphp
            <article class="home-recent-card home-publication-{{ $ad->service_type }}" data-publication-id="{{ $ad->id }}" data-publication-type="{{ $ad->service_type }}">
                <button type="button" class="home-publication-share" data-site-share-trigger data-ad-url="{{ route('ads.show', $ad) }}" data-ad-title="{{ $ad->title }}" aria-label="Partager l’annonce {{ $ad->title }}" aria-haspopup="dialog"><i class="fas fa-share-nodes" aria-hidden="true"></i></button>
                <span class="home-publication-type"><i class="fas {{ $ad->service_type === 'demande' ? 'fa-clipboard-list' : 'fa-toolbox' }}" aria-hidden="true"></i> {{ $ad->service_type === 'demande' ? 'Demande de service' : 'Service proposé' }}</span>
                <a href="{{ route('ads.show', $ad) }}" class="home-publication-media" aria-label="Consulter l’annonce : {{ $ad->title }}">
                    @if($publicationPhotos !== [])
                        <img src="{{ storage_url($publicationPhotos[0]) }}" @if($preview = \App\Support\AdPhotoPreview::url($ad)) srcset="{{ $preview }} 1x" @endif alt="Photo publiée pour : {{ $ad->title }}" width="640" height="360" loading="lazy" decoding="async" data-publication-image>
                        @if(count($publicationPhotos) > 1)
                            <span class="home-publication-photo-count"><i class="far fa-images" aria-hidden="true"></i> {{ count($publicationPhotos) }} photos</span>
                        @endif
                    @endif
                    <span class="home-publication-photo-placeholder" @if($publicationPhotos !== []) data-publication-image-fallback hidden @endif>
                        <i class="{{ $serviceIcon }}" aria-hidden="true"></i>
                        <span>{{ $family ?: $ad->category }}</span>
                        <small>{{ $publicationPhotos !== [] ? 'Photo indisponible' : 'Photo non fournie' }}</small>
                    </span>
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
