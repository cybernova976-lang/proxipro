<?php

return [
    // Displayed only after a successful first factor. Never include a device name,
    // a location, an address or lockout thresholds on the challenge page.
    'challenge' => [
        'unknown' => 'Ce navigateur n’est pas reconnu. Sa reconnaissance peut avoir expiré ou ses cookies avoir été effacés.',
        'untrusted' => 'La reconnaissance pendant 30 jours n’est pas active sur ce navigateur.',
        'expired' => 'Les 30 jours de reconnaissance de ce navigateur sont écoulés.',
        'browser' => 'Le navigateur ou le système utilisé a changé depuis la dernière connexion.',
        'browser_unknown' => 'Sur ce nouveau réseau, nous ne pouvons pas confirmer le navigateur ou le système utilisé.',
        'source' => 'Nous ne pouvons pas confirmer l’origine de cette connexion.',
        'country' => 'Le pays estimé a changé depuis la dernière connexion. Cela peut arriver avec un VPN.',
        'location' => 'Nous ne pouvons pas confirmer que la connexion vient du même pays.',
        'failures' => 'Des tentatives de connexion ou de vérification ont échoué récemment.',
        'always' => 'Votre réglage de sécurité impose une vérification à chaque connexion.',
        'other' => 'Confirmez votre identité pour continuer.',
    ],
    'activity' => [
        'unknown' => 'Vérification demandée sur un navigateur non reconnu',
        'untrusted' => 'Vérification demandée sans reconnaissance active',
        'expired' => 'Vérification après expiration des 30 jours',
        'browser' => 'Vérification après changement de navigateur ou de système',
        'browser_unknown' => 'Navigateur ou système non confirmé sur le nouveau réseau',
        'source' => 'Origine de connexion non confirmée',
        'country' => 'Changement de pays estimé',
        'location' => 'Pays de connexion non confirmé',
        'failures' => 'Vérification après des échecs récents',
        'always' => 'Vérification systématique activée',
        'setup' => 'Application d’authentification configurée',
        'recovery' => 'Code de secours utilisé, reconnaissance désactivée',
        'recognized' => 'Appareil reconnu sans vérification supplémentaire',
        'ip_changed' => 'Appareil reconnu malgré le changement d’adresse IP',
    ],
];
