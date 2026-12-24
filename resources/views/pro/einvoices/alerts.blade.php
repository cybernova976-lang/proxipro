@php($contact = \App\Services\EInvoicing\InvoiceContacts::preferences($user))
<section class="fx-card" id="alertes" style="scroll-margin-top:100px">
    <h2>Mes alertes de validation</h2>
    <p>Accord, refus ou retrait, vous êtes prévenu dans Prokejem et par <strong>{{ $contact['sms'] && $contact['enabled'] ? 'SMS au numéro se terminant par '.$contact['last'] : 'e-mail à votre adresse vérifiée' }}</strong>. Après un accord, reprenez l’action dans l’heure. Aucun dépôt automatique.</p>
    @if($contact['sms'])
        <form method="post" action="{{ route('pro.einvoices.partner.alerts') }}">@csrf
            <button class="fx-btn alt" name="action" value="email">Revenir à l’e-mail</button>
        </form>
    @elseif($contact['enabled'] && $available)
        @if($contact['last'])
            @if($contact['challenge'])
                <form method="post" action="{{ route('pro.einvoices.partner.alerts') }}" class="fx-actions">@csrf
                    <label>Code reçu par SMS<input class="form-control" name="code" required autocomplete="one-time-code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6"></label>
                    <button class="fx-btn" name="action" value="verify">Confirmer mon numéro</button>
                </form>
            @endif
            <form method="post" action="{{ route('pro.einvoices.partner.alerts') }}">@csrf
                <button class="fx-btn alt" name="action" value="request">{{ $contact['challenge'] ? 'Renvoyer le code' : 'Choisir les SMS' }} · •••• {{ $contact['last'] }}</button>
            </form>
        @else
            <p>Renseignez un numéro de téléphone dans votre profil pour choisir les SMS.</p>
        @endif
    @endif
    @if($contact['enabled'] || $contact['sms'])<p>Si les SMS sont indisponibles, votre adresse e-mail vérifiée prend le relais.</p>@endif
    <form class="fx-actions" method="post" action="{{ route('pro.einvoices.partner.alerts') }}">@csrf
        <label><input type="checkbox" name="push" value="1" @checked($contact['push'])> Aussi sur mes appareils autorisés, avec un rappel après 30 minutes si l’accord reste inutilisé</label>
        <button class="fx-btn alt" name="action" value="push">Enregistrer mon choix</button>
    </form>
    @include('partials.push-notification-controls')
</section>
