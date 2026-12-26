@php($compact = ($earlier ?? false) && ! $event->attempted_email)
<div @class(['security-event-row', 'security-event-compact' => $compact])>
    <div class="security-event-time">
        <time datetime="{{ \Carbon\Carbon::parse($event->occurred_at, 'UTC')->toIso8601String() }}">{{ \Carbon\Carbon::parse($event->occurred_at, 'UTC')->timezone('Indian/Mayotte')->format('d/m/Y · H:i:s') }}</time>
    </div>
    @unless($compact)
    <div class="security-event-user">
        @if(!($earlier ?? false) && $event->user_id && $event->name)
            @if(!$account)
                <a href="{{ route('admin.security-activity', ['account' => $event->user_id]) }}#journal-title" title="Consulter le journal de ce compte">{{ $event->name }}</a>
            @else
                <strong>{{ $event->name }}</strong>
            @endif
            @if(!$event->attempted_email)<small>{{ $event->email }}</small>@endif
        @elseif(!$event->attempted_email && $event->method === 'google' && $event->outcome !== 'success')
            <span>Connexion Google interrompue</span>
        @elseif(!$event->attempted_email)
            <span>Compte non identifié</span>
        @endif
        @if($event->attempted_email)
            <button type="submit" form="security-quick-lookup" class="security-lookup-address"
                    name="lookup_email" value="{{ $event->attempted_email }}"
                    aria-label="Rechercher le compte associé à {{ $event->attempted_email }}"
                    title="Rechercher le compte associé à cette adresse">
                <bdi>{{ $event->attempted_email }}</bdi>
                <i class="fas fa-search" aria-hidden="true"></i>
            </button>
            <small>{{ $event->user_id ? 'E-mail utilisé' : 'Compte non identifié lors de la tentative' }}</small>
        @elseif(!$event->user_id && $event->action === 'login' && in_array($event->outcome, ['invalid', 'limited'], true))
            <small>E-mail indisponible</small>
        @endif
        @if($event->deleted_at)<small>Compte supprimé</small>@endif
    </div>
    @endunless
    <div>
        <b>{{ \App\Support\AccountSecurityActivity::ACTIONS[$event->action] }}</b>
        <small>{{ \App\Support\AccountSecurityActivity::METHODS[$event->method] ?? 'Autre' }}</small>
        @if($event->method === 'google' && isset(\App\Support\AccountSecurityActivity::GOOGLE_REASONS[$event->outcome]))
            <small class="security-reason">{{ \App\Support\AccountSecurityActivity::GOOGLE_REASONS[$event->outcome] }}</small>
        @endif
    </div>
    <span @class(['security-outcome', 'is-ok' => in_array($event->outcome, ['sent', 'success'], true)])>{{ \App\Support\AccountSecurityActivity::OUTCOMES[$event->outcome] ?? $event->outcome }}</span>
</div>
