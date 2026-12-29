@php
    $result = session('security_delivery_result');
    $modes = \App\Services\SecurityAlertContacts::MODES;
    $post = route('admin.security-activity.notifications');
    $last = $delivery['last'];
    $checked = $delivery['checked'] ? \Illuminate\Support\Carbon::parse($delivery['checked'], 'UTC') : null;
    $stale = $checked && $checked->lt($now->copy()->subMinutes(5));
    $problem = ! $delivery['ready'] || $stale || ($last && in_array($last->mail_status, ['failed', 'uncertain'], true));
    $status = ['sent' => 'transmis', 'failed' => 'échec', 'pending' => 'en attente', 'uncertain' => 'envoi non confirmé',
        'sending' => 'en cours', 'quota' => 'plafond atteint', 'cancelled' => 'annulé', 'standby' => 'en secours',
        'reserved' => 'réservé aux urgences', 'partial' => 'transmis sur certains appareils'];
    $limit = \App\Services\SecurityAlertDelivery::SMS_LIMIT;
    $reserve = \App\Services\SecurityAlertDelivery::RESERVED;
@endphp
<details class="security-panel security-delivery mb-4" id="security-notifications"
         @if($delivery['challenge'] || $result || $problem || $errors->has('factor')) open @endif>
    <summary>
        <i class="fas fa-bell" aria-hidden="true"></i>
        <span>Alertes hors connexion
            <small>{{ $problem ? 'Envois à vérifier' : ($delivery['challenge'] ? 'Confirmer mon téléphone' : $modes[$delivery['mode']]) }}</small>
            @if($delivery['mode'] !== 'mail')
                <small class="{{ $delivery['used'] >= $limit ? 'text-danger' : '' }}">{{ $delivery['used'] }} / {{ $limit }} SMS utilisés sur 24 h
                    @if($delivery['used'] >= $limit) · Reprise le {{ $delivery['next']->copy()->timezone('Indian/Mayotte')->format('d/m à H:i') }} (Mayotte)
                    @elseif($delivery['used'] >= $limit - $reserve) · Réserve de sécurité
                    @endif
                </small>
            @endif
        </span>
        <span class="security-delivery-toggle">Réglages <i class="fas fa-chevron-down" aria-hidden="true"></i></span>
    </summary>
    @if($result)
        <div class="alert {{ $result['ok'] ? 'alert-success' : 'alert-warning' }} mt-3" role="status">{{ $result['message'] }}</div>
    @endif
    @if(!$delivery['ready'])
        <p class="alert alert-warning mt-3">Le compte principal doit être actif et son adresse e-mail confirmée pour recevoir les alertes.</p>
    @else
        <p>En cas de hausse inhabituelle des passages de robots non identifiés, vous recevez au maximum une alerte toutes les six heures, par e-mail et sur les appareils inscrits. Ces alertes ne consomment aucun SMS.</p>
        @if($delivery['challenge'] || $delivery['verified'])
            <form method="post" action="{{ $post }}" class="security-delivery-form">
                @csrf
                @if($delivery['challenge'])
                    <div>
                        <label for="security-code">Code envoyé au •••• {{ $delivery['phone'] }}</label>
                        <input id="security-code" class="form-control" name="code" inputmode="numeric" autocomplete="one-time-code"
                               pattern="[0-9]{6}" maxlength="6" placeholder="6 chiffres" required>
                    </div>
                @endif
                <div>
                    <label for="security-channel">Recevoir les alertes par</label>
                    <select class="form-select" id="security-channel" name="mode">
                        @foreach($modes as $value => $title)
                            @continue($delivery['challenge'] && $value === 'mail')
                            <option value="{{ $value }}" @selected($delivery['mode'] === $value)>{{ $title }}</option>
                        @endforeach
                    </select>
                </div>
                @include('principal.field')
                @if($delivery['challenge'])
                    <button name="action" value="verify" class="btn btn-primary">Confirmer et activer</button>
                    <button name="action" value="cancel" class="btn btn-link" formnovalidate>Annuler</button>
                @else
                    <button name="action" value="save" class="btn btn-primary">Enregistrer</button>
                @endif
            </form>
        @endif
        @if(!$delivery['challenge'])
            <p>Prokejem vérifie les alertes chaque minute, même après déconnexion. Les échecs répétés sont regroupés pendant {{ \App\Services\SecurityAlertDelivery::COOLDOWN_MINUTES }} minutes.</p>
            @if($stale)
                <p class="alert alert-warning">Le dernier contrôle remonte à plus de cinq minutes. Les notifications peuvent avoir du retard.</p>
            @endif
            <div class="security-delivery-grid">
                <div>
                    <h3><i class="far fa-envelope" aria-hidden="true"></i> E-mail {{ $delivery['mode'] === 'sms' ? 'de secours' : 'confirmé' }}</h3>
                    <p>{{ $delivery['email'] }}</p>
                    <form method="post" action="{{ $post }}">
                        @csrf
                        <button class="btn btn-outline-primary" name="action" value="test">Recevoir un e-mail de test</button>
                    </form>
                </div>
                <div>
                    <h3><i class="fas fa-mobile-screen-button" aria-hidden="true"></i> SMS {{ $delivery['verified'] ? 'activés' : 'facultatifs' }}</h3>
                    <p>{{ $delivery['phone'] ? 'Numéro du profil · •••• '.$delivery['phone'] : 'Numéro de téléphone manquant' }}
                        · <a href="{{ route('profile.edit') }}">Modifier</a></p>
                    @if(!$delivery['sms'])
                        <p>Envoi SMS indisponible. Les alertes passent par e-mail.</p>
                    @elseif($delivery['phone'] && !$delivery['verified'])
                        <form method="post" action="{{ $post }}">
                            @csrf
                            <button class="btn btn-primary" name="action" value="request">Recevoir un code par SMS</button>
                        </form>
                    @endif
                    <div class="security-sms-gauge" aria-hidden="true">
                        @for($i = 1; $i <= $limit; $i++)
                            <span class="{{ $i <= $delivery['used'] ? 'spent' : ($i > $limit - $reserve ? 'reserved' : '') }}"></span>
                        @endfor
                    </div>
                    <small>{{ $delivery['used'] }} sur {{ $limit }} SMS d’alerte utilisés en 24 h. Les {{ $reserve }} derniers sont réservés aux incidents critiques. Le dernier reste disponible pour une connexion à vérifier, un changement de mot de passe, un blocage ou la désactivation de la double authentification.</small>
                    <small>Une fois le plafond atteint, l’e-mail prend le relais. Chaque SMS consomme des crédits Brevo. Les codes de vérification du téléphone sont comptés séparément.</small>
                </div>
            </div>
        @else
            <small>Le code est valable 10 minutes. Si vous ne l’avez pas reçu, annulez et redemandez-le après 90 secondes.</small>
        @endif
        <small>Dernier contrôle · {{ $checked ? $checked->timezone('Indian/Mayotte')->format('d/m à H:i').' (Mayotte)' : 'En attente du premier contrôle' }}</small>
        @if($last)
            <small>{{ json_decode($last->kinds, true) === [\App\Services\SecurityAlertSimulation::KIND] ? 'Test automatique' : 'Dernière alerte' }} · {{ \Illuminate\Support\Carbon::parse($last->occurred_at, 'UTC')->timezone('Indian/Mayotte')->format('d/m à H:i') }}
                @if($last->mail_status !== 'off') · E-mail {{ $status[$last->mail_status] ?? 'indisponible' }} @endif
                @if($last->sms_status !== 'off') · SMS {{ $status[$last->sms_status] ?? 'indisponible' }} @endif
                @if($last->push_status !== 'off') · Notification {{ $status[$last->push_status] ?? 'indisponible' }} @endif
            </small>
        @endif
    @endif
</details>
