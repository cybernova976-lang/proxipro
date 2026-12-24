# Espace indépendant de vérification

Ce parcours concerne une entreprise individuelle française active ayant pour seul profil existant un administrateur actif. Le titulaire garde son compte initial. Le nouveau compte professionnel privé est créé après vérification de l’adresse et acceptation des conditions, avec un mot de passe distinct et sans droit administratif.

## Préparation par l’opérateur

1. Vérifier le SIRET et l’accord du titulaire sur l’adresse privée. Dans Administration → Facturation électronique → Préparer un autre pilote, vérifier le résultat du rapprochement avec l’Annuaire des entreprises.
2. Sur le service web, exécuter `php artisan einvoices:verification-space <SIRET>`. Une réservation ne donne pas accès à SUPER PDP. Conserver la référence `verify-space:<UUID>` dans le périmètre privé du service.
3. Relire la sélection du service web. Ajouter cette référence à `SUPERPDP_OAUTH_PILOT_IDS` en préservant les entrées existantes et les cinq interrupteurs. Contrôler le déploiement et la sélection effective. Ne jamais ajouter le compte administrateur.
4. Exécuter `php artisan einvoices:verification-space <SIRET> --invite=<adresse>`. Le code est envoyé par la messagerie de l’application. Ne pas le demander ni l’inscrire dans un ticket. Un renouvellement explicite avec `--resend` remplace le code et conserve l’adresse initiale.
5. Le titulaire active son espace dans une fenêtre privée, confirme son régime et choisit ses identifiants. Le code expire en 24 heures et se bloque après cinq erreurs. Une session déjà connectée ne peut pas activer un autre compte.

## Contrôle des deux entreprises

Le titulaire doit contrôler le SIREN, les droits et les conditions du fournisseur avant toute autorisation. SUPER PDP peut proposer des droits plus étendus que ceux utilisables dans Prokejem. L’inscription d’une adresse de réception, les échanges et la souscription d’un contrat demandent des décisions séparées.

Le diagnostic privé relit les états connus. Il compare séparément les comptes, les SIREN et les identifiants d’entreprise SUPER PDP. La confirmation nécessite les deux liaisons vérifiées. Les originaux et les déclarations restent hors de ce contrôle.

La sélection par réservation reste limitée à la vérification même si une sélection numérique est ajoutée par erreur. Retirer la référence du service pour suspendre son accès local. Une révocation de l’autorisation chez le partenaire est une opération distincte.
