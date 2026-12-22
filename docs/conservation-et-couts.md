# Conserver et récupérer les documents professionnels

## Ce que récupère le membre

Dans [Mes archives professionnelles](https://www.prokejem.fr/pro/facturation-electronique/archives), les téléchargements restent accessibles après la fin de l’essai ou de l’abonnement tant que le compte reste ouvert.

- Les lots électroniques contiennent le fichier d’origine, le XML disponible et le journal. Les essais sont exclus. Un PDF généré après coup ne remplace jamais l’original électronique.
- Un autre export contient les copies des factures, avoirs et devis émis ainsi que les documents débloqués de Prokejem Outils liés au compte. La première copie enregistrée reste figée. L’inventaire indique si elle provient de la préparation d’un téléchargement, d’une pièce jointe ou d’une reconstitution. Ce dernier cas ne prouve pas l’aspect exact d’un document antérieur. Un même numéro peut figurer dans Outils et dans le registre Pro.
- Les justificatifs déposés dans « Mes documents » se téléchargent séparément. Les nouveaux fichiers sont chiffrés en base. Les anciens chemins éventuels exigent un contrôle de leurs droits de stockage avant toute migration.
- Chaque lot de cinq dossiers au maximum est rouvert et comparé à son inventaire avant téléchargement. Les ZIP remis au titulaire sont en clair. Les stocker sur un support protégé et contrôler les empreintes avec un inventaire de référence conservé séparément.

## Clôture et responsabilité

La résiliation préserve le compte. La fermeture volontaire avec des documents exige une confirmation supplémentaire avant l’arrêt des abonnements. Les copies privées, les justificatifs déposés et les enregistrements de devis et factures Pro sont effacés à la fermeture. L’accès aux autres dossiers prend fin. Des données liées à un compte désactivé peuvent subsister jusqu’à la purge définitive, notamment les originaux électroniques et les documents Outils. Une réinscription n’en hérite pas. La purge en masse ignore les comptes qui portent encore des documents. L’administration doit vérifier la nécessité de conservation et les demandes d’effacement avant une purge individuelle.

Avant ouverture commerciale, fixer avec le responsable de traitement les durées par finalité, le délai de sortie, les modalités de restitution et de suppression, y compris dans les sauvegardes. Réexaminer les dossiers sans titulaire actif. Tenir compte des [recommandations de la CNIL](https://www.cnil.fr/fr/passer-laction/les-durees-de-conservation-des-donnees). Pour les entreprises commerciales, la [durée des pièces comptables](https://entreprendre.service-public.gouv.fr/vosdroits/F10029) est de dix ans à compter de la clôture de l’exercice. La durée varie pour les autres pièces. Le titulaire garde une copie indépendante. Prokejem ne promet ni archivage probant ni conservation garantie pendant dix ans.

## Sauvegardes PostgreSQL en production

Le 23 décembre 2026 à 01 h 07 (UTC+3), Railway a enregistré une sauvegarde manuelle du volume PostgreSQL de production, nommée `Prokejem-archives-2026-12-23`. Les trois calendriers suivants ont été activés et relus dans Railway.

| Fréquence | Conservation de chaque copie |
|---|---|
| Quotidienne | 6 jours |
| Hebdomadaire | 27 jours |
| Mensuelle | 89 jours |

Dans Railway, ouvrir l’environnement de production, le service Postgres puis l’onglet **Backups**. Vérifier la date de la dernière copie **automatique** et la présence des trois calendriers. Si la dernière copie quotidienne a plus de 36 heures, examiner les erreurs du volume et la capacité disponible. Une copie manuelle récente peut masquer une interruption des sauvegardes automatiques.

Les [sauvegardes Railway](https://docs.railway.com/volumes/backups) dépendent du volume d’origine. Sa suppression efface également ses sauvegardes. Avant tout retrait du volume, vérifier une copie indépendante, la disponibilité des clés de déchiffrement séparées et la possibilité de restaurer les documents. Le contrôle nocturne de l’application vérifie les fichiers actifs et ne teste pas ces sauvegardes.

## Copie de secours hors de Railway

Le [guide de reprise](secours-documents.md) décrit le stockage privé européen, le contrôle d’intégrité et la récupération sans PostgreSQL. La fonction est inactive tant que les accès séparés manquent. Dans l’administration, distinguer la lecture de la base, la dernière copie externe relue et l’exercice de restauration sur un poste isolé.

## Contrôles et restauration

1. Chaque heure à la minute 12, `php artisan documents:preserve` complète les copies absentes, par défaut jusqu’à vingt documents par catégorie. La commande ne délivre aucun nouveau numéro et ne contacte ni les clients ni SUPER PDP.
2. Chaque jour à 03 h 45, heure de Paris, `php artisan documents:check` relit les contenus chiffrés, vérifie les empreintes et la preuve d’origine puis enregistre des totaux. Consulter [Facturation électronique](https://www.prokejem.fr/admin/facturation-electronique). Une absence de résultat depuis plus de 36 heures invite à vérifier le planificateur. Les erreurs sont repérables en interne par type et identifiant.
3. En cas d’écart, suspendre les purges, conserver les éléments en cause et rechercher une version saine. Ne pas écraser un original avec un PDF régénéré. Sauvegarder les données et le matériel de déchiffrement séparément, en conservant les versions de clés nécessaires. Surveiller la capacité avant d’augmenter le nombre de pilotes.
4. Le test `ProfessionalArchiveTest` recharge des lignes chiffrées fictives dans une seconde base SQLite, vérifie l’échec avec une mauvaise clé, puis compare le PDF, le XML et la preuve récupérés. Il ne valide pas les sauvegardes PostgreSQL de production.
5. Pour l’exercice d’exploitation, restaurer une [sauvegarde Railway](https://docs.railway.com/volumes/backups) vers un nouveau service isolé, jamais au-dessus de la base active. Utiliser un processus sans planificateur, files de travaux, courriel, paiement ni connexion partenaire. Avant tout rattrapage, contrôler les pièces, comparer un échantillon à des inventaires indépendants et vérifier les accès. Consigner le point de reprise, le temps nécessaire et les écarts. Ne pas conserver une copie d’exercice au-delà de son usage.

## Décision commerciale proposée

Conserver la lecture et l’export hors abonnement. Inclure l’usage courant dans Premium lors du pilote et observer les volumes avant de proposer une option pour les gros utilisateurs. Ne débiter aucun dépassement automatique. Le [simulateur principal](https://www.prokejem.fr/admin/facturation-electronique/economie) ne modifie aucun droit.

Comparer les formules à usage égal. Les montants HT supposent que le prix encaissé inclut la TVA renseignée. Les [frais Stripe](https://stripe.com/fr/pricing) sont répartis sur la durée du paiement. Le scénario prudent utilise le premier prix unitaire de [SUPER PDP](https://www.superpdp.tech/tarifs/) sans remise. Confirmer le périmètre des flux facturables, les contrôles d’identité, la mutualisation, le minimum annuel, les rejets et la conservation contractuelle.

Le calcul provisionne à la création le coût estimé de deux copies sur 132 mois, avec une marge de douze mois pour la clôture. C’est une hypothèse budgétaire. Le prix du stockage est à adapter au coût réel des supports, aux sauvegardes incrémentales et à la devise. Mesurer la taille chiffrée, les frais des autres services Premium, les essais, les impayés, le temps d’assistance et le coût de sortie. Comparer les résultats aux relevés de facturation avant de publier une limite ou un nouveau tarif.
