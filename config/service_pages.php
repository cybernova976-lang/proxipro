<?php

/*
|--------------------------------------------------------------------------
| Textes des pages publiques « Services »
|--------------------------------------------------------------------------
|
| Un court texte par catégorie, et trois points à vérifier avant de choisir.
| Règles : des conseils factuels, aucun chiffre, aucune promesse de résultat,
| de prix ou de délai. Les clés sont les noms de catégories du catalogue.
|
*/

return [
    'steps' => [
        ['title' => 'Décrivez votre besoin', 'text' => 'Indiquez ce qu’il y a à faire, le lieu et la période souhaitée. Quelques photos aident à comprendre.'],
        ['title' => 'Recevez des propositions', 'text' => 'Les prestataires intéressés vous répondent avec leur proposition et leurs questions.'],
        ['title' => 'Comparez et choisissez', 'text' => 'Regardez le profil, le périmètre et le prix de chaque proposition avant de vous décider.'],
    ],

    'default' => [
        'intro' => 'Décrivez votre besoin, comparez les propositions et choisissez le prestataire qui vous convient.',
        'checks' => [
            'Décrivez précisément ce qui est attendu et ce qui ne l’est pas.',
            'Demandez ce que comprend le prix : déplacement, fournitures, délais.',
            'Consultez le profil du prestataire et ses réalisations avant de vous engager.',
        ],
    ],

    'categories' => [
        'Bricolage & Travaux' => [
            'intro' => 'Petits travaux, réparations et rénovation : plomberie, électricité, peinture, menuiserie ou montage de meubles. Décrivez ce qu’il y a à faire et les prestataires intéressés vous répondent.',
            'checks' => [
                'Précisez la pièce, les dimensions et l’état actuel, avec une ou deux photos.',
                'Demandez ce qui est compris : fournitures, déplacement, évacuation des déchets.',
                'Pour l’électricité, le gaz ou la toiture, vérifiez les qualifications et l’assurance du professionnel.',
            ],
        ],
        'Maçonnerie & Gros œuvre' => [
            'intro' => 'Dalle, mur, coffrage, ferraillage ou crépi : des travaux qui engagent la solidité d’un ouvrage. Décrivez le chantier et son accès pour recevoir des propositions comparables.',
            'checks' => [
                'Indiquez les surfaces, les volumes et l’accès au chantier pour les engins et les matériaux.',
                'Demandez qui fournit les matériaux et comment les gravats sont évacués.',
                'Vérifiez l’assurance du professionnel et les autorisations nécessaires à vos travaux.',
            ],
        ],
        'Jardinage & Extérieur' => [
            'intro' => 'Tonte, taille de haies, élagage, entretien régulier ou aménagement paysager. Indiquez la surface et la fréquence souhaitée pour recevoir des propositions adaptées.',
            'checks' => [
                'Précisez la surface, la hauteur des haies ou des arbres et l’accès au terrain.',
                'Demandez si l’évacuation des déchets verts est comprise.',
                'Indiquez si le matériel est fourni par vous ou par le prestataire.',
            ],
        ],
        'Nettoyage & Entretien' => [
            'intro' => 'Ménage régulier, repassage, nettoyage de fin de chantier ou remise en état d’un logement. Décrivez les pièces, la fréquence et vos attentes.',
            'checks' => [
                'Indiquez la surface, le nombre de pièces et la fréquence souhaitée.',
                'Précisez qui fournit les produits et le matériel.',
                'Listez les tâches attendues pour éviter tout malentendu sur le périmètre.',
            ],
        ],
        'Aide à domicile' => [
            'intro' => 'Garde d’enfants, accompagnement de personnes âgées, aide au quotidien ou soutien scolaire à la maison. La confiance compte : prenez le temps d’échanger avant de choisir.',
            'checks' => [
                'Décrivez les horaires, les tâches attendues et les besoins particuliers de la personne aidée.',
                'Demandez l’expérience et les diplômes ou agréments lorsque l’activité en exige.',
                'Organisez une première rencontre avant de confier une personne ou un domicile.',
            ],
        ],
        'Cours & Formation' => [
            'intro' => 'Soutien scolaire, langues, musique, sport ou formation professionnelle, à domicile ou à distance. Précisez le niveau et l’objectif pour trouver la bonne personne.',
            'checks' => [
                'Indiquez le niveau actuel, l’objectif visé et le rythme souhaité.',
                'Précisez si les cours ont lieu à domicile, chez l’enseignant ou à distance.',
                'Demandez comment la progression est suivie d’une séance à l’autre.',
            ],
        ],
        'Beauté & Bien-être' => [
            'intro' => 'Coiffure, soins esthétiques, massage ou maquillage, en salon ou à domicile. Décrivez la prestation souhaitée et l’occasion.',
            'checks' => [
                'Précisez la prestation, sa durée et le lieu : à domicile ou chez le prestataire.',
                'Signalez vos allergies ou contre-indications avant la séance.',
                'Demandez quels produits et quel matériel sont utilisés.',
            ],
        ],
        'Événements & Spectacles' => [
            'intro' => 'DJ, photographe, vidéaste, traiteur ou animateur pour un mariage, un anniversaire ou un événement professionnel. Donnez la date, le lieu et le nombre d’invités.',
            'checks' => [
                'Indiquez la date, les horaires, le lieu et le nombre de personnes attendues.',
                'Demandez ce qui est compris : matériel, déplacement, installation, livrables.',
                'Regardez des réalisations récentes et convenez des conditions en cas de report.',
            ],
        ],
        'Transport & Déménagement' => [
            'intro' => 'Déménagement, livraison, transport de meubles ou de colis. Décrivez les volumes, les adresses et les accès pour obtenir des propositions réalistes.',
            'checks' => [
                'Listez ce qui est à transporter : volume, objets lourds ou fragiles.',
                'Précisez les étages, la présence d’un ascenseur et les possibilités de stationnement.',
                'Demandez comment vos biens sont protégés et assurés pendant le transport.',
            ],
        ],
        'Informatique & Tech' => [
            'intro' => 'Dépannage d’ordinateur, réparation de téléphone, création de site web ou développement d’application. Décrivez le problème ou le projet le plus concrètement possible.',
            'checks' => [
                'Indiquez le matériel, le système utilisé et ce qui ne fonctionne plus.',
                'Sauvegardez vos données et ne communiquez vos mots de passe qu’en cas de nécessité.',
                'Pour un projet, demandez ce qui est livré, dans quel délai et qui en reste propriétaire.',
            ],
        ],
        'Artisanat & Création' => [
            'intro' => 'Couture, retouches, bijouterie, céramique, restauration d’objets ou création sur mesure. Montrez ce que vous avez en tête : une photo ou un croquis suffit souvent.',
            'checks' => [
                'Joignez une photo, des dimensions ou un modèle de ce que vous souhaitez.',
                'Précisez les matières et qui les fournit.',
                'Convenez d’une étape de validation avant la finition.',
            ],
        ],
        'Santé & Social' => [
            'intro' => 'Soins infirmiers, kinésithérapie, accompagnement psychologique ou social. Ces activités sont réglementées : vérifiez toujours le droit d’exercer du professionnel.',
            'checks' => [
                'Vérifiez l’inscription du professionnel à son ordre ou son numéro d’enregistrement.',
                'En cas d’urgence, contactez les services d’urgence : Prokejem n’est pas un service médical.',
                'Ne partagez vos informations de santé qu’avec le professionnel que vous avez choisi.',
            ],
        ],
        'Automobile & Mécanique' => [
            'intro' => 'Entretien, réparation mécanique, carrosserie ou diagnostic. Indiquez le modèle du véhicule et les symptômes constatés.',
            'checks' => [
                'Précisez la marque, le modèle, l’année et le kilométrage du véhicule.',
                'Demandez un détail des pièces et de la main-d’œuvre avant l’intervention.',
                'Convenez de ce qui est fait si une autre panne est découverte en cours de réparation.',
            ],
        ],
        'Immobilier & Architecture' => [
            'intro' => 'Agent immobilier, architecte, décorateur ou diagnostiqueur pour acheter, vendre, concevoir ou aménager un bien. Présentez votre projet et vos contraintes.',
            'checks' => [
                'Décrivez le bien, sa surface, sa localisation et l’objectif de votre projet.',
                'Vérifiez la carte professionnelle ou l’inscription à l’ordre lorsque le métier l’exige.',
                'Demandez comment la mission est rémunérée et ce qu’elle comprend exactement.',
            ],
        ],
        'Services juridiques & Administratifs' => [
            'intro' => 'Avocat, notaire, expert-comptable ou aide aux démarches administratives. Plusieurs de ces métiers sont réglementés : assurez-vous de vous adresser au bon professionnel.',
            'checks' => [
                'Exposez votre situation sans transmettre de documents sensibles avant d’avoir choisi.',
                'Vérifiez l’inscription du professionnel à son ordre lorsque l’activité est réglementée.',
                'Demandez une convention d’honoraires ou un devis avant le début de la mission.',
            ],
        ],
        'Agriculture & Élevage' => [
            'intro' => 'Travaux agricoles, maraîchage, élevage, apiculture ou soins aux animaux d’exploitation. Décrivez les surfaces, les cultures ou le cheptel concernés.',
            'checks' => [
                'Indiquez les surfaces, la période et le matériel disponible sur place.',
                'Précisez qui fournit les intrants, les outils et le transport.',
                'Vérifiez les autorisations et certifications nécessaires à l’intervention.',
            ],
        ],
        'Restauration & Alimentation' => [
            'intro' => 'Chef à domicile, traiteur, pâtissier ou préparation de repas pour un événement ou le quotidien. Indiquez le nombre de convives et vos contraintes alimentaires.',
            'checks' => [
                'Précisez le nombre de personnes, la date et le type de repas souhaité.',
                'Signalez les allergies et les régimes alimentaires dès votre demande.',
                'Demandez ce qui est compris : courses, service, vaisselle, livraison.',
            ],
        ],
        'Sports & Fitness' => [
            'intro' => 'Coaching personnel, yoga, natation, arts martiaux ou préparation physique, seul ou en groupe. Indiquez votre niveau et votre objectif.',
            'checks' => [
                'Décrivez votre niveau, votre objectif et vos éventuelles limites physiques.',
                'Précisez le lieu des séances et le matériel nécessaire.',
                'Demandez les diplômes ou la carte professionnelle de l’éducateur sportif.',
            ],
        ],
        'Commerce & Marchandises' => [
            'intro' => 'Commerces de proximité et vendeurs : alimentation, prêt-à-porter, quincaillerie ou fournitures. Décrivez ce que vous recherchez et la quantité souhaitée.',
            'checks' => [
                'Précisez le produit, la quantité et l’état attendu.',
                'Demandez les conditions de retrait, de livraison et de retour.',
                'Vérifiez le prix total avant de vous engager.',
            ],
        ],
    ],
];
