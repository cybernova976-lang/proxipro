@php
    [$reason, $explanation] = match ($group->kind) {
        'protected' => ['Réponse inattendue sur une adresse protégée', 'Le serveur a répondu positivement à une demande visant une adresse normalement inaccessible. Vérifiez ce qui a été renvoyé.'],
        'errors' => ['Erreurs serveur répétées', 'Plusieurs requêtes ont échoué en peu de temps. Vérifiez le fonctionnement du site à ces heures.'],
        'escalated' => ['Accès répétés à des fichiers protégés', 'Prokejem a temporairement renforcé le blocage après plusieurs tentatives.'],
        'probes' => ['Tentatives d’accès à des fichiers protégés', 'Des requêtes visaient des fichiers de configuration ou des pages réservées à la maintenance du site.'],
        'auth' => ['Trop de tentatives sur les pages de connexion', 'Prokejem a ralenti les demandes pour protéger les comptes.'],
        'traffic' => ['Trop de requêtes en peu de temps', 'Prokejem a refusé les demandes au-delà de la limite autorisée.'],
        default => ['Erreur du serveur', 'Le site n’a pas pu répondre à certaines demandes.'],
    };
@endphp
<details id="inc-{{ $group->kind }}" class="inc-card inc-local inc-fold" @if($group->expanded) open @endif>
    <summary>
        <span class="inc-top">
            <span class="inc-tag"><i class="fas fa-server" aria-hidden="true"></i> Prokejem</span>
            <span class="inc-level inc-level-{{ $group->severity }}">{{ $levels[$group->severity] }}</span>
        </span>
        <span class="inc-title">{{ $reason }}</span>
        <span class="inc-caption">
            @if($group->blocked)<strong>{{ $number($group->blocked) }} {{ $group->blocked > 1 ? 'requêtes refusées' : 'requête refusée' }} {{ $duration }}</strong> · @endif
            {{ $number($group->networks) }} {{ $group->networks > 1 ? 'origines réseau' : 'origine réseau' }}{{ $group->blocked ? '' : ' '.$duration }}
            @if($group->probes) · {{ $number($group->probes) }} {{ $group->probes > 1 ? 'accès tentés' : 'accès tenté' }} @endif
            @if($group->errors) · {{ $number($group->errors) }} {{ $group->errors > 1 ? 'erreurs' : 'erreur' }} @endif
        </span>
        <span class="inc-when">Dernier signal le {{ $format($group->last_seen) }} · {{ $group->pending ? 'À examiner' : 'Examiné' }}</span>
    </summary>
    <p>{{ $explanation }} Une origine réseau peut être partagée par plusieurs personnes.</p>
    @foreach($group->details as $item)
        @php($level = $item->severity)
        <details class="inc-source inc-moment">
            <summary>
                <strong>{{ $format($item->last_seen) }}</strong>
                <span>Origine {{ strtoupper(substr($item->source, 0, 10)) }} @if($item->blocked) · {{ $number($item->blocked) }} refus @endif</span>
                <span class="inc-inspect">{{ $item->pending ? 'À examiner' : 'Examiné' }} · Détails</span>
            </summary>
            <div class="inc-body">
            <p>Dernier signal le {{ $format($item->last_seen) }} · Premier signal le {{ $format($item->first_seen) }}</p>
            <dl class="inc-metrics">
                @foreach(['requests' => 'Requêtes', 'peak' => 'Pic par seconde', 'blocked' => 'Requêtes refusées (429)', 'missing' => 'Pages absentes (404)'] as $metric => $label)
                    <div><dt>{{ $label }}</dt><dd>{{ $number($item->$metric) }}</dd></div>
                @endforeach
            </dl>
            <p class="inc-action"><strong>À faire</strong> ·
                @if($level == 4)
                    Contrôlez immédiatement les journaux Railway et les réponses aux heures indiquées.
                @elseif($level == 3)
                    Comparez les horaires avec les événements Cloudflare et le journal des connexions.
                @elseif($level == 2)
                    Vérifiez si ces tentatives se répètent ou si un utilisateur légitime est gêné.
                @else
                    Surveillez une éventuelle répétition. Aucun blocage manuel recommandé.
                @endif
            </p>
            <details>
                <summary>Réponses du serveur et historique de cette source</summary>
                <dl class="inc-details">
                    @foreach(['windows' => 'Minutes signalées', 'paths' => 'Chemins distincts au maximum en une minute',
                        'probes' => 'Requêtes techniques protégées', 'global_limits' => 'Refus pour volume global',
                        'auth_limits' => 'Refus du filtre sur l’authentification', 'escalated' => 'Refus renforcés',
                        'ok' => 'Réponses réussies (2xx)', 'protected_ok' => 'Dont adresses techniques protégées',
                        'admin_ok' => 'Dont espace admin', 'errors' => 'Erreurs serveur (5xx)',
                        'logins' => 'Connexions réussies', 'refusals' => 'Connexions refusées'] as $metric => $label)
                        <div><dt>{{ $label }}</dt><dd>{{ $number($item->$metric) }}</dd></div>
                    @endforeach
                </dl>
                @if($item->windows > 1)
                    <h3>Dernières minutes signalées</h3>
                    <ol class="inc-history">
                        @foreach($history->get($item->source, []) as $signal)
                            <li>
                                <strong>{{ $format($signal->first_seen) }} · {{ $levels[$signal->severity] }}</strong>
                                <span>{{ $number($signal->requests) }} {{ $signal->requests == 1 ? 'requête' : 'requêtes' }} · {{ $number($signal->paths) }} {{ $signal->paths == 1 ? 'chemin' : 'chemins' }} · {{ $number($signal->blocked) }} refus pour excès de trafic</span>
                                @if($signal->reviewed_at)<span>Examiné le {{ $format($signal->reviewed_at) }}</span>@endif
                            </li>
                        @endforeach
                    </ol>
                @endif
                <p>Ces chiffres concernent les minutes signalées. Une réponse du serveur ne prouve pas qu’un compte a été ouvert. Plusieurs personnes peuvent utiliser le même réseau.</p>
                @if($item->escalated)
                    <p>Limitation renforcée sur les seules adresses techniques, pendant 2 puis 10 minutes en cas de récidive.</p>
                @endif
                <a href="{{ route('admin.security-activity.journal', ['action' => 'login']) }}#journal-title">Vérifier les connexions des dernières 48 h</a>
            </details>
            @include('admin.security.incident-review')
            </div>
        </details>
    @endforeach
    {{ $group->details->links('pagination::simple-bootstrap-5') }}
</details>
