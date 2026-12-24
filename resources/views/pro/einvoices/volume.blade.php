<section class="fx-volume" id="volume" aria-label="Volume de facturation électronique">
    <div>
        <strong>{{ $monthlyVolume['count'] }} {{ $monthlyVolume['count'] > 1 ? 'factures échangées' : 'facture échangée' }}</strong>
        <small>{{ $monthlyVolume['month'] }} · {{ $monthlyVolume['activity']->out }} à l’envoi · {{ $monthlyVolume['activity']->in }} à la réception</small>
        <small>Échanges réels confirmés, hors essais et imports manuels.</small>
    </div>
    @if($monthlyVolume['threshold'])
        <div>
            <label>Seuil de suivi · {{ $monthlyVolume['threshold'] }} factures
                <progress value="{{ min($monthlyVolume['count'], $monthlyVolume['threshold']) }}" max="{{ $monthlyVolume['threshold'] }}"></progress>
            </label>
            @if($monthlyVolume['level'])
                <strong class="fx-volume-warning" role="status">{{ $monthlyVolume['level'] === 100 ? 'Seuil atteint' : 'Vous approchez du seuil' }}</strong>
                <small>Vos échanges continuent sans supplément automatique. Si ce volume devient habituel, contactez Prokejem pour faire le point.</small>
            @endif
        </div>
    @endif
</section>
