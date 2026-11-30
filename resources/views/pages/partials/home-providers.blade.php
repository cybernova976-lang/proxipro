@if($featuredPros->isNotEmpty())
<section class="ph-block home-providers" id="prestataires" aria-labelledby="home-providers-title">
    <div class="ph-wrap">
        <div class="ph-head">
            <div>
                <p class="ph-eyebrow">Des personnes, des savoir-faire</p>
                <h2 class="ph-title" id="home-providers-title">Des prestataires à découvrir</h2>
                <p class="ph-intro">Un visage, un métier et une ville. Vous savez à qui vous parlez avant d’écrire.</p>
            </div>
            <a class="ph-more" href="{{ route('feed.professionals') }}">Consulter l’annuaire <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
        </div>
        <div class="ph-pros">
            @foreach($featuredPros as $pro)
            @php $proName = $pro->company_name ?: $pro->name; @endphp
            <a href="{{ route('profile.public', $pro->id) }}" class="ph-pro">
                <div class="ph-pro__ph">
                    <span class="ph-pro__avatar">
                        <img src="{{ storage_url($pro->avatar) }}" alt="" width="148" height="148" loading="lazy" decoding="async" data-provider-photo>
                        <span class="ph-pro__initial" data-provider-photo-fallback aria-hidden="true" hidden>{{ Str::upper(Str::substr($proName, 0, 1)) }}</span>
                    </span>
                </div>
                <div class="ph-pro__bd">
                    @if($pro->identity_verified)
                        <span class="ph-badge"><i class="fas fa-shield-halved" aria-hidden="true"></i>Profil vérifié</span>
                    @endif
                    <h3 class="ph-pro__name">{{ $proName }}</h3>
                    <p class="ph-pro__job">{{ $pro->profession }}</p>
                    <p class="ph-pro__city"><i class="fas fa-location-dot" aria-hidden="true"></i>{{ $pro->city }}{{ $pro->country ? ' · '.$pro->country : '' }}</p>
                    @if($pro->verified_reviews_count > 0)
                        <p class="ph-pro__rating"><i class="fas fa-star" aria-hidden="true"></i> {{ number_format((float) $pro->verified_reviews_avg, 1, ',', ' ') }} · {{ $pro->verified_reviews_count }} avis de mission</p>
                    @endif
                    <p class="ph-pro__bio">{{ Str::limit(strip_tags($pro->bio), 110) }}</p>
                    <span class="ph-pro__see">Voir le profil</span>
                </div>
            </a>
            @endforeach
        </div>
    </div>
</section>
@endif
