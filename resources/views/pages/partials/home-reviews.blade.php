@if($verifiedReviews->isNotEmpty())
<section class="ph-block" aria-labelledby="home-reviews-title">
    <div class="ph-wrap">
        <div class="ph-head">
            <div>
                <p class="ph-eyebrow">Avis de mission</p>
                <h2 class="ph-title" id="home-reviews-title">Des retours issus de vraies commandes</h2>
                <p class="ph-intro">Ces avis ne sont affichés qu’après une mission terminée et un paiement libéré.</p>
            </div>
        </div>
        <div class="ph-reviews">
            @foreach($verifiedReviews as $review)
            <article class="ph-review">
                <div class="ph-review__stars" aria-label="Note : {{ (int) $review->rating }} sur 5">
                    @for($star = 1; $star <= 5; $star++)
                        <i class="{{ $star <= $review->rating ? 'fas' : 'far' }} fa-star" aria-hidden="true"></i>
                    @endfor
                </div>
                <p class="ph-review__text">“{{ Str::limit($review->comment, 220) }}”</p>
                <div class="ph-review__author">
                    <span class="ph-review__avatar" aria-hidden="true">{{ Str::upper(Str::substr($review->reviewer?->name ?? 'M', 0, 1)) }}</span>
                    <div>
                        <b>{{ Str::before($review->reviewer?->name ?? 'Membre', ' ') }}</b>
                        <span>Mission pour {{ $review->reviewedUser?->profession ?: $review->reviewedUser?->name }}</span>
                    </div>
                </div>
            </article>
            @endforeach
        </div>
    </div>
</section>
@endif
