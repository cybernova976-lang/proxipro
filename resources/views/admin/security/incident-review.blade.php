<footer class="inc-top">
    @if($item->pending)
        <strong>{{ $item->pending == $item->windows ? 'À examiner' : 'Nouvelle activité à examiner' }}</strong>
        @if(auth()->user()->isPrincipalAdmin())
            @php
                $target = $item->origin === 'cloudflare' ? 'admin.security-activity.cloudflare.review' : 'admin.security-activity.review';
            @endphp
            <form method="post" action="{{ route($target, [$item->ticket] + $incidentParams) }}">
                @csrf
                <button class="btn btn-primary" type="submit">Marquer comme examiné</button>
            </form>
        @endif
    @else
        <strong>Examiné le {{ $format($item->reviewed_at) }}</strong>
    @endif
</footer>
