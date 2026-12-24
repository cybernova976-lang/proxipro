<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Activation privée · Prokejem</title>
    <style>
        *{box-sizing:border-box}body{margin:0;color:#142141;background:#f4f6fd;font:16px/1.48 system-ui,sans-serif}
        main{max-width:970px;padding:48px 24px;margin:auto}header{font-weight:750;font-size:21px;margin-bottom:24px;letter-spacing:-.6px}
        header span{font-size:14px;letter-spacing:0;border-left:1px solid #ccd3e8;margin-left:10px;padding-left:14px;font-weight:550;color:#556786}
        article{display:grid;grid-template-columns:4fr 5fr;overflow:hidden;border:1px solid #dfe4f4;border-radius:22px;background:white;box-shadow:0 15px 50px #1739860b}
        aside,section{padding:34px}aside{background:linear-gradient(145deg,#172e69,#3332a4);color:white}
        h1{font-size:clamp(26px,3vw,34px);line-height:1.16;letter-spacing:-1px;margin:18px 0}
        h2{margin:0 0 6px;font-size:22px;letter-spacing:-.5px}p{margin:0 0 18px;font-size:15px;color:#516480}
        aside p{color:#e2e8ff}aside small{font-weight:600;color:#dfeafa}address{background:#ffffff14;border:1px solid #ffffff36;
            border-radius:14px;font-style:normal;padding:16px;font-size:14px;display:grid;gap:4px;margin:22px 0;overflow-wrap:anywhere}
        address strong{font-size:18px}form{display:grid;gap:15px}label{font-size:14px;font-weight:600;display:grid;gap:5px;min-width:0}
        input,button,select{font:inherit;font-size:16px;padding:11px 12px;border:1px solid #b6c3e2;border-radius:10px;width:100%;min-width:0;color:inherit}
        select{background:white;max-width:100%}section,aside,form{min-width:0}
        input:focus-visible,button:focus-visible{outline:3px solid #8997ff;outline-offset:2px}
        input[name=code]{letter-spacing:.24em;font-variant-numeric:tabular-nums}label small{font-weight:400;color:#526682;font-size:13px}
        .check{display:flex;align-items:flex-start;font-weight:400;gap:10px}.check input{width:18px;height:18px;flex-shrink:0;margin:2px 0;accent-color:#4436cf}
        a{color:#3931bb}button{background:#463bd3;color:white;cursor:pointer;border:none;font-weight:650;min-height:48px}
        button:hover{background:#372dbb}.notice{background:#fff1ea;color:#8d361a;padding:12px;border-radius:10px}
        @media(max-width:720px){main{padding:15px 12px}article{display:block}header{margin:0 0 14px 6px}aside,section{padding:20px}
            h1{margin:8px 0}aside p{margin:0;font-size:14px}address{margin:12px 0;padding:12px}aside small{font-size:12px}}
    </style>
</head>
<body>
<main>
    <header>Prokejem <span>Espace professionnel</span></header>
    <article>
        <aside>
            <small>INVITATION PRIVÉE</small>
            <h1>Activez votre espace professionnel</h1>
            <p>Un accès indépendant pour gérer les factures de votre entreprise. Vos autres comptes restent séparés.</p>
            @if($reservation)
            <address>
                <strong>Entreprise individuelle</strong>
                <span>Vérifiez le nom et le SIRET sur votre invitation avant de continuer.</span>
                <span>Accès privé · Vérification seule</span>
            </address>
            <p>Aucun droit administrateur. Les envois, la réception et les déclarations restent fermés.</p>
            @else
            <address>
                <strong>{{ config('legal.entity_name') }}</strong>
                <span>SIRET {{ config('legal.siret') }}</span>
                <span>{{ config('legal.address') }}</span>
            </address>
            <p>Vous déciderez ensuite de la connexion à SUPER PDP. Aucune facture ne part à l’activation.</p>
            @endif
        </aside>
        <section>
            @auth
                <h2>Une session est déjà ouverte</h2>
                <p>Gardez cette fenêtre ouverte si vous le souhaitez. Ouvrez le lien de l’invitation dans une fenêtre de navigation privée pour créer votre nouvel accès.</p>
                <p>Le compte connecté ici reste inchangé.</p>
            @else
                <h2>Créer mon accès</h2>
                <p>Votre code est valable 24 heures. Ne le communiquez à personne.</p>
                @if($errors->any())<p class="notice" role="alert">{{ $errors->first() }}</p>@endif
                <form method="post" action="{{ $reservation ? route('auth.pilot.activate', $reservation) : route('auth.publisher.activate') }}">
                    @csrf
                    <label>Adresse e-mail invitée<input type="email" name="email" required autocomplete="username" maxlength="254"></label>
                    <label>Code reçu par e-mail<input name="code" inputmode="numeric" pattern="[0-9]{8}" maxlength="8" autocomplete="one-time-code" required></label>
                    @if($reservation)
                        <label>Régime de votre entreprise
                            <select name="status" required>
                                <option value="">Choisir mon régime</option>
                                <option value="micro">Micro-entrepreneur</option>
                                <option value="ei">Entreprise individuelle hors micro</option>
                            </select>
                            <small>Votre avis Sirene seul ne permet pas de confirmer le régime micro.</small>
                        </label>
                    @endif
                    <label>Nouveau mot de passe<input type="password" name="password" autocomplete="new-password" minlength="12" maxlength="40" required>
                        <small>12 à 40 caractères avec des lettres et des chiffres.</small></label>
                    <label>Confirmez votre mot de passe<input type="password" name="password_confirmation" autocomplete="new-password" minlength="12" maxlength="40" required></label>
                    <label class="check"><input type="checkbox" name="terms" required><span>J’accepte les <a href="{{ route('legal.terms') }}" target="_blank" rel="noopener">conditions d’utilisation</a> de Prokejem.</span></label>
                    <label class="check"><input type="checkbox" name="pro_terms" required><span>Je certifie l’exactitude des informations de l’entreprise et j’accepte les <a href="{{ route('legal.pro-terms') }}" target="_blank" rel="noopener">conditions de l’Espace Pro</a>.</span></label>
                    <button>Activer mon espace privé →</button>
                </form>
            @endauth
        </section>
    </article>
</main>
</body>
</html>
