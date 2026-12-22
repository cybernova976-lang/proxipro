# Sauvegarde indépendante des documents professionnels

Le tableau de [facturation électronique](https://www.prokejem.fr/admin/facturation-electronique) distingue le contrôle de la base et la copie externe. Un déploiement ou une sonde ne prouve pas qu’un dossier est récupérable. Consigner séparément les résultats des exercices de restauration.

## Périmètre

- Pour les comptes ouverts, la copie comprend les PDF conservés des factures, avoirs et devis Pro et Outils. Elle conserve l’origine de chaque copie et son identifiant source.
- Les dossiers électroniques des membres comprennent l’original, le XML disponible, les métadonnées et le journal des preuves. Les essais, brouillons, justificatifs personnels déposés séparément et comptes fermés sont exclus. Un dossier fermé depuis le dernier passage peut encore figurer dans une ancienne sauvegarde.
- Ce mécanisme complète les sauvegardes PostgreSQL. Il permet de restituer des pièces. La remise en service du site, les comptes et les écritures de gestion exigent une reprise de la base. Il ne garantit aucune durée d’archivage probant.
- Aucun accès de téléchargement collectif dans l’administration. Seule l’exploitation habilitée a accès aux sauvegardes. Une erreur de sauvegarde n’arrête ni les téléchargements ni la facturation.

## Mise en service et exercice du 23 décembre 2026, heure de Paris

Sur la version `59c785c1`, le service web de production a écrit et relu une sonde chiffrée dans le compartiment privé européen. Une demande anonyme sur cette sonde n’a renvoyé aucun fichier. Les échéances renvoyées par R2 correspondent aux trois durées indiquées ci-dessous.

| Contrôle en production | Résultat |
|---|---|
| Sources avant transfert | 2 PDF conservés, aucun original électronique de membre, aucun manque ni échec |
| Premier passage manuel à 00 h 57 | 2 dossiers ajoutés et relus, 4 176 756 octets vérifiés |
| Second passage manuel à 00 h 58 | 2 dossiers relus, aucun fichier dupliqué, nouvel inventaire confirmé |
| Relecture depuis le poste de secours | 2 dossiers sur 2 vérifiés pour chaque inventaire, en 7,8 s puis 5,8 s, sans extraction sur disque |

Le planificateur était actif et la tâche quotidienne enregistrée à 04 h 30. Les deux passages ci-dessus ont été déclenchés manuellement. Pour confirmer le prochain passage automatique, contrôler que l’heure du dernier succès avance dans **Sauvegarde indépendante**. Un compteur « Fichiers ajoutés » à zéro est normal si les dossiers ont été vérifiés et sont inchangés.

Le poste a utilisé la copie de clé protégée par Windows et les accès R2 fournis par Railway. La vérification s’est faite directement sur R2, sans la base de production. Elle ne simule pas la perte simultanée de Railway et du poste. Avant un changement de machine ou de compte, vérifier la restitution de la clé depuis un coffre indépendant. La [protection Windows](https://learn.microsoft.com/fr-fr/windows/win32/api/dpapi/nf-dpapi-cryptprotectdata) est généralement liée au compte et au poste. En cas d’indisponibilité de Railway, un administrateur Cloudflare peut créer un accès R2 en lecture seule. Cet accès ne remplace jamais la clé de déchiffrement des générations conservées.

## Préparer la destination

1. Dans le compte Cloudflare de Prokejem, créer un **nouveau** espace R2 Standard de [juridiction Union européenne](https://developers.cloudflare.com/r2/buckets/data-location/). Un simple indice de localisation européenne ne convient pas. Laisser [l’accès public](https://developers.cloudflare.com/r2/buckets/public-buckets/) désactivé. Vérifier l’absence de domaine public, de liaison Worker et d’accès anonyme. Ne jamais utiliser le stockage des annonces.
2. Configurer les [règles d’expiration](https://developers.cloudflare.com/r2/buckets/object-lifecycles/) par préfixe avant activation. La proposition ci-dessous limite les copies anciennes. Les durées s’appliquent à l’âge des objets et l’expiration peut être asynchrone. Contrôler les règles et les échéances dans Cloudflare. Les identifiants d’accès aux objets ne peuvent pas valider ces réglages.
3. Créer un [jeton R2 de lecture et écriture d’objets](https://developers.cloudflare.com/r2/api/tokens/) limité au seul espace de secours. Conserver un moyen indépendant d’obtenir un accès en lecture seule lors d’un incident. Évaluer un [verrouillage temporaire](https://developers.cloudflare.com/r2/buckets/bucket-locks/) des générations après validation de la politique de suppression. Le jeton de l’application ne doit pas administrer l’espace.
4. Générer hors du serveur une **nouvelle clé aléatoire de 32 octets en base64** avec un générateur sécurisé. La déposer dans un coffre d’entreprise distinct de Railway et du stockage R2. Vérifier la restitution depuis ce coffre. Ne jamais réutiliser APP_KEY, partager une clé dans le chat, l’ajouter à Git ou la passer dans un argument de commande. En cas de rotation, conserver l’ancienne clé tant que ses générations sont nécessaires.
5. Sur le service web de production, renseigner dans les variables protégées de Railway `PRO_BACKUP_R2_ACCOUNT` (identifiant du compte), `PRO_BACKUP_R2_BUCKET` (nom du nouvel espace), `PRO_BACKUP_R2_ACCESS`, `PRO_BACKUP_R2_SECRET` et `PRO_BACKUP_KEY` (base64 sans préfixe). Garder `PRO_BACKUP_ENABLED=false`. Ne modifier aucune des variables AWS de l’application.
6. Après redéploiement, lancer `php artisan documents:backup --probe`. La sonde écrit et relit un objet chiffré aléatoire. Vérifier la destination, sa juridiction, ses règles et ses droits. En cas d’échec, laisser la copie automatique inactive.
7. Une fois les réglages et les durées confirmés, activer `PRO_BACKUP_ENABLED=true`, redéployer puis exécuter `php artisan documents:check` et `php artisan documents:backup`. Comparer les totaux avec les sources éligibles, relire la date en administration et tester immédiatement la récupération indépendante. Un nouvel espace, un nouvel identifiant ou une nouvelle clé exigent un nouveau contrôle.

| Préfixe | Expiration prévue | Contenu |
|---|---:|---|
| `v1/sondes/` | 2 jours | Essais d’accès sans données client |
| `v1/inventaires/` | 28 jours | Inventaires quotidiens chiffrés |
| `v1/documents/` | 62 jours | Fichiers chiffrés par mois UTC |

À 04 h 30 (Paris), la commande relit chaque copie éligible. Un même document inchangé n’est écrit qu’une fois par mois. Chaque changement du journal produit une nouvelle version. Un inventaire peut donc référencer un objet créé près de 31 jours plus tôt. Les 62 jours laissent une marge au-delà des 28 jours d’inventaires. Ne pas raccourcir la durée des objets sans revoir celle des inventaires.

Les noms des objets masquent les identifiants métier. Le chiffrement authentifié AES-256-GCM et la vérification des empreintes protègent la relecture. La création conditionnelle empêche la commande d’écraser un objet. L’application n’a pas de routine de suppression à distance. Le stockage n’est pas réputé inviolable. Une compromission simultanée de la clé et de l’accès au stockage reste un risque.

## Exercice sur un poste isolé

### Contrôle direct en mémoire

Depuis un poste habilité indépendant de Railway, le mode `--r2` vérifie l’inventaire et chacun des dossiers dans le stockage européen. Cette opération lit les objets, les déchiffre en mémoire et contrôle les empreintes des fichiers. Elle ne crée aucun répertoire d’extraction. Utiliser un accès limité à la lecture quand il est disponible.

Exécuter `php scripts/recover-professional-documents.php --r2 v1/inventaires/NOM.pkj` avec le chemin exact de l’inventaire choisi. Le coffre doit alimenter l’entrée standard sur deux lignes, d’abord la clé en base64, puis un objet JSON avec les champs `account`, `bucket`, `access` et `secret`. Ne pas saisir ces valeurs dans le terminal ou les écrire dans un fichier de configuration local. Seul un code de sortie nul confirme la lecture de tout le lot. Comparer le nombre de dossiers au dernier relevé. Un exercice hors connexion reste utile pour valider la restitution des pièces sur un support séparé.

### Restitution depuis une copie téléchargée

1. Utiliser un poste autorisé et un volume chiffré, hors répertoire web, Git ou synchronisé. Récupérer le code de la version et les dépendances Composer verrouillées. Le script charge seulement l’autoloader. Ni le fichier .env ni l’accès à une base ou à Railway ne sont nécessaires.
2. Depuis le stockage indépendant, télécharger l’inventaire choisi et les objets de son mois UTC en conservant l’arborescence `v1/inventaires/<nom>.pkj` et `v1/documents/AAAA-MM/*.pkj`. Utiliser un accès en lecture seule. La date UTC figure au début du nom de l’inventaire.
3. Vérifier d’abord en mémoire. Dans l’exemple, `lire-cle-du-coffre` représente la commande sécurisée de lecture du coffre choisi. Ne jamais écrire la valeur réelle dans le terminal. Pour extraire les pièces en clair, fournir un répertoire neuf et privé en dernier argument, uniquement lors d’une reprise ou d’un exercice autorisé.

```sh
lire-cle-du-coffre | php scripts/recover-professional-documents.php v1/inventaires/<nom>.pkj
lire-cle-du-coffre | php scripts/recover-professional-documents.php v1/inventaires/<nom>.pkj reprise-neuve
```

4. Un code de sortie nul confirme l’intégralité du lot choisi. Vérifier le nombre de dossiers et les empreintes des originaux avec une référence conservée séparément. Chaque dossier porte l’identifiant du titulaire, le type et l’identifiant interne. Son fichier `dossier.json` détaille la source et les empreintes. L’inventaire d’extraction est écrit en dernier. Ne jamais exploiter une extraction interrompue.
5. Pour une reprise, rapprocher les titulaires et les suppressions intervenues depuis la copie avant toute restitution. Ne jamais réactiver automatiquement des comptes, réémettre des factures ou renvoyer des données à SUPER PDP. Protéger puis retirer les fichiers d’exercice selon la politique interne. Journaliser la date, la durée, la version, les totaux et le résultat sans contenu métier.
6. Refaire l’exercice à chaque rotation de clé et périodiquement. Si un contrôle échoue, préserver la génération précédente et examiner les accès, les règles de rétention, les sources et les journaux. En cas de fichier corrompu, tester un inventaire antérieur, au besoin du mois précédent. Un inventaire sans documents, une copie manquante ou un accès refusé ne valident jamais un nouveau passage.

## Suivi et budget

Surveiller l’ancienneté du dernier succès (alerte à 36 heures), le volume vérifié, les écritures, l’espace réellement occupé et le temps de relecture. Une lecture complète quotidienne consomme des opérations et du trafic sortant de l’hébergeur pour les nouveaux fichiers. Les générations précédentes et les changements de journaux augmentent l’espace facturé. Utiliser les [tarifs du compte R2 Standard](https://developers.cloudflare.com/r2/pricing/) et les mesures de facturation des deux fournisseurs avant de revoir les hypothèses du simulateur. Le volume affiché est celui des dossiers relus lors d’un passage, sans les inventaires et générations antérieures.

Références complémentaires du responsable de traitement · [sauvegardes et tests de restauration](https://www.cnil.fr/fr/securite-sauvegarder) et [durées de conservation](https://www.cnil.fr/fr/passer-laction/les-durees-de-conservation-des-donnees).
