@if(request()->isMethod('GET') && !($privateDocument ?? false)
    && isset(\App\Services\GuestPresence::pages()[request()->route()?->getName()])
    && \App\Services\GuestPresence::allowed(request()))
    <script defer src="{{ asset('js/guest-presence.js') }}?v={{ filemtime(public_path('js/guest-presence.js')) }}"
            data-guest-presence="{{ request()->route()->getName() }}" data-url="{{ route('guest-presence.store') }}"
            data-csrf="{{ csrf_token() }}" data-interval="{{ \App\Services\GuestPresence::INTERVAL }}"></script>
@endif
