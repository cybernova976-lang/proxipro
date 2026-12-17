{{--
    Visiteur non connecté : un seul bouton « S'identifier » dans l'en-tête, qui ouvre
    Connexion et Inscription. Utilisé par l'accueil public et par le gabarit principal.
    Styles : public/css/header-guest.css. Fermeture au clic ailleurs : public/js/guest-identify.js.
--}}
<details class="pk-ident" data-guest-auth>
    <summary class="pk-ident__toggle">S'identifier</summary>
    <div class="pk-ident__menu">
        <a href="{{ route('login', $toolAuthParams ?? []) }}" class="pk-ident__btn">Connexion</a>
        <a href="{{ route('register', $toolAuthParams ?? []) }}" class="pk-ident__btn pk-ident__btn--soft">Inscription</a>
    </div>
</details>
