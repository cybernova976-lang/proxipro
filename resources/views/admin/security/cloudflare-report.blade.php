<section class="inc-origin inc-edge" aria-labelledby="inc-edge-title">
    <h2 id="inc-edge-title"><i class="fas fa-cloud" aria-hidden="true"></i> Cloudflare</h2>
    <p>Filtrage avant l’arrivée sur Prokejem</p>
    <dl class="inc-metrics">
        <div><dt>Blocages</dt><dd>{{ $cfNumber($edge->blocked) }}</dd></div>
        <div><dt>Vérifications</dt><dd>{{ $cfNumber($edge->challenges) }}</dd></div>
    </dl>
    @if($edge->total || $sync?->succeeded_at)
        <p class="inc-time">Événements observés · Cloudflare peut afficher un échantillon.</p>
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
        <summary>Collecte Cloudflare{{ auth()->user()->isPrincipalAdmin() ? ' et import' : '' }}</summary>
        <p>Seuls les blocages et les demandes de vérification sont comptés. Une vérification peut correspondre à une visite normale.</p>
        @if($connected)
            <p>Mise à jour toutes les 5 minutes. Les deux dernières minutes sont laissées à Cloudflare pour traiter les données.</p>
        @endif
        @if(auth()->user()->isPrincipalAdmin())
            <form method="post" action="{{ route('admin.security-activity.cloudflare.import') }}" enctype="multipart/form-data">
                @csrf
                <label for="inc-file">Export JSON des événements de sécurité de prokejem.fr</label>
                <input id="inc-file" type="file" class="form-control" name="export" accept=".json,application/json" required>
                <p class="inc-time">7 jours · 4 Mo et 2 000 événements maximum. Les doublons sont ignorés. Le fichier n’est pas conservé.</p>
                <button class="btn btn-outline-primary" type="submit">Importer les événements</button>
            </form>
        @endif
    </details>
</section>
