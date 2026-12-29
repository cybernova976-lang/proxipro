<footer class="inc-top">
    @if($item->pending)
        <strong>{{ $item->pending == $item->windows ? 'À examiner' : 'Nouvelle activité à examiner' }}</strong>
        @if(auth()->user()->isPrincipalAdmin())
            @php
                $target = $item->origin === 'cloudflare' ? 'admin.security-activity.cloudflare.review' : 'admin.security-activity.review';
            @endphp
            <form method="post" action="{{ route($target, [$item->ticket] + $incidentParams) }}">
                @csrf
                @if($item->origin === 'cloudflare')
                    <button class="btn btn-primary" type="submit" name="portee" value="groupe">{{ $slice ? 'Valider ce groupe pour ce créneau' : 'Marquer tout le groupe comme examiné' }}</button>
                @else
                    <button class="btn btn-primary" type="submit">Marquer comme examiné{{ $slice ? ' pour ce créneau' : '' }}</button>
                @endif
            </form>
        @endif
    @else
        <strong>Examiné le {{ $format($item->reviewed_at) }}</strong>
    @endif
</footer>
