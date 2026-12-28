@php
    $levels = [1 => 'Information', 2 => 'Vigilance', 3 => 'Élevé', 4 => 'Critique'];
    $number = static fn ($value) => $report->coverage ? number_format((int) $value, 0, ',', ' ') : '—';
    $cfNumber = static fn ($value) => $edge->total || ($connected && $sync?->succeeded_at && !$delayed && !$sync->error)
        ? number_format((int) $value, 0, ',', ' ') : '—';
    $incidentParams = array_filter(['origine' => $origin, 'etat' => $filter]);
@endphp
<div class="incidents">
    @if(session('review_message'))
        <p role="status" class="alert alert-success">{{ session('review_message') }}</p>
    @endif
    <h2 id="inc-heading">Journal des incidents</h2>
    <div class="inc-filters">
        <nav class="inc-tabs" aria-label="Origine des incidents">
            @foreach(['' => 'Ensemble', 'prokejem' => 'Prokejem', 'cloudflare' => 'Cloudflare'] as $key => $label)
                <a href="{{ route('admin.security-activity', array_filter(['origine' => $key, 'etat' => $filter])) }}#sources"
                   @if(($origin ?? '') === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <nav class="inc-tabs inc-states" aria-label="État des incidents">
            @foreach(['' => 'Tous', 'ouverts' => 'À examiner', 'examines' => 'Examinés'] as $state => $label)
                <a href="{{ route('admin.security-activity', array_filter(['origine' => $origin, 'etat' => $state])) }}#sources"
                   @if(($filter ?? '') === $state) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </div>
    <p class="inc-time">Du plus récent au plus ancien. Ouvrez un groupe pour voir le détail et les mesures prises.</p>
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
