@php
    $blocked = $item->action === 'block';
    $area = \App\Services\CloudflareIncidentJournal::AREAS[$item->area];
    $service = \App\Services\CloudflareIncidentJournal::SERVICES[$item->service];
@endphp
<article class="inc-card inc-edge">
    <header class="inc-top">
        <span class="inc-tag"><i class="fas fa-cloud" aria-hidden="true"></i> Cloudflare</span>
        <span class="inc-level inc-level-{{ $blocked ? 2 : 1 }}">{{ $blocked ? 'Trafic bloqué' : 'Contrôle du navigateur' }}</span>
    </header>
    <h3>{{ $area }} · {{ $service }}</h3>
    <p><strong>{{ $cfNumber($item->windows) }} {{ $blocked ? 'blocage' : 'vérification' }}{{ $item->windows > 1 ? 's' : '' }}</strong>
        @if($item->windows > 1)
            · Du {{ $format($item->first_seen) }} au {{ $format($item->last_seen) }}
        @else
            · Le {{ $format($item->last_seen) }}
        @endif
    </p>
    <p class="inc-action">
        @if(!$blocked)
            Cloudflare a demandé une vérification. Cela peut être une visite normale, notamment lors de l’ouverture de l’administration.
        @elseif($item->service === 'rate')
            Cloudflare a limité le trafic. Vérifiez si des utilisateurs légitimes ont rencontré des difficultés.
        @else
            Cloudflare a arrêté ces requêtes avant l’application. Surveillez leur répétition.
        @endif
    </p>
    <p class="inc-time">Regroupement par protection et zone du site. Plusieurs visiteurs peuvent être concernés.</p>
    @if($item->windows > 1)
        <details>
            <summary>Dernières interventions de Cloudflare</summary>
            <ol class="inc-history">
                @foreach($cloudHistory->get("$item->action/$item->service/$item->area", []) as $event)
                    <li><strong>{{ $format($event->occurred_at) }}</strong>
                        · {{ $event->reviewed_at ? 'Examiné le '.$format($event->reviewed_at) : 'À examiner' }}</li>
                @endforeach
            </ol>
        </details>
    @endif
    @include('admin.security.incident-review')
</article>
