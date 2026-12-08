@if($onlineProfiles->isNotEmpty())
    <ul class="security-online-list" aria-label="Profils en ligne">
        @foreach($onlineProfiles as $profile)
            <li>@include('admin.security.profile', ['profile' => $profile])</li>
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
