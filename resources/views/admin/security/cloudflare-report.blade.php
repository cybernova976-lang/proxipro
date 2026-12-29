<section class="inc-origin inc-edge" aria-labelledby="inc-edge-title">
    <h2 id="inc-edge-title"><i class="fas fa-cloud" aria-hidden="true"></i> Cloudflare</h2>
    <p>Ce que Cloudflare a filtré avant l’arrivée sur le site.</p>
    <dl class="inc-metrics">
        <div><dt>Requêtes bloquées</dt><dd>{{ $cfNumber($edge->blocked) }}</dd></div>
        <div><dt>Vérifications du navigateur</dt><dd>{{ $cfNumber($edge->challenges) }}</dd></div>
    </dl>
    @if($edge->total || $sync?->succeeded_at)
        <p class="inc-time">Cloudflare peut fournir un échantillon des événements.</p>
    @endif
    @if(!$connected)
        <p class="inc-warning">{{ $sync?->imported_at ? 'Import manuel uniquement.' : 'Synchronisation automatique non configurée.' }}</p>
    @elseif($sync?->error)
        <p class="inc-warning" role="status">{{ match ($sync->error) {
            'denied' => 'Accès refusé. Vérifiez la zone et le droit de lecture des statistiques.',
            'limited' => 'Limite de lecture Cloudflare atteinte. Nouvel essai automatique.',
            'network' => 'Cloudflare est injoignable. Nouvel essai automatique.',
            default => 'Données indisponibles. Vérifiez l’accès aux événements de sécurité.',
        } }}</p>
    @elseif(!$sync?->succeeded_at)
        <p class="inc-time">En attente du premier relevé automatique.</p>
    @elseif($delayed)
        <p class="inc-warning">Synchronisation en retard de plus de 15 minutes.</p>
    @endif
    @if($sync?->succeeded_at)
        <p class="inc-time">Dernière synchronisation le {{ $format($sync->succeeded_at) }}</p>
    @endif
    @if($sync?->imported_at)
        <p class="inc-time">Dernier import manuel le {{ $format($sync->imported_at) }}</p>
    @endif
    @if($incomplete)
        <p class="inc-warning">Relevé partiel sur la période. Certaines données ont été omises.</p>
    @endif
    <details>
        <summary>Détail du bilan Cloudflare</summary>
        <p>Chaque envoi bloqué compte une fois, même si plusieurs règles le signalent. Les vérifications du navigateur sont comptées séparément.</p>
        @if($edge->legacy)<p class="inc-time">Pour les anciens relevés sans identifiant de requête, chaque signal de blocage compte une fois.</p>@endif
        @if($connected)
            <p>Mise à jour toutes les 5 minutes. Les deux dernières minutes sont laissées à Cloudflare pour traiter les données.</p>
        @endif
    </details>
</section>
