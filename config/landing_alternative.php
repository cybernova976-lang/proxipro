<?php

/*
|--------------------------------------------------------------------------
| Pages d'arrivée « alternative » (campagnes de publicité)
|--------------------------------------------------------------------------
|
| Deux pages : l'une pour qui cherche un prestataire, l'autre pour qui cherche
| des clients. Elles accueillent les visiteurs venus d'une annonce.
|
| Règles : aucun nom de concurrent, aucune comparaison, aucun chiffre, aucune
| promesse de résultat, de prix ou de délai. Chaque phrase décrit une règle de
| Prokejem déjà affichée sur l'accueil public.
|
| « cta » et « aside.route » sont [nom de route, paramètres].
|
*/

return [
    'client' => [
        'title' => 'Une alternative pour trouver un prestataire - Prokejem',
        'description' => 'Vous cherchez une autre plateforme de services ? Sur Prokejem, décrivez votre besoin gratuitement, comparez les propositions et choisissez votre prestataire.',
        'heading' => 'Une autre façon de trouver un prestataire',
        'intro' => 'Décrivez votre besoin gratuitement. Les prestataires intéressés vous répondent, vous comparez leurs propositions et vous choisissez.',
        'cta' => ['label' => 'Décrire mon besoin', 'route' => ['demand.create', []]],
        'aside' => ['text' => 'Vous proposez vos services ?', 'label' => 'Trouver des clients sur Prokejem', 'route' => ['landing.alternative.providers', []]],
        'pointsTitle' => 'Les mêmes règles pour tous',
        'points' => [
            ['icon' => 'fas fa-pen-to-square', 'title' => 'Publication gratuite', 'text' => 'L’inscription et la publication d’une demande sont gratuites.'],
            ['icon' => 'fas fa-lock', 'title' => 'Paiement retenu', 'text' => 'Payé en ligne, le prestataire ne reçoit l’argent qu’après votre confirmation.'],
            ['icon' => 'fas fa-user-shield', 'title' => 'Profil vérifié', 'text' => 'Le badge n’apparaît qu’après le contrôle d’une pièce d’identité.'],
            ['icon' => 'fas fa-star', 'title' => 'Avis de mission', 'text' => 'Publiés seulement après une commande terminée et payée.'],
        ],
        'steps' => null, // Celles des pages Services (config/service_pages.php).
        'showCategories' => true,
        'faq' => [
            ['q' => 'Est-ce gratuit de publier un besoin ?', 'a' => 'L’inscription et la publication d’une demande sont gratuites. Le prix de la prestation est convenu avec le prestataire ; les options payantes sont présentées avant achat.'],
            ['q' => 'Y a-t-il des prestataires dans ma ville ?', 'a' => 'Leur présence varie selon les lieux et les métiers. Consultez les pages Services pour voir les profils inscrits, et confirmez la zone d’intervention avec le prestataire.', 'link' => ['label' => 'Voir les services', 'route' => ['services.index', []]]],
            ['q' => 'Faut-il un compte pour commencer ?', 'a' => 'Les annonces et les profils publics se consultent sans compte, et vous pouvez préparer votre demande. L’inscription est nécessaire pour la publier et échanger dans la messagerie.'],
            ['q' => 'Que signifient les badges et les avis ?', 'a' => 'Le badge « Profil vérifié » indique un contrôle d’identité, pas une garantie de qualification. Les avis de mission sont liés à des commandes terminées et payées. Vérifiez les compétences et les assurances utiles à votre projet.'],
        ],
    ],

    'provider' => [
        'title' => 'Une alternative pour trouver des clients - Prokejem',
        'description' => 'Vous cherchez une autre plateforme pour proposer vos services ? Créez votre profil sur Prokejem, indiquez vos métiers et votre zone, et recevez les demandes qui vous correspondent.',
        'heading' => 'Une autre plateforme pour trouver des clients',
        'intro' => 'Créez votre profil, indiquez vos métiers et votre zone d’intervention : vous recevez les demandes qui vous correspondent.',
        'cta' => ['label' => 'Créer mon profil prestataire', 'route' => ['register', ['continue' => 'provider']]],
        'aside' => ['text' => 'Les tarifs sont présentés avant tout paiement.', 'label' => 'Voir les offres prestataires', 'route' => ['public.provider-offers', []]],
        'pointsTitle' => 'Ce que vous trouvez dans votre espace',
        'points' => [
            ['icon' => 'fas fa-bell', 'title' => 'Des demandes ciblées', 'text' => 'Selon vos métiers et votre zone d’intervention.'],
            ['icon' => 'fas fa-file-invoice', 'title' => 'Devis et factures intégrés', 'text' => 'Rédigés en ligne, remis au client en PDF.'],
            ['icon' => 'fas fa-credit-card', 'title' => 'Paiement en ligne', 'text' => 'Versé après la confirmation de votre client.'],
            ['icon' => 'fas fa-qrcode', 'title' => 'De quoi vous faire connaître', 'text' => 'Votre lien, votre QR code et une affichette à imprimer.'],
        ],
        'steps' => [
            ['title' => 'Créez votre profil', 'text' => 'L’inscription est gratuite. Indiquez vos métiers, votre zone d’intervention et vos réalisations.'],
            ['title' => 'Faites vérifier votre profil', 'text' => 'Le badge « Profil vérifié » s’obtient gratuitement, après l’examen de votre pièce d’identité.'],
            ['title' => 'Répondez aux demandes', 'text' => 'Envoyez votre proposition aux clients dont le besoin vous correspond.'],
        ],
        'showCategories' => false,
        'faq' => [
            ['q' => 'Combien coûte un profil prestataire ?', 'a' => 'L’inscription est gratuite. L’activation du profil prestataire demande le badge « Profil vérifié », obtenu gratuitement après l’examen de votre pièce d’identité. Les options de visibilité et les éventuels abonnements sont présentés avec leurs tarifs avant tout paiement.', 'link' => ['label' => 'Voir les offres prestataires', 'route' => ['public.provider-offers', []]]],
            ['q' => 'Qui peut proposer ses services ?', 'a' => 'Entreprises, indépendants et particuliers peuvent proposer leurs services selon leur statut. Chacun facture sa propre prestation et reste responsable des mentions de ses documents.', 'link' => ['label' => 'Règles de la marketplace', 'route' => ['legal.platform-rules', []]]],
            ['q' => 'Y a-t-il des demandes dans ma ville ?', 'a' => 'Leur nombre varie selon les lieux et les métiers. Votre profil reste visible des clients qui consultent les pages Services de votre métier.'],
            ['q' => 'Comment suis-je payé ?', 'a' => 'Lorsque le client paie en ligne, la somme est retenue puis vous est versée après sa confirmation.'],
        ],
    ],
];
