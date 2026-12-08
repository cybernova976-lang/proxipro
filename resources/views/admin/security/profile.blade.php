<div class="security-profile">
    <span class="security-avatar" aria-hidden="true">
        {{ mb_strtoupper(mb_substr($profile->name, 0, 1)) }}
        @if($profile->avatar)
            <img src="{{ storage_url($profile->avatar) }}" alt="" width="44" height="44" loading="lazy" decoding="async">
        @endif
    </span>
    <div>
        @if(!$profile->deleted_at && \App\Support\AdminAccess::allows(auth()->user(), 'admin.users.show'))
            <a href="{{ route('admin.users.show', $profile->id) }}" title="Ouvrir la fiche de {{ $profile->name }}">{{ $profile->name }}</a>
        @else
            <a href="{{ route('admin.security-activity', ['account' => $profile->id]) }}#journal-title">{{ $profile->name }}</a>
        @endif
        <small>{{ $profile->email }}</small>
        @if($profile->deleted_at)<small>Compte supprimé</small>@endif
    </div>
</div>
