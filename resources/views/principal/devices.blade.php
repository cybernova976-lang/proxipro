@php
    $time = fn ($value) => \Illuminate\Support\Carbon::parse($value, 'UTC')->timezone('Indian/Mayotte')->format('d/m/Y à H:i');
    $now = now('UTC');
    $remainingTime = function ($until) use ($now) {
        $seconds = \Illuminate\Support\Carbon::parse($until, 'UTC')->timestamp - $now->timestamp;
        if ($seconds < 60) {
            return 'Moins d’une minute';
        }
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        return implode(' ', array_filter([
            $hours >= 24 ? intdiv($hours, 24).' j' : null,
            $hours % 24 ? ($hours % 24).' h' : null,
            $minutes ? $minutes.' min' : null,
        ]));
    };
    $states = ['pending' => 'en attente', 'sent' => 'transmis', 'uncertain' => 'non confirmé', 'off' => 'désactivé', 'failed' => 'échec', 'quota' => 'plafond atteint', 'sending' => 'en cours',
        'combined' => 'regroupé avec la connexion', 'reserved' => 'réservé aux urgences', 'partial' => 'transmis sur certains appareils'];
@endphp
<small>Administration · Sécurité</small>
<h1>Mes appareils et sessions</h1>
<p>Heure de Mayotte · Réseau masqué · Pays estimé. @if($enabled)Pour chaque changement, utilisez un nouveau code de l’application.@endif</p>
<div class="columns">
    <div>
        <section id="appareils">
            <h2>Appareils <b>{{ $devices->count() }}</b></h2>
            @if($enabled && $smart)
                <p>La reconnaissance est propre à chaque navigateur. Vous pouvez vous déconnecter et changer d’adresse IP dans le même pays. La date de fin reste fixe.</p>
            @elseif($enabled)
                <p>Votre réglage impose une vérification à chaque connexion, même sur un appareil reconnu.</p>
            @else
                <p>La reconnaissance sert à identifier vos appareils dans les alertes de connexion.</p>
            @endif
            @foreach($devices as $device)
                @php($here = $device->id === $currentDevice)
                @php($trusted = $device->trusted_until && $now->lt($device->trusted_until))
                <article class="device">
                    @if($here)<small class="here">Cet appareil</small>@endif
                    <strong>{{ $device->label ?? $device->browser }}</strong>
                    <p>@if($device->label !== null){{ $device->browser }}<br>@endif
                        {{ $device->network }} · {{ $device->country ?? 'Pays inconnu' }}<br>
                        Dernière utilisation le {{ $time($device->updated_at) }}</p>
                    @if($trusted)
                        <div class="trust-period">
                            <strong>Reconnu jusqu’au {{ $time($device->trusted_until) }}</strong>
                            <span>Temps restant · {{ $remainingTime($device->trusted_until) }}</span>
                        </div>
                    @else
                        <p>{{ $device->trusted_until ? 'Reconnaissance expirée' : 'Appareil non reconnu' }}</p>
                    @endif
                    @include('principal.action', ['action'=>'rename', 'label'=>$device->label !== null ? 'Renommer' : 'Nommer cet appareil', 'reference'=>$device->id, 'help'=>'Ce nom vous aide à reconnaître ce navigateur. Laissez le champ vide pour revenir au nom par défaut.'])
                    @if(!$trusted && $here)
                        @include('principal.action', ['action'=>'trust', 'label'=>'Reconnaître cet appareil', 'reference'=>$device->id, 'help'=>'Réservez cette option à votre appareil personnel. La reconnaissance dure 30 jours.'])
                    @endif
                    @include('principal.action', ['action'=>'revoke', 'label'=>'Retirer cet appareil', 'reference'=>$device->id, 'help'=>($here ? 'Vous serez déconnecté. ' : '').'Les sessions et notifications de sécurité de cet appareil seront arrêtées.'.($enabled ? ' Une vérification sera nécessaire à la prochaine connexion.' : '')])
                </article>
            @endforeach
        </section>
        <section>
            <h2>Sessions ouvertes <b>{{ $sessions->count() }}</b></h2>
            @foreach($sessions as $session)
                <article>
                    @if($session->id === $current)<small>Session actuelle</small>@endif
                    <strong>{{ $devices->get($session->device_id)?->label ?? $session->browser }}</strong>
                    <p>{{ $session->network }} · {{ $session->country ?? 'Pays inconnu' }}<br>
                    Connexion le {{ $time($session->started_at) }} par {{ ['password' => 'mot de passe', 'recovery' => 'code de secours', 'google' => 'Google', 'passkey' => 'clé d’accès'][$session->method] ?? 'authentification' }}<br>
                    Dernière activité le {{ $time($session->last_seen_at) }}</p>
                    @include('principal.action', ['action'=>'close', 'label'=>'Fermer cette session', 'reference'=>$session->id, 'help'=>'Cet accès sera interrompu dès la prochaine requête.'])
                </article>
            @endforeach
            @include('principal.action', ['action'=>'all', 'label'=>'Fermer toutes les sessions', 'help'=>'Vous serez aussi déconnecté. Tous les appareils reconnus et leurs notifications de sécurité seront retirés.'])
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
        @if($recent->isNotEmpty())
            <section id="connexions">
                <h2>Connexions récentes</h2>
                <p>Motifs des vérifications et des accès reconnus sur les dernières 48 heures.</p>
                @foreach($recent as $entry)
                    @if($loop->iteration === 4)<details><summary>Voir les autres connexions</summary>@endif
                    <article>
                        <strong>{{ $devices->get($entry->device_id)?->label ?? $entry->browser }}</strong>
                        <p>{{ $time($entry->started_at) }}<br>{{ __('principal.activity.'.$entry->verification_reason) }}</p>
                    </article>
                    @if($loop->last && $loop->count > 3)</details>@endif
                @endforeach
            </section>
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
