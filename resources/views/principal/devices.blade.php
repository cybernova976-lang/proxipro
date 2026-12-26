@php
    $time = fn ($value) => \Illuminate\Support\Carbon::parse($value, 'UTC')->timezone('Indian/Mayotte')->format('d/m/Y à H:i');
    $states = ['pending' => 'en attente', 'sent' => 'transmis', 'uncertain' => 'non confirmé', 'off' => 'désactivé', 'failed' => 'échec', 'quota' => 'plafond atteint', 'sending' => 'en cours',
        'combined' => 'regroupé avec la connexion', 'reserved' => 'réservé aux urgences', 'partial' => 'transmis sur certains appareils'];
@endphp
<small>Administration · Sécurité</small>
<h1>Mes appareils et sessions</h1>
<p>Heure de Mayotte. Le réseau est masqué et le pays estimé. @if($enabled)Pour chaque changement, utilisez un nouveau code de l’application.@endif</p>
<div class="columns">
    <div>
        <section>
            <h2>Sessions ouvertes <b>{{ $sessions->count() }}</b></h2>
            @foreach($sessions as $session)
                <article>
                    @if($session->id === $current)<small>Session actuelle</small>@endif
                    <strong>{{ $session->browser }}</strong>
                    <p>{{ $session->network }} · {{ $session->country ?? 'Pays inconnu' }}<br>
                    Connexion le {{ $time($session->started_at) }} par {{ ['password' => 'mot de passe', 'recovery' => 'code de secours', 'google' => 'Google', 'passkey' => 'clé d’accès'][$session->method] ?? 'authentification' }}<br>
                    Dernière activité le {{ $time($session->last_seen_at) }}</p>
                    @include('principal.action', ['action'=>'close', 'label'=>'Fermer cette session', 'reference'=>$session->id, 'help'=>'Cet accès sera interrompu dès la prochaine requête.'])
                </article>
            @endforeach
            @include('principal.action', ['action'=>'all', 'label'=>'Fermer toutes les sessions', 'help'=>'Vous serez aussi déconnecté. Tous les appareils reconnus et leurs notifications de sécurité seront retirés.'])
        </section>
        <section>
            <h2>Appareils</h2>
            <p>La reconnaissance dure 30 jours sur ce navigateur. @if($enabled && $smart)Elle permet de se connecter sans code supplémentaire si la connexion reste habituelle.@elseif($enabled)Le code reste obligatoire à chaque connexion.@endif</p>
            @foreach($devices as $device)
                <article>
                    @if($device->id === $currentDevice)<small>Cet appareil</small>@endif
                    <strong>{{ $device->browser }}</strong>
                    <p>{{ $device->network }} · {{ $device->country ?? 'Pays inconnu' }}</p>
                    @if($device->trusted_until && now('UTC')->lt($device->trusted_until))
                        <p>Reconnu jusqu’au {{ $time($device->trusted_until) }}</p>
                        @include('principal.action', ['action'=>'revoke', 'label'=>'Retirer cet appareil', 'reference'=>$device->id, 'help'=>'Les sessions et notifications de sécurité de cet appareil seront arrêtées.'])
                    @else
                        @include('principal.action', ['action'=>'trust', 'label'=>'Reconnaître cet appareil', 'reference'=>$device->id, 'help'=>'À réserver à un appareil personnel.'])
                    @endif
                </article>
            @endforeach
        </section>
    </div>
    <div>
        <section>
            @include('principal.toggle')
            @if($enabled)
            <p>{{ $remaining }} {{ $remaining === 1 ? 'code de secours disponible' : 'codes de secours disponibles' }}</p>
            @include('principal.action', ['action'=>'codes', 'label'=>'Renouveler les codes', 'help'=>'Les anciens codes seront invalidés immédiatement.'])
            @include('principal.action', ['action'=>'replace', 'label'=>'Changer d’application', 'help'=>'Gardez votre ancienne application jusqu’à la fin. Les clés d’accès seront à réenregistrer.'])
            @endif
        </section>
        @if($enabled)
            @include('principal.keys')
        @endif
        <section class="risk">
            <h2>Activité suspecte ?</h2>
            @include('principal.action', ['action'=>'block', 'label'=>'Protéger mon compte', 'help'=>'Ferme toutes les sessions, retire les appareils et clés d’accès et impose une réinitialisation du mot de passe.'])
        </section>
        <section id="alertes">
            <h2>Alertes du compte</h2>
            <a href="{{ route('admin.security-activity') }}#security-notifications">Gérer les e-mails et SMS</a>
            <p><a href="{{ route('admin.security-activity') }}#alertes-mobiles">Gérer les notifications de sécurité</a></p>
            <p>Sur les dernières 48 heures. « Transmis » indique la remise au service d’envoi.</p>
            @forelse($history as $item)
                <article>
                    <strong>{{ \App\Services\PrincipalNotices::MESSAGES[$item->event][0] ?? 'Activité du compte' }}</strong>
                    <p>{{ $time($item->created_at) }}<br>E-mail {{ $states[$item->mail_status] }} · SMS {{ $states[$item->sms_status] }}</p>
                    @if($item->push_status !== 'off')<p>Notification · {{ $states[$item->push_status] }}</p>@endif
                </article>
            @empty
                <p>Aucune alerte récente.</p>
            @endforelse
        </section>
    </div>
</div>
