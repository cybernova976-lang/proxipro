@php
    $levels = [1 => 'Information', 2 => 'Vigilance', 3 => 'Élevé', 4 => 'Critique'];
    $number = static fn ($value) => $report->coverage ? number_format((int) $value, 0, ',', ' ') : '—';
    $cfNumber = static fn ($value) => $edge->total || ($connected && $sync?->succeeded_at && !$delayed && !$sync->error)
        ? number_format((int) $value, 0, ',', ' ') : '—';
    $incidentParams = array_filter(['origine' => $origin, 'etat' => $filter]) + $period;
    $duration = $slice ? 'sur ce créneau' : 'sur 7 jours';
    $quantity = static fn ($value) => $value === null ? '—' : number_format((int) $value, 0, ',', ' ');
@endphp
<div class="incidents">
    @if(session('review_message'))
        <p role="status" class="alert alert-success">{{ session('review_message') }}</p>
    @endif
    <h2 id="inc-heading">Journal des incidents <span class="inc-scope">{{ $slice ? 'Blocages par heure' : '7 derniers jours' }}</span></h2>
    @if($slice)
        @php($point = $slice['points'][0])
        <section class="inc-slice" aria-label="Blocages du créneau sélectionné">
            <div class="inc-top">
                <strong>{{ $point['date'] }} · {{ $point['range'] }} · Heure de Mayotte</strong>
                <a href="{{ route('admin.security-activity') }}#sources">Revoir les 7 jours</a>
            </div>
            <dl class="inc-metrics">
                <div><dt>Total des blocages</dt><dd>{{ $point['cloudflare'] === null && $point['prokejem'] === null ? '—' : $quantity($point['count']) }}</dd></div>
                <div class="inc-edge"><dt>Cloudflare</dt><dd>{{ $quantity($point['cloudflare']) }}</dd></div>
                <div class="inc-local"><dt>Prokejem</dt><dd>{{ $quantity($point['prokejem']) }}</dd></div>
            </dl>
            @if($point['partial'])
                <p class="inc-warning">Relevé partiel. Un tiret indique une donnée indisponible.</p>
            @endif
            <p class="inc-time">Totaux avant filtres. Seuls les blocages sont inclus. Cloudflare peut fournir un échantillon.</p>
            @if($slice['cloudState'])<p class="inc-time">Cloudflare · {{ $slice['cloudState'] }}.</p>@endif
            @if(!$filter && $origin !== 'cloudflare' && $point['prokejem'] > $listedBlocks)
                <p class="inc-time">Certaines requêtes comptées par Prokejem n’ont pas de fiche détaillée.</p>
            @endif
        </section>
    @else
        <p class="inc-time">Du {{ $format($now - 10080) }} au {{ $format($now) }} · Heure de Mayotte. Chaque groupe cumule les événements de la période.</p>
        @if($edge->total && $origin !== 'prokejem')
            <p class="inc-time">Cloudflare peut fournir un échantillon.@if($sync?->through) Données disponibles jusqu’au {{ $format($sync->through) }}.@endif</p>
        @endif
    @endif
    <div class="inc-filters">
        <nav class="inc-tabs" aria-label="Origine des incidents">
            @foreach(['' => 'Ensemble', 'prokejem' => 'Prokejem', 'cloudflare' => 'Cloudflare'] as $key => $label)
                <a href="{{ route('admin.security-activity', array_filter(['origine' => $key, 'etat' => $filter]) + $period) }}#sources"
                   @if(($origin ?? '') === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <nav class="inc-tabs inc-states" aria-label="État des incidents">
            @foreach(['' => 'Tous', 'ouverts' => 'À examiner', 'examines' => 'Examinés'] as $state => $label)
                <a href="{{ route('admin.security-activity', array_filter(['origine' => $origin, 'etat' => $state]) + $period) }}#sources"
                   @if(($filter ?? '') === $state) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </div>
    <p class="inc-time">Ouvrez un groupe puis une ligne pour voir le détail. La consultation ne change pas le statut.</p>
    @forelse($incidents as $group)
        @if($group->origin === 'history')
            @include('admin.security.incident-archive')
        @elseif($group->origin === 'cloudflare')
            @include('admin.security.cloudflare-event', ['item' => $group])
        @else
            @include('admin.security.local-event')
        @endif
    @empty
        <p class="inc-card">
            @if($origin === 'cloudflare' && !$sync?->succeeded_at && !$edge->total)
                Aucun relevé Cloudflare disponible. <a href="#inc-edge-title">Vérifier la collecte dans le bilan</a>
            @else
                Aucun incident pour cette sélection dans les relevés disponibles.
            @endif
        </p>
    @endforelse
    {{ $incidents->onEachSide(1)->links('pagination::simple-bootstrap-5') }}
</div>
