{{-- Ligne d'un prestataire : uniquement ce que son profil public affiche déjà. Aucune note, aucun compteur. --}}
@php
    $pkSvcJob = $provider->profession ?: $provider->services->first()?->subcategory;
    $pkSvcCity = \Illuminate\Support\Str::limit(trim((string) $provider->city), 42);
    $pkSvcMeta = array_filter([$pkSvcJob, $pkSvcCity], fn ($value) => filled($value));
    $pkSvcBio = \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish(strip_tags((string) $provider->bio)), 150);
@endphp
<a class="pk-svc-row" href="{{ route('profile.public', $provider->id) }}">
    <span class="pk-svc-avatar">
        @if($provider->avatar)
            <img src="{{ storage_url($provider->avatar) }}" alt="" loading="lazy" width="56" height="56">
        @else
            <span aria-hidden="true">{{ mb_strtoupper(mb_substr((string) $provider->name, 0, 1)) }}</span>
        @endif
    </span>
    <span class="pk-svc-row__body">
        <strong>{{ $provider->name }}</strong>
        @if($pkSvcMeta !== [])
            <span class="pk-svc-row__meta">{{ implode(' · ', $pkSvcMeta) }}</span>
        @endif
        @if($pkSvcBio !== '')
            <span class="pk-svc-row__text">{{ $pkSvcBio }}</span>
        @endif
        @if($provider->hasVerifiedProfileBadge())
            <span class="pk-svc-badge"><i class="fas fa-circle-check" aria-hidden="true"></i> Profil vérifié</span>
        @endif
    </span>
    <span class="pk-svc-row__go" aria-hidden="true">Voir le profil <i class="fas fa-arrow-right"></i></span>
</a>
