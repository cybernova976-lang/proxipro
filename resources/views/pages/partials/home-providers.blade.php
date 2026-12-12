@if($featuredPros->isNotEmpty())
<section class="ph-block home-providers" id="prestataires" aria-labelledby="home-providers-title">
    <div class="ph-wrap">
        <div class="ph-head">
            <div>
                <p class="ph-eyebrow">Des personnes, des savoir-faire</p>
                <h2 class="ph-title" id="home-providers-title">Des prestataires à découvrir</h2>
                <p class="ph-intro">Consultez les profils sans compte et découvrez leurs services et leurs réalisations.</p>
            </div>
            <a class="ph-more" href="{{ route('providers.index') }}">Consulter l’annuaire <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
        </div>
        <div class="ph-pros ph-pros--{{ $featuredPros->count() }}">
            @foreach($featuredPros as $pro)
            @php
                $proName = $pro->company_name ?: $pro->name;
                $work = $pro->professionalRealizations->first();
            @endphp
            <a href="{{ route('profile.public', $pro->id) }}" class="ph-pro">
                <div class="ph-pro__ph">
                    @if($work)
                        <img class="ph-pro__work" src="{{ storage_url($work->photo_path) }}" alt="{{ $work->caption ?: 'Réalisation de '.$proName }}" loading="lazy" decoding="async">
                    @endif
                    <span class="ph-pro__avatar">
                        <img src="{{ storage_url($pro->avatar) }}" alt="" width="148" height="148" loading="lazy" decoding="async" data-provider-photo>
                        <span class="ph-pro__initial" data-provider-photo-fallback aria-hidden="true" hidden>{{ Str::upper(Str::substr($proName, 0, 1)) }}</span>
                    </span>
                </div>
                <div class="ph-pro__bd">
                    @if($pro->hasVerifiedProfileBadge())
                        <span class="ph-badge"><i class="fas fa-shield-halved" aria-hidden="true"></i>Profil vérifié</span>
                    @endif
                    <h3 class="ph-pro__name">{{ $proName }}</h3>
                    <p class="ph-pro__job">{{ $pro->profession }}</p>
                    <p class="ph-pro__city"><i class="fas fa-location-dot" aria-hidden="true"></i>{{ $pro->city }}{{ $pro->country ? ' · '.$pro->country : '' }}</p>
                    <div class="ph-pro__facts">
                        @if($hourlyRate = $pro->publicHourlyRate())
                            <strong>{{ $hourlyRate }} €/h</strong>
                        @endif
                        @if($pro->work_count)
                            <span>{{ $pro->work_count }} réalisation{{ $pro->work_count > 1 ? 's' : '' }}</span>
                        @elseif($pro->active_ads_count)
                            <span>{{ $pro->active_ads_count }} service{{ $pro->active_ads_count > 1 ? 's' : '' }}</span>
                        @endif
                    </div>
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
