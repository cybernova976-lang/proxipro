@php
    $blocked = $item->action === 'block';
    $service = $item->service === 'custom' ? 'Règle définie pour Prokejem' : \App\Services\CloudflareIncidentJournal::SERVICES[$item->service];
    $volume = static fn ($count) => $quantity($count).' '.($blocked
        ? ($count > 1 ? 'blocages' : 'blocage') : ($count > 1 ? 'vérifications' : 'vérification'));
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
            <span class="inc-rule">{{ $service }}</span>
        </span>
        <span class="inc-title">{{ $place }}</span>
        <span class="inc-caption">
            @if(!$item->requests)
                Signalement complémentaire · Blocage déjà compté
            @elseif($blocked)
                <strong>{{ $cfNumber($item->requests) }} {{ $item->requests > 1 ? 'requêtes bloquées' : 'requête bloquée' }} {{ $duration }}</strong>
            @else
                <strong>{{ $volume($item->requests) }} {{ $duration }}</strong>
            @endif
            @if(!$slice && $item->details->onFirstPage() && $item->details->isNotEmpty() && $item->details->first()->hourly)
                @php($recentHour = \App\Support\IncidentSlot::hourOf($item->last_seen, $end))
                <span class="inc-recent">{{ $volume($item->details->first()->hourly) }} le {{ substr($format($item->last_seen), 0, 5) }} · {{ $recentHour['range'] }}</span>
            @endif
        </span>
        <span class="inc-when">Dernier signal le {{ $format($item->last_seen) }} · {{ $item->pending ? 'À examiner' : 'Examiné' }}</span>
    </summary>
    <p>{{ $explanation }}</p>
    @if(!$blocked)
        <p class="inc-action">Ce contrôle peut aussi se produire pendant une visite normale. À lui seul, il ne signale pas une intrusion.</p>
    @endif
    @if($item->windows > $item->requests)
        <p class="inc-time">Plusieurs règles ont signalé le même envoi. Chaque requête est comptée une seule fois, à son premier signal.</p>
    @endif
    @if($item->legacy)
        <p class="inc-time">Pour les anciens relevés sans identifiant de requête, chaque signal de blocage compte une fois.</p>
    @endif
    <ol class="inc-moments" aria-label="Détail par seconde, du plus récent au plus ancien">
        @foreach($item->details as $event)
            @php($hour = \App\Support\IncidentSlot::hourOf($event->occurred_at, $end))
            <li>
                <details class="inc-moment">
                    <summary>
                        <strong>{{ $format($event->occurred_at) }}</strong>
                        <span>{{ $event->requests ? $volume($event->requests) : 'Déjà compté' }}</span>
                        <span class="inc-inspect">{{ $event->pending ? 'À examiner' : 'Examiné' }} · Détails</span>
                    </summary>
                    <div class="inc-body">
                        <dl class="inc-facts">
                            <div><dt>Décision</dt><dd>{{ $blocked ? 'Blocage avant l’arrivée sur Prokejem' : 'Vérification du navigateur demandée' }}</dd></div>
                            <div><dt>Zone concernée</dt><dd>{{ $place }}</dd></div>
                            <div><dt>{{ $slice ? 'Groupe sur ce créneau' : 'Groupe sur la tranche '.$hour['range'] }}</dt><dd>{{ $volume($event->hourly) }}</dd></div>
                        </dl>
                        <p>{{ $protection }}</p>
                        @if($event->signals > $event->requests)
                            <p>{{ $quantity($event->signals) }} {{ $event->signals > 1 ? 'signaux' : 'signal' }} de règle à cette seconde · {{ $volume($event->requests) }} ajouté{{ $event->requests > 1 ? 's' : '' }} au total.</p>
                        @endif
                        @if($event->reviewed_at)
                            <p class="inc-time">{{ $event->pending ? 'Examen partiel' : 'Examiné' }} le {{ $format($event->reviewed_at) }}</p>
                        @endif
                        <div class="inc-top">
                            @if(!$slice && $blocked)
                                <a href="{{ $hour['url'] }}">Tous les blocages · {{ $hour['range'] }} <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
                            @endif
                            @if($event->pending && auth()->user()->isPrincipalAdmin())
                                <form method="post" action="{{ route('admin.security-activity.cloudflare.review', [$event->ticket] + $incidentParams) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-primary" name="portee" value="instant">Marquer cette ligne comme examinée</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </details>
            </li>
        @endforeach
    </ol>
    {{ $item->details->links('pagination::simple-bootstrap-5') }}
    @if($item->moments > 1 || ($item->pending && $item->pending != $item->windows))
        @include('admin.security.incident-review')
    @endif
</details>
