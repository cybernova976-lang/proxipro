<aside class="pk-rail" aria-label="Votre espace et vos repères">
    @if($pkRole === 'client')
        @include('feed.partials.employment-card')
        @include('feed.partials.landmarks')
    @else
        @include('feed.partials.profile-progress')
        <details class="pk-help">
            <summary><i class="far fa-question-circle" aria-hidden="true"></i> Conseils et fonctionnement <i class="fas fa-chevron-down" aria-hidden="true"></i></summary>
            <div class="pk-help__content">
                @include('feed.partials.guides')
                @include('feed.partials.trust')
            </div>
        </details>
    @endif
</aside>
