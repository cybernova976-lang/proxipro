@if($visitors['count'])
    <ul class="guest-pages" aria-label="Visiteurs par page">
        @foreach($visitors['pages'] as $page)
            <li>
                <span>{{ $page['label'] }}</span>
                <strong>{{ $page['count'] }} <span class="visually-hidden">{{ $page['count'] > 1 ? 'visiteurs' : 'visiteur' }}</span></strong>
                <progress aria-label="Part des visites sur {{ $page['label'] }}" value="{{ $page['count'] }}" max="{{ $visitors['count'] }}"></progress>
            </li>
        @endforeach
    </ul>
@else
    <p class="security-empty">Aucun visiteur sans connexion en ce moment.</p>
@endif
