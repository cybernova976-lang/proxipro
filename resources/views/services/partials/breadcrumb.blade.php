{{-- Fil d'Ariane des pages Services : une liste de couples [libellé, adresse]. --}}
{{-- Le dernier élément est la page courante : il n'a pas de lien. --}}
<nav class="pk-svc-breadcrumb" aria-label="Fil d’Ariane">
    @foreach($pkSvcTrail as $pkSvcStep)
        @if(! $loop->first)
            <i class="fas fa-chevron-right" aria-hidden="true"></i>
        @endif
        @if($loop->last)
            <span aria-current="page">{{ $pkSvcStep[0] }}</span>
        @else
            <a href="{{ $pkSvcStep[1] }}">{{ $pkSvcStep[0] }}</a>
        @endif
    @endforeach
</nav>
