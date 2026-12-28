@auth
@unless($presenceOnly ?? false)
    @include('partials.session-inactivity')
@endunless
<script src="{{ asset('js/user-presence.js') }}?v={{ substr(hash_file('sha256', public_path('js/user-presence.js')), 0, 12) }}"
        data-user-presence data-heartbeat-url="{{ route('presence.heartbeat') }}"
        data-interval="{{ \App\Services\UserPresence::HEARTBEAT_SECONDS }}" data-csrf="{{ csrf_token() }}"
        data-member-page="{{ \App\Support\MemberPage::forPage(request(), (bool) ($privateDocument ?? false)) }}"
        data-member-exclusion="{{ \App\Support\MemberPage::exclusion(request()) }}" defer></script>
@endauth
