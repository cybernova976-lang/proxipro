<p class="text-muted small">Relevé à <span data-checked-at>{{ $now->copy()->timezone('Indian/Mayotte')->format('H:i:s') }}</span> · heure de Mayotte</p>
<div data-online-profiles>@include('admin.security.online-profiles')</div>
@if($guestSessions !== null)
    <p class="small text-muted mt-3 mb-0" data-guest-activity @if(!$guestSessions) hidden @endif>
        <b data-guest-count>{{ $guestSessions }}</b> <span data-guest-label>{{ $guestSessions > 1 ? 'sessions sans connexion' : 'session sans connexion' }}</span> dans les 5 dernières minutes.
    </p>
@endif
