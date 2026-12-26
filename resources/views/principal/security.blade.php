<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sécurité du compte · Prokejem</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="{{ asset('css/principal-security.css') }}?v={{ filemtime(public_path('css/principal-security.css')) }}">
    @if($mode === 'devices' || ($offerKey ?? false))
        <script defer src="{{ asset('js/principal-passkey.js') }}?v={{ filemtime(public_path('js/principal-passkey.js')) }}"></script>
    @endif
</head>
<body>
<main @class(['wide' => $mode === 'devices'])>
    <header>
        <span class="brand"><svg width="26" height="30" viewBox="0 0 26 30" aria-hidden="true"><path fill="#4844dc" d="M13 0 25 5V13Q25 23 13 30Q1 23 1 13V5Z"/><path d="m7 14 4 4 8-9" fill="none" stroke="#fff" stroke-width="2.6"/></svg>Prokejem</span>
        @if($mode === 'devices')<a href="{{ route('admin.security-activity') }}">Retour au journal</a>@endif
    </header>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    @if(in_array($mode, ['proof','setup','challenge']))
        <section>
            @if($mode === 'proof')
                <small>Double authentification · 1 sur 3</small>
                <h1>Confirmez votre adresse</h1>
                <p>Pour protéger le compte administrateur principal, commencez par demander un code à <strong>{{ $mail }}</strong>.</p>
                <form method="post" action="{{ route('principal.verify') }}">@csrf
                    <button class="secondary" name="action" value="send">Recevoir le code par e-mail</button>
                </form>
                <form method="post" action="{{ route('principal.verify') }}">@csrf
                    <label>Code reçu par e-mail <span>Valable 10 minutes</span>
                        <input type="text" name="proof" maxlength="6" inputmode="numeric" pattern="[0-9]{6}" autocomplete="one-time-code" required>
                    </label>
                    <button>Continuer</button>
                </form>
            @else
                @if($mode === 'setup')
                    <small>Double authentification · 2 sur 3</small>
                    <h1>Associez votre téléphone</h1>
                    <p>Dans votre application d’authentification, par exemple Google Authenticator ou Microsoft Authenticator, ajoutez un compte et scannez ce QR code.</p>
                    <div class="qr">{!! $qr !!}</div>
                    <details>
                        <summary>Sur un seul téléphone ? Afficher la clé</summary>
                        <p>Choisissez la saisie manuelle dans l’application. Nommez le compte « Prokejem » et utilisez une clé basée sur l’heure.</p>
                        <code>{{ $key }}</code>
                    </details>
                    <p class="note">Gardez cette clé et le QR code privés. Ne les envoyez à personne.</p>
                @else
                    <small>Connexion administrateur</small>
                    <h1>Vérifiez votre identité</h1>
                    @if($smart)
                        <p>Appareil non reconnu ou connexion inhabituelle. Confirmez votre identité pour continuer.</p>
                    @endif
                    @if($offerKey)
                        <label class="check"><input type="checkbox" name="trust" value="1" form="principal-code">Reconnaître cet appareil personnel pendant 30 jours</label>
                        @include('principal.key-button', ['purpose' => 'second'])
                        <p class="note">Vous pouvez aussi utiliser le code de votre application.</p>
                    @else
                        <p>Ouvrez votre application d’authentification et saisissez le code à six chiffres de Prokejem.</p>
                    @endif
                @endif
                <form id="principal-code" method="post" action="{{ route('principal.verify') }}">@csrf
                    <label>Code de l’application
                        <input name="factor" type="text" autocomplete="one-time-code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required>
                    </label>
                    @unless($offerKey)
                        <label class="check"><input type="checkbox" name="trust" value="1">Reconnaître cet appareil personnel pendant 30 jours</label>
                    @endunless
                    <p class="note">{{ $smart ? 'Protection intelligente. Cochez cette case uniquement sur un appareil personnel pour éviter un code à chaque connexion habituelle.' : 'Le code reste obligatoire à chaque connexion.' }}</p>
                    <button>{{ $mode === 'setup' ? 'Activer la double authentification' : 'Me connecter' }}</button>
                </form>
                @if($mode === 'challenge')
                    <details>
                        <summary>Utiliser un code de secours</summary>
                        <form method="post" action="{{ route('principal.verify') }}">@csrf
                            <label>Code à usage unique<input type="text" name="factor" autocomplete="off" maxlength="32" required></label>
                            <button>Valider le code de secours</button>
                        </form>
                    </details>
                @endif
            @endif
            <form method="post" action="{{ route('principal.verify') }}">@csrf
                <button class="link" name="action" value="cancel">Annuler et revenir à la connexion</button>
            </form>
        </section>
        <footer>Cette vérification expire 15 minutes après le début de la connexion.</footer>
    @elseif($mode === 'codes')
        <section>
            <small>Double authentification active</small>
            <h1>Conservez vos codes de secours</h1>
            <p>Copiez-les maintenant dans un endroit sûr, séparé du téléphone. Vous ne pourrez plus les afficher. Chaque code permet une seule connexion si vous perdez l’accès à l’application.</p>
            <div class="codes">@foreach($codes as $code)<code>{{ $code }}</code>@endforeach</div>
            <p class="note">Ces codes remplacent tous les précédents. Ne les partagez jamais.</p>
            <a class="button" href="{{ route('admin.dashboard') }}">J’ai enregistré mes codes</a>
            <a class="center" href="{{ route('principal.devices') }}#cles">Ajouter mon empreinte ou une clé d’accès</a>
            <a class="center" href="{{ route('principal.devices') }}">Gérer mes appareils</a>
        </section>
    @elseif($mode === 'report')
        <section>
            <small>Alerte de sécurité</small>
            <h1>Vous ne reconnaissez pas cette activité ?</h1>
                <p>Confirmer ferme toutes les sessions d’administration, retire les appareils reconnus et les clés d’accès, puis impose un nouveau mot de passe. Si vous avez activé la double authentification, elle reste active.</p>
            <p>Si c’était vous, fermez simplement cette page.</p>
            <form method="post" action="{{ request()->getRequestUri() }}">@csrf
                <button class="red">Ce n’est pas moi, protéger mon compte</button>
            </form>
        </section>
    @elseif($mode === 'blocked')
        <section>
            <small>Compte protégé</small>
            <h1>Toutes les sessions sont fermées</h1>
            <p>Depuis un appareil sûr, vérifiez l’accès à votre boîte e-mail puis choisissez un nouveau mot de passe unique. Si la double authentification est active, préparez un code de l’application ou un code de secours.</p>
            <a class="button" href="{{ route('password.request') }}">Réinitialiser mon mot de passe</a>
        </section>
    @elseif($mode === 'devices')
        @include('principal.devices')
    @endif
</main>
</body>
</html>
