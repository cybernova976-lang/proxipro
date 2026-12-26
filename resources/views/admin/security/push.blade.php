@php
    $current = $delivery['current'];
    $devices = $delivery['devices'];
    $subscribed = $current && $devices->contains('device_id', $current);
@endphp
<section id="alertes-mobiles" class="security-panel security-push mb-3"
    data-endpoint="{{ route('admin.security-activity.push') }}" data-vapid="{{ $delivery['pushKey'] }}"
    data-active="{{ $subscribed ? '1' : '0' }}" aria-labelledby="security-push-title">
    <div class="security-push-top">
        <span class="security-push-icon"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21a3 3 0 0 0 4 0"/></svg></span>
        <div>
            <h2 id="security-push-title">Notifications de sécurité</h2>
            <span class="security-push-badge" data-push-state>{{ $subscribed ? 'Activées ici' : 'Désactivées ici' }}</span>
        </div>
        <a href="{{ route('principal.devices') }}#alertes">Voir les alertes <i aria-hidden="true" class="fas fa-arrow-right"></i></a>
    </div>
    <p>Recevez une notification sur cet appareil même après déconnexion, sans utiliser de SMS. Les coordonnées restent privées sur l’écran verrouillé.</p>
    @if(!$ownerFactor->secret)
        <a href="#double-authentification">Activez la double authentification pour commencer</a>
    @else
        @if(!$delivery['pushKey'])
            <p>Service momentanément indisponible. Vos autres alertes restent en place.</p>
        @endif
        <div class="security-push-buttons">
            <button type="button" class="btn btn-primary" data-mobile-enable hidden>Activer sur cet appareil</button>
            <button type="button" class="btn btn-primary" data-mobile-test hidden>Tester sur cet appareil</button>
        </div>
        <noscript>Activez JavaScript pour gérer les notifications de cet appareil.</noscript>
        @if($devices->isNotEmpty())
            <ul class="security-push-list" aria-label="Appareils qui reçoivent les alertes">
                @foreach($devices as $device)
                    <li>
                        <div>
                            <strong>{{ $device->browser }}</strong>
                            <small>{{ $device->device_id === $current ? 'Cet appareil · ' : '' }}Depuis le {{ \Illuminate\Support\Carbon::parse($device->created_at, 'UTC')->timezone('Indian/Mayotte')->format('d/m/Y à H:i') }}</small>
                        </div>
                        <button type="button" class="btn btn-outline-danger" data-mobile-disable="{{ $device->device_id }}"
                            data-device-name="{{ $device->browser }}" data-local="{{ $device->device_id === $current ? '1' : '0' }}">Désactiver</button>
                    </li>
                @endforeach
            </ul>
            <small>La déconnexion simple conserve vos notifications. Retirer un appareil ou fermer toutes les sessions supprime aussi les notifications des appareils concernés.</small>
        @endif
        <form class="security-push-confirm" hidden method="post" action="{{ route('admin.security-activity.push') }}">
            @csrf
            <strong data-confirm-text></strong>
            @include('principal.field')
            <div class="security-push-buttons">
                <button class="btn btn-primary" type="submit">Confirmer</button>
                <button class="btn btn-link" type="button" data-mobile-cancel>Annuler</button>
            </div>
        </form>
        <p data-mobile-feedback role="status" aria-live="polite" hidden></p>
        <script defer src="{{ asset('js/admin-security-push.js') }}?v={{ filemtime(public_path('js/admin-security-push.js')) }}"></script>
    @endif
    <small class="security-push-foot"><i class="fas fa-shield-alt" aria-hidden="true"></i> Sur un appareil ou un réseau non reconnu, un mot de passe correct déclenche une alerte même si la vérification est abandonnée.</small>
</section>
