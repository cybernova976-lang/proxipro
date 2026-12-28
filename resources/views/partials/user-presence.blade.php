@auth
@unless($presenceOnly ?? false)
    @include('partials.session-inactivity')
@endunless
@php
    $liveShare = \App\Support\MemberPageShare::current(request());
@endphp
@if($liveShare)
    <div data-assist-bar hidden style="position:fixed;inset:auto 0 calc(82px + env(safe-area-inset-bottom)) 0;margin:auto;max-width:calc(100% - 24px);width:max-content;z-index:1060;border-radius:14px;padding:5px 6px 5px 14px;background:#132f52;color:white;box-shadow:0 4px 20px #14284638;font:600 14px/1.4 system-ui">
        <span data-assist-text>Partage de rubrique</span>
        <button type="button" data-assist-stop style="min-height:44px;background:white;color:#193e79;border:0;border-radius:10px;font:inherit;cursor:pointer;margin-left:6px;padding:8px 12px">Arrêter</button>
    </div>
@endif
<script src="{{ asset('js/user-presence.js') }}?v={{ substr(hash_file('sha256', public_path('js/user-presence.js')), 0, 12) }}"
        data-user-presence data-heartbeat-url="{{ route('presence.heartbeat') }}"
        data-assist-url="{{ route('presence.assistance') }}"
        @if($liveShare)
            data-assist-id="{{ $liveShare['id'] }}" data-assist-seconds="{{ max(0, $liveShare['until'] - now()->timestamp) }}"
            data-assist-section="{{ \App\Support\MemberPage::section(request(), (bool) ($privateDocument ?? false)) }}"
        @endif
        data-interval="{{ \App\Services\UserPresence::HEARTBEAT_SECONDS }}" data-csrf="{{ csrf_token() }}"
        data-member-page="{{ \App\Support\MemberPage::forPage(request(), (bool) ($privateDocument ?? false)) }}"
        data-member-exclusion="{{ \App\Support\MemberPage::exclusion(request()) }}" defer></script>
@endauth
