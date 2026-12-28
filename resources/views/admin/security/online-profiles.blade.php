@if($onlineProfiles->isNotEmpty())
    @php
        $sections = \App\Support\MemberPage::labels();
    @endphp
    <ul class="security-online-list" aria-label="Profils en ligne">
        @foreach($onlineProfiles as $profile)
            @php
                $since = $profile->online_since ? \Illuminate\Support\Carbon::parse($profile->online_since) : null;
                $minutes = $since ? max(0, (int) $since->diffInMinutes(now(), false)) : null;
            @endphp
            <li>
                @include('admin.security.profile', ['profile' => $profile])
                <div class="member-section">
                    <i class="fas {{ $profile->page_key ? 'fa-window-maximize' : 'fa-eye-slash' }}" aria-hidden="true"></i>
                    <span><span class="visually-hidden">Rubrique actuelle </span>{{ $sections[$profile->page_key] ?? \App\Support\MemberPage::STATES[$profile->page_state ?? ''] ?? 'En attente de la rubrique' }}</span>
                </div>
                @if(($profile->page_state ?? null) === 'shared')
                    <small class="d-block mt-1 text-muted">Partagée par le membre</small>
                @endif
                @if($since)
                    <div class="member-since">
                        <span>En ligne depuis</span>
                        <time datetime="{{ $since->toIso8601String() }}">
                            @if($minutes < 1) moins d’une minute
                            @elseif($minutes < 60) {{ $minutes }} min
                            @else {{ intdiv($minutes, 60) }} h {{ str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT) }}
                            @endif
                        </time>
                    </div>
                @endif
            </li>
        @endforeach
    </ul>
@elseif($onlineProfiles->total() === 0)
    <p class="security-empty">Aucun membre en ligne en ce moment.</p>
@else
    <a href="{{ request()->fullUrlWithoutQuery(['presence_page']) }}#presence-title">Revenir aux premiers profils en ligne</a>
@endif
@if($onlineProfiles->hasPages())
    {{ $onlineProfiles->links('pagination::simple-bootstrap-5') }}
@endif
