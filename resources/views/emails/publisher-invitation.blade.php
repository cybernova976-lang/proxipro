<!doctype html>
<html lang="fr"><body style="font:16px/1.6 Arial,sans-serif;color:#142044">
<div style="max-width:510px;margin:auto;padding:20px">
    <strong style="color:#4137bc">Prokejem · Espace professionnel</strong>
    <h1 style="font-size:23px">Votre espace privé {{ $company }} est prêt à être activé</h1>
    @if($reservation)
        <p>Entreprise individuelle · SIRET {{ $siret }}. Vérifiez cet établissement avant d’activer l’espace. Votre adresse de connexion sera celle qui reçoit ce message.</p>
        <p>Ce compte est indépendant de l’administration de Prokejem. Le pilote reste en vérification seule. Aucune inscription dans l’annuaire ni aucun échange de facture ne sont autorisés dans Prokejem.</p>
    @endif
    <p>Dans une fenêtre privée, ouvrez la page d’activation. Entrez l’adresse qui a reçu cette invitation, puis ce code à usage unique.</p>
    <p style="font:bold 28px monospace;letter-spacing:4px;padding:12px;background:#eef2ff;text-align:center">{{ $code }}</p>
    <p><a style="display:inline-block;background:#4235c8;color:white;border-radius:10px;padding:12px 20px;text-decoration:none" href="{{ $reservation ? route('auth.pilot.show', $reservation) : route('auth.publisher.show') }}">Activer mon espace professionnel</a></p>
    <p>Ce code expire dans 24 heures. Gardez-le pour vous. Vous choisirez un nouveau mot de passe, indépendant de vos autres comptes.</p>
    <p>La connexion à SUPER PDP se fait ensuite sur votre accord. Cette invitation ne transmet aucune facture et ne change aucune adresse de réception.</p>
    <small>Si vous n’avez pas demandé cet espace, ignorez ce message.</small>
</div>
</body></html>
