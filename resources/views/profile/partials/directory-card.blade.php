@php
    $trade = $pro->profession ?: ($pro->services->first()?->subcategory ?: $pro->service_category);
    $skills = $pro->services->pluck('subcategory')->filter()->unique()->reject(fn ($skill) => $skill === $trade)->take(2);
    $place = collect([$pro->city, $pro->country])->filter()->implode(', ');
    $displayName = $pro->company_name ?: $pro->name;
@endphp
<article class="directory-card">
    <div class="directory-card-body">
        <a class="directory-portrait" href="{{ route('profile.public', $pro) }}" aria-label="Voir le profil de {{ $displayName }}">
            @if($pro->avatar)
                <img src="{{ storage_url($pro->avatar) }}" alt="" loading="lazy" width="84" height="84">
            @else
                <span aria-hidden="true">{{ mb_strtoupper(mb_substr($displayName, 0, 1)) }}</span>
            @endif
        </a>
        <div class="directory-identity">
            <h3><a href="{{ route('profile.public', $pro) }}">{{ $displayName }}</a></h3>
            @if($pro->hasVerifiedProfileBadge())
                <span class="directory-verified" role="img" aria-label="Profil vérifié" title="Profil vérifié : ce badge ne certifie pas les qualifications professionnelles.">✓</span>
            @endif
            @if($trade)<p class="directory-trade">{{ $trade }}</p>@endif
            @if($place)<p class="directory-place">{{ $place }}</p>@endif
            @if($hourlyRate = $pro->publicHourlyRate())
                <p class="directory-rate">{{ $hourlyRate }} <span>€/h · tarif déclaré</span></p>
            @endif
            @if($pro->reviews_count > 0)
                <p class="directory-rating">
                    <span aria-hidden="true">★</span> {{ number_format($pro->reviews_avg_rating, 1, ',', ' ') }}/5 · {{ $pro->reviews_count }} avis vérifié{{ $pro->reviews_count > 1 ? 's' : '' }}
                </p>
            @elseif(auth()->check())
                <p class="directory-rating">Pas encore d’avis vérifié</p>
            @endif
            @if($skills->isNotEmpty())<ul class="directory-skills">@foreach($skills as $skill)<li>{{ $skill }}</li>@endforeach</ul>@endif
        </div>
        @if(filled($pro->bio))
            <p class="directory-bio">{{ Str::limit(Str::squish(strip_tags($pro->bio)), 160) }}</p>
        @endif
    </div>
    <footer class="directory-card-actions">
        <a class="directory-button" href="{{ route('profile.public', $pro) }}">Voir le profil</a>
        @if(auth()->guest())
            <a class="directory-button directory-button-primary" href="{{ route('login', ['continue' => 'profile', 'profile' => $pro->id]) }}">Contacter</a>
        @elseif(auth()->id() !== $pro->id)
            <a class="directory-button directory-button-primary" href="{{ route('profile.public', ['id' => $pro->id, 'contact' => 1]) }}#profile-contact">Décrire mon besoin</a>
        @else
            <a class="directory-button directory-button-primary" href="{{ route('profile.edit') }}">Modifier mon profil</a>
        @endif
    </footer>
</article>
