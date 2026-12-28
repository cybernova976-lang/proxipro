@php
    $blocked = $item->action === 'block';
    $service = \App\Services\CloudflareIncidentJournal::SERVICES[$item->service];
    [$place, $explanation] = match ($item->area) {
        'config' => ['Accès à des fichiers protégés', 'Des requêtes visaient des fichiers de configuration ou des pages de maintenance qui ne sont pas destinés aux visiteurs.'],
        'admin' => ['Accès à l’administration', 'Ces demandes concernaient les pages réservées aux administrateurs de Prokejem.'],
        'auth' => ['Connexion et inscription', 'Ces demandes visaient les pages de connexion, de création ou de récupération de compte.'],
        'tools' => ['Accès à Prokejem Outils', 'Ces demandes concernaient les outils en ligne de Prokejem.'],
        default => ['Autres pages du site', 'Ces demandes concernaient les autres pages et ressources du site.'],
    };
    $protection = match ($item->service) {
        'custom' => 'Une règle de protection définie pour Prokejem a déclenché cette intervention.',
        'managed' => 'Cloudflare a reconnu un type de requête visé par ses règles de sécurité.',
        'rate' => 'Le nombre de demandes a dépassé la limite autorisée.',
        'bot' => 'Cloudflare a détecté des signes de navigation automatisée.',
        'ddos' => 'Cloudflare a détecté un volume de trafic susceptible de perturber le site.',
        default => 'Cloudflare est intervenu avant que la requête ne parvienne au site.',
    };
@endphp
<details id="inc-{{ $item->kind }}" class="inc-card inc-edge inc-fold" @if($item->expanded) open @endif>
    <summary>
        <span class="inc-top">
            <span class="inc-tag"><i class="fas fa-cloud" aria-hidden="true"></i> Cloudflare</span>
            <span class="inc-level inc-level-{{ $blocked ? 2 : 1 }}">{{ $blocked ? 'Trafic bloqué' : 'Contrôle du navigateur' }}</span>
        </span>
        <span class="inc-title">{{ $place }}</span>
        <span class="inc-caption">
            @if($blocked)
                {{ $cfNumber($item->windows) }} {{ $item->windows > 1 ? 'requêtes bloquées avant d’atteindre le site' : 'requête bloquée avant d’atteindre le site' }}
            @else
                {{ $cfNumber($item->windows) }} {{ $item->windows > 1 ? 'vérifications demandées au navigateur' : 'vérification demandée au navigateur' }}
            @endif
        </span>
        <span class="inc-when">Dernier signal le {{ $format($item->last_seen) }} · {{ $item->pending ? 'À examiner' : 'Examiné' }}</span>
    </summary>
    <p>{{ $explanation }} {{ $protection }}</p>
    @if(!$blocked)
        <p class="inc-action">Ce contrôle peut aussi se produire pendant une visite normale. À lui seul, il ne signale pas une intrusion.</p>
    @endif
    @if($item->service !== 'custom')
        <p class="inc-time">Protection utilisée par Cloudflare · {{ $service }}</p>
    @endif
    <ol class="inc-history">
        @foreach($item->details as $event)
            <li><strong>{{ $format($event->occurred_at) }}</strong>
                · {{ $event->reviewed_at ? 'Examiné le '.$format($event->reviewed_at) : 'À examiner' }}</li>
        @endforeach
    </ol>
    {{ $item->details->links('pagination::simple-bootstrap-5') }}
    @include('admin.security.incident-review')
</details>
