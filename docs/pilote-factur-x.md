# Pilote Factur-X et SUPER PDP

Le point d’entrée est [Facturation électronique](https://www.prokejem.fr/pro/facturation-electronique) dans **Espace Pro → Factures**. L’accès exige une session Prokejem. Les copies préparées depuis les documents émis restent dans l’espace de leur propriétaire. Seuls les scénarios fictifs peuvent être transmis au bac à sable. L’accès délégué des entreprises est distinct et désactivé par défaut.

## Vérifier l’application de l’éditeur en production

Configurer uniquement les deux variables privées `SUPERPDP_OAUTH_CLIENT_ID` et `SUPERPDP_OAUTH_CLIENT_SECRET` sur le service web. Garder la liste des pilotes vide et les flux désactivés pour ce premier contrôle. Après déploiement, exécuter `php artisan einvoices:check-production` ou choisir **Vérifier la connexion** dans **Administration → Facturation électronique** avec le compte administrateur principal.

Le contrôle utilise `client_credentials` pour identifier l’éditeur via `GET /v1.beta/companies/me`. Il vérifie l’environnement de production et le SIREN des mentions légales. Il n’interroge ni les factures ni l’annuaire. Le jeton reste en mémoire pendant la requête. Seule la date du succès est conservée pendant 24 heures dans le cache partagé, pour cette configuration. Une nouvelle vérification infructueuse retire le résultat précédent.

Ce contrôle ne vaut pas autorisation d’un client. Pour passer au pilote, confirmer que le compte professionnel sélectionné porte le SIRET de l’entreprise volontaire. Un profil de test ou un compte administrateur ne convient pas à lui seul. Vérifier séparément le retour OAuth et les mandats avant d’ouvrir les flux.

## Connexion d’une entreprise et contrôle du dépôt

L’écran [Mon entreprise et SUPER PDP](https://www.prokejem.fr/pro/facturation-electronique/entreprise) permet de vérifier le profil, de consulter les contrôles du partenaire et de retirer une autorisation, y compris en lecture seule. La version sans accès partenaire propose la préparation locale et les essais fictifs. Aucune inscription et aucun envoi ne se déclenchent à la consultation.

Pour un pilote réel autorisé, vérifier les conditions commerciales et l’entreprise volontaire avant de configurer une application OAuth dédiée au logiciel. Utiliser le flux [Authorization Code de SUPER PDP](https://www.superpdp.tech/documentation/4/#authorization-code), sans scope, avec cette URL de retour exacte pour le domaine principal.

`https://www.prokejem.fr/pro/facturation-electronique/entreprise/retour`

Cette URL est construite avec `APP_URL`. Vérifier le domaine HTTPS canonique, les sessions de navigateur et l’absence de paramètres de retour dans les journaux. Les secrets restent dans les variables privées du service web. Ne jamais réutiliser les identifiants du bac à sable.

| Paramètre | Fonction |
| --- | --- |
| `SUPERPDP_OAUTH_CLIENT_ID` et `SUPERPDP_OAUTH_CLIENT_SECRET` | Application de production de l’éditeur. Leur présence seule ne donne aucun accès. |
| `SUPERPDP_OAUTH_PILOT_IDS` | Sélection individuelle séparée par des virgules. Liste vide par défaut. Voir les niveaux ci-dessous. |
| `SUPERPDP_OAUTH_SEND` | Laisser à `false` pendant la vérification des accès et de l’annuaire. Seule la valeur booléenne `true` autorise la validation du fichier puis son dépôt après confirmation individuelle. |
| `SUPERPDP_OAUTH_RECEIVE` | Ouvrir la réception des originaux aux entreprises vérifiées ayant demandé la réception. |
| `SUPERPDP_OAUTH_REPLY` | Autoriser les réponses individuelles aux factures fournisseurs éligibles, après vérification de la réception. |
| `SUPERPDP_OAUTH_AUTO_SYNC` | Proposer la relève périodique aux entreprises. Chaque utilisateur l’active ou la suspend dans son espace. |
| `SUPERPDP_OAUTH_REPORT` | Autoriser la remise manuelle des données de vente et d’encaissement éligibles. Un dépôt international exige également `SUPERPDP_OAUTH_SEND`. |

### Espace de l’éditeur et ouverture progressive

1. Réserver le siège déclaré dans les mentions légales avec `php artisan einvoices:publisher`. La réservation ne crée aucun accès de connexion. La commande refuse de reprendre un compte existant, même supprimé.
2. Après accord sur le destinataire, lancer `php artisan einvoices:publisher --invite=<adresse>`. Le code envoyé par e-mail expire après 24 h ou cinq erreurs. Le renouveler au besoin avec la même commande complétée par `--resend`. Le nouveau code invalide immédiatement le précédent. Ne jamais enregistrer le code ou le mot de passe dans un ticket.
3. Renseigner uniquement `publisher` dans la sélection du service web. Cette valeur exige le compte créé par l’invitation, son adresse vérifiée et le SIRET du siège. Un compte existant qui saisit le même SIRET ne peut pas obtenir cet accès. Le destinataire active l’espace en navigation privée et confirme lui-même les conditions. La connexion à SUPER PDP exige son autorisation séparée.
4. Le mode **Vérification seule** contrôle l’identité, l’entreprise et les adresses. Il bloque les appels métier, même si les fonctions sont ouvertes à d’autres. Pour un professionnel volontaire ultérieur, utiliser `verify:<id>`. Cette restriction reste prioritaire si le même identifiant numérique apparaît aussi dans la liste.
5. Pour permettre des échanges approuvés, remplacer l’entrée `verify:<id>` du professionnel par son numéro. Pour l’éditeur, conserver `publisher` et ajouter séparément le numéro de son nouveau compte. Chaque fonction reste fermée tant que son propre paramètre est désactivé. Ouvrir seulement les fonctions convenues. Une autorisation limitée à l’envoi ne suffit pas pour la relève. L’entreprise choisit elle-même la réception lors d’une nouvelle autorisation.
6. Après de vrais échanges, **Contrôler mes échanges** relit la dernière vente électronique nationale déposée et le dernier original fournisseur reçu. Le contrôle rapproche les fichiers, l’entreprise et les événements de la même facture. L’administration voit des résultats sans contenu pendant 24 h, la situation de sauvegarde et une estimation du volume mensuel d’après les événements locaux. Comparer les coûts au relevé du partenaire. Aucun résultat n’ouvre automatiquement un autre compte.

### Contrôles par entreprise

1. Renseigner le SIRET dans **Statut et conformité**. Ouvrir la connexion et autoriser l’entreprise chez SUPER PDP. En vérification seule, le choix de réception est masqué. L’option de réception permet ensuite de décider chez le partenaire. Prokejem ne remplace ni ne supprime de ligne dans l’annuaire.
2. Vérifier les deux statuts de la session, l’environnement, l’entreprise et le SIREN. Un contrôle en attente ou un refus empêche l’usage métier. Une seule entreprise vérifiée est reliée par compte et un SIREN vérifié ne peut être attribué à deux comptes. Les jetons chiffrés sont renouvelés sous verrou partagé. Le retrait révoque le jeton de renouvellement. En cas d’échec, l’accès local reste suspendu et le retrait peut être relancé.
3. Rapprocher les adresses de réception des lignes actives de l’annuaire national. Vérifier la désignation de la plateforme. Dans **Fournisseurs**, relever les factures, contrôler l’original, le fournisseur et le montant avant toute approbation ou tout refus motivé. La réponse ne donne aucun ordre de paiement.
4. Choisir une facture interentreprises française émise, préciser le territoire et le lieu d’imposition puis interroger l’annuaire. Les résultats d’affichage sont chiffrés et conservés cinq minutes. Une copie non déposée peut être remplacée avec une autre adresse active. L’ancienne copie conserve son original et son journal.
5. Vérifier le destinataire dans le dossier, examiner le montant et confirmer dans les dix minutes. Le serveur compare le XML à la facture émise, contrôle l’original, relit la session, l’entreprise et l’adresse puis demande le contrôle du format. Il enregistre l’intention avant l’unique demande de dépôt B2B. Le journal distingue le dépôt de la livraison.
6. Après un incident, utiliser **Rechercher le dépôt sans renvoyer**. La recherche porte sur la référence du dossier parmi les 1 000 derniers envois de l’entreprise. Sans résultat unique et cohérent, laisser le dossier bloqué et vérifier la référence avec le partenaire. Pour suspendre les nouveaux dépôts, remettre `SUPERPDP_OAUTH_SEND` à `false` et redéployer. Conserver l’accès au rapprochement et à la révocation.

Les tests de `tests/Feature/Pro/SuperPdpPartnerTest.php` simulent les réponses du [contrat API](https://api.superpdp.tech/openapi/superpdp.json). Ils couvrent l’isolation, l’expiration, la rotation, les refus, le changement de destinataire, les accès concurrents et les dépôts ambigus. Le parcours de production chez le partenaire et l’interopérabilité restent à valider avec des entreprises volontaires avant l’ouverture commerciale.

## Ouverture progressive et suivi

L’administrateur principal dispose du [suivi des accès et incidents](https://www.prokejem.fr/admin/facturation-electronique). Vérifier l’entreprise, l’accord du représentant et son identité chez le partenaire. Examiner les droits du contrat API et les coûts avant de créer l’application de production. Les indicateurs de configuration ne valident pas ces étapes. Garder les cinq fonctions désactivées tant que leur autorisation et leur contrôle sur le pilote ne sont pas acquis.

Après une première relève manuelle, vérifier le planificateur Laravel. La commande `php artisan einvoices:sync-partners` est programmée toutes les cinq minutes. Elle consulte jusqu’à trois originaux de 8 Mio chacun et cent événements par entreprise et par passage. Elle conserve les curseurs après chaque traitement réussi. Les échecs déclenchent un délai progressif de cinq minutes à deux heures et une notification dans Prokejem. Si un original bloque la suite, contrôler la source avec le partenaire avant de reprendre. La relève ne poste ni réponse fournisseur ni donnée fiscale. Consulter le [guide de synchronisation](https://www.superpdp.tech/documentation/14/).

Dans **Factures**, saisir le montant TTC et la date de chaque versement. Pour plusieurs taux de TVA, répartir explicitement tout paiement partiel. Sur 300 €, les versements de 87,35 € puis 112,65 € laissent 100 € à encaisser. Les écritures déjà saisies sont conservées lors du règlement du solde. Contrôler tout remboursement après émission d’un avoir.

Dans **Factur-X et suivi**, relire le régime fiscal, les montants et les déclarations déjà faites avant de confirmer une remise. Pour un particulier, la vente et ses encaissements sont traités séparément, sans coordonnées du client. **Vérifier la remise** rapproche la référence des 1 000 derniers enregistrements B2C. Pour une facture déposée entre professionnels, le règlement éligible utilise l’événement `fr:212`. Un retour incertain nécessite un rapprochement chez SUPER PDP avant toute autre démarche. Ne jamais forcer un second envoi. Un dépôt avec la règle `B2BInt` sert au traitement de l’opération internationale et ne garantit pas la livraison de la facture au client étranger. Voir la [documentation du partenaire](https://www.superpdp.tech/documentation/15/).

Les tests `PartnerInboxTest` et `PartnerReportingTest` utilisent des réponses simulées. Avant ouverture, valider les échanges réels sur un périmètre autorisé, la visibilité des décisions dans les deux sens, le suivi fiscal et le retrait des autorisations.

## Périmètre

| Parcours | Traitement |
| --- | --- |
| Facture, acompte ou avoir émis | Contrôle des identités et des montants, PDF/A-3b avec pièce jointe CII au profil EN 16931, téléchargement du PDF et du XML. Un avoir référence le numéro et la date de sa facture. |
| Client professionnel | Renseigner le territoire du client et le lieu d’imposition. Confirmer l’adresse de facturation proposée à partir du SIREN avant de figer la copie. Le SIREN seul ne prouve aucune inscription dans l’annuaire. |
| Particulier | Export lisible avec données structurées. La préparation du e-reporting des ventes simples avec TVA produit des lignes par taux, sans coordonnées du particulier. Les contrôles français du flux interentreprises ne s’appliquent pas à cette transmission. |
| Paiement | Un règlement enregistré alimente le journal. Préparation des données d’encaissement pour les services simples avec TVA sans option sur les débits. Vérification humaine pour les avoirs, acomptes, franchises et opérations mixtes. |
| Outre-mer | Examiner séparément l’émetteur, le client et l’opération. Une opération locale sans TVA à Mayotte ou en Guyane peut sortir du dispositif. Les situations transfrontalières ou incertaines restent à vérifier. Voir la [FAQ DROM de la DGFiP](https://www.impots.gouv.fr/sites/default/files/media/1_metier/2_professionnel/EV/2_gestion/290_facturation_electronique/faq_drom.pdf). |
| Acheteur public | Orientation vers Chorus Pro avec vérification des références. |
| Fournisseurs | Les originaux PDF ou XML de l’entreprise autorisée sont séparés des documents d’essai. Le téléchargement reste accessible au propriétaire en lecture seule. |

## Activer le bac à sable

Par défaut, ouvrir **Essais** pour tester localement une facture entre entreprises, une vente à un particulier ou la réception d’un exemple. Les scénarios réutilisent leur propre dossier, séparé du registre des ventes.

1. Créer une entreprise de test et identifier un destinataire fictif dans [SUPER PDP](https://www.superpdp.tech/). Suivre leur [exemple OAuth 2](https://github.com/superpdp/examples/blob/main/quick_start.js) et le [contrat de l’API](https://api.superpdp.tech/openapi/superpdp.json).
2. Renseigner les variables du service web dans le gestionnaire de secrets. Ne jamais déposer d’identifiants dans le dépôt, le navigateur du client ou les journaux.

| Variable | Sens |
| --- | --- |
| `SUPERPDP_TEST_USER_ID` | Identifiant du seul compte Prokejem pilote |
| `SUPERPDP_TEST_COMPANY_ID` | Identifiant numérique de l’entreprise SUPER PDP de test |
| `SUPERPDP_TEST_BUYER_COMPANY_ID` | Identifiant numérique de l’autre entreprise préconfigurée. Laisser vide pour un bac à sable utilisant des SIREN conventionnels. |
| `SUPERPDP_TEST_CLIENT_ID` et `SUPERPDP_TEST_CLIENT_SECRET` | Identifiants OAuth du bac à sable |
| `SUPERPDP_TEST_SELLER_SIREN` et `SUPERPDP_TEST_BUYER_SIREN` | Deux numéros de test distincts de neuf chiffres, avec les zéros initiaux. Pour les entreprises préconfigurées, reprendre les numéros fictifs indiqués sur leurs fiches. |
| `SUPERPDP_TEST_AUTO_SYNC` | Facultatif, désactivé par défaut. Activer après le premier essai manuel pour relever les factures et les événements à 06 h 20, heure de Mayotte. |

3. Après chargement de la configuration, vérifier le libellé **Bac à sable SUPER PDP**. Chaque connexion contrôle l’environnement et l’identifiant d’entreprise fournis par `companies/me`. Un environnement de production bloque le traitement. Les variables de test ne permettent jamais l’envoi de factures personnelles.
4. Utiliser **Vérifier le destinataire de test** pour les deux entreprises préconfigurées. Prokejem contrôle la ligne Peppol de l’émetteur et compare les deux numéros et les deux adresses à ceux de l’exemple SUPER PDP. Toute différence bloque l’envoi. Les adresses de réponse sont exclues. Avec des SIREN conventionnels, utiliser l’annuaire de test. Vérifier l’adresse, puis préparer et déposer l’exemple. Un nouveau contrôle du destinataire et du format précède le dépôt. Rapprocher la référence locale et l’identifiant partenaire. L’accusé technique de dépôt ne prouve ni la réception ni le paiement.
5. Pour tester la réception, faire envoyer un exemple à l’entreprise de test par un autre compte fictif. Ouvrir **Essais**, relever les documents par lots de dix, contrôler l’original, approuver ou refuser avec un motif. Les originaux sont limités à 8 Mio par fichier.
6. Dans SUPER PDP, ouvrir la fiche de l’émetteur fictif et choisir un régime de TVA compatible avec l’exemple de services, par exemple le réel normal mensuel sans option sur les débits. Dans **Essais**, transmettre la vente fictive et le règlement fictif séparément. Le statut `pending` indique la prise en compte dans le bac à sable et ne vaut pas validation fiscale.

Les deux entreprises préconfigurées utilisent des identifiants fictifs qui échouent aux contrôles de saisie d’un SIREN réel. Leur traitement est limité aux exemples créés en mémoire, sans identifiant de facture ni rattachement à un client Prokejem. Les documents émis par les membres conservent leurs contrôles de validité.

Pour interrompre les essais, retirer `SUPERPDP_TEST_USER_ID` de la configuration du service, redéployer et vérifier le retour à la simulation locale. En cas de rotation des accès, remplacer les deux identifiants confidentiels dans le gestionnaire de secrets et vérifier à nouveau l’environnement et le destinataire.

La commande `php artisan einvoices:sync-sandbox` effectue une relève et rapproche jusqu’à vingt dossiers par exécution. Elle ne soumet aucune facture. Pour un dépôt sans accusé, la recherche s’appuie sur la référence externe dans les cent premières factures sortantes. Si aucun résultat n’est retrouvé, vérifier la référence directement chez le partenaire. Une opération ambiguë reste bloquée pour éviter une seconde remise. Les données de déclaration nécessitent un rapprochement manuel en cas de réponse ambiguë.

## Vérifier les résultats de test

Dans **Administration → Facturation électronique**, le parcours bleu concerne exclusivement le journal du compte de test configuré. Le suivi de production compte uniquement les dossiers des membres. Le contrôle `php artisan einvoices:check-pilot --sandbox` lit le journal, consulte l’annuaire et valide un exemple sans créer de dépôt. Pour actualiser les retours du partenaire, utiliser la relève du bac à sable avant ce contrôle.

- Vérifier la concordance de la référence, des entreprises, des adresses, du numéro, de la devise et du montant de la vente. Contrôler les retours 202 et 203 pour cette même vente. La mise à disposition ne prouve pas l’ouverture par le client.
- Pour le règlement fictif, attendre un événement 212 distinct de l’accusé de la requête. Pour les deux achats fictifs, rapprocher une approbation 205 et un refus motivé 210 avec les demandes correspondantes.
- Vérifier les cas négatifs avec les doubles de test de `tests/Feature/Pro`. Une référence ambiguë, une adresse périmée ou une réponse perdue ne doit jamais provoquer de deuxième dépôt.

## Contrôle indépendant des fichiers

Sur un poste de test, utiliser un environnement Python isolé, Java et la distribution complète de [veraPDF](https://docs.verapdf.org/cli/validation/). La vérification s’effectue localement. Les schémas et règles sont fournis par [factur-x](https://pypi.org/project/factur-x/) et exécutés avec lxml et SaxonC. Version de veraPDF utilisée pour la recette initiale 1.30.4. Garder les bibliothèques de la distribution à côté du lanceur.

Exemple PowerShell depuis la racine du dépôt, après avoir défini `$jar` avec le chemin du fichier `cli-*.jar` de veraPDF et activé l’environnement Python.

```powershell
python -m pip install -r scripts/requirements-factur-x.txt
if ($LASTEXITCODE -ne 0) { throw 'Installation incomplète' }
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
$exemples = php scripts/create-factur-x-samples.php
if ($LASTEXITCODE -ne 0) { throw 'Génération incomplète' }
$pdf = (Get-ChildItem -LiteralPath $exemples -Filter '*.pdf').FullName
if ($pdf.Count -ne 7) { throw 'Lot incomplet' }
python scripts/check-factur-x.py --vera-jar $jar $pdf
if ($LASTEXITCODE -ne 0) { throw 'Contrôle indépendant en échec' }
```

Le lot couvre vente, fournisseur, franchise, taux multiples, avoir, acompte et solde. Pour contrôler le dépôt exact, passer le fichier fictif téléchargé à la place du lot et comparer son empreinte au journal. Le script vérifie PDF/A-3b, la liaison du XML au PDF, le schéma EN 16931 et les règles EN 16931 et FR CTC. Il renvoie une erreur pour un contrôle manquant ou une assertion non satisfaite. Noter la version des outils, la date et les résultats à chaque changement de générateur. Ces vérifications sur échantillons ne constituent pas une certification.

## Suspendre un pilote et traiter les incidents

La liste serveur reste la limite d’accès. L’administrateur principal peut suspendre ou rétablir un compte sélectionné depuis **Accès des entreprises pilotes**. Chaque décision est datée et attribuée. Une suspension conserve les originaux et la possibilité de révoquer l’autorisation. La reprise laisse la relève automatique arrêtée jusqu’à une nouvelle décision de l’entreprise. Les droits, les vérifications et les interrupteurs serveur continuent de s’appliquer.

Avec des comptes sélectionnés, le planificateur exécute `einvoices:monitor-pilot` toutes les quinze minutes. Un incident déclenche une notification interne pour l’administrateur principal. La notification est renouvelée lorsque les compteurs changent ou après un jour, et réarmée après résolution. Contrôler les interruptions de relève, les rejets techniques, les erreurs fiscales et les demandes incertaines ou en attente depuis plus de quinze minutes. Le contrôle ne contacte pas le partenaire et ne renvoie aucun document.

## Avant la première facture réelle

1. Obtenir l’accord de SUPER PDP pour l’usage éditeur. Confirmer le mandat, les fonctions couvertes, le coût des flux et la procédure de support avec le partenaire. Voir [l’accès logiciel](https://www.superpdp.tech/actualites/2026-05-04-super-pdp-ouvre-son-service-en-production/) et [l’offre API](https://www.superpdp.tech/tarifs/). Valider le prix client et les conditions du service avant commercialisation.
2. Tester une restauration séparée avec des données fictives. Vérifier la récupération de la base, des clés, des originaux et du journal. Définir la conservation après clôture de compte et les responsabilités avant ouverture.
3. Configurer l’application de production et le retour HTTPS dans le gestionnaire de secrets, sélectionner le premier pilote avec son accord. Ne pas copier les accès de test. Vérifier la réception lorsqu’elle est prévue, puis ouvrir le seul flux autorisé.
4. Pour une vente effective, rapprocher avec le destinataire les deux exemplaires et les statuts. En cas d’écart, suspendre les nouveaux échanges et traiter le dossier sans redéposer. Élargir le pilote après vérification des premiers retours et des coûts.

## Conservation et mise en service

Avant le téléchargement, Prokejem rouvre le ZIP produit et vérifie chaque fichier contre l’inventaire calculé avant fermeture. Cela contrôle l’intégrité du lot à cet instant. Cela ne remplace ni une sauvegarde indépendante ni un test de restauration.

Le propriétaire télécharge ses pièces dans [Mes archives professionnelles](https://www.prokejem.fr/pro/facturation-electronique/archives). La lecture seule conserve les téléchargements. Les originaux électroniques, les copies PDF et les justificatifs suivent des parcours distincts. Voir le [guide de conservation et de pilotage économique](conservation-et-couts.md) pour les vérifications, la fermeture de compte et les limites du service.

Les tests du bac à sable sont dans `tests/Feature/Pro/EInvoicingTest.php`. Contrôler en plus les PDF fictifs avec veraPDF, les schémas Factur-X et les règles EN 16931, puis les règles françaises sur les exemples interentreprises. Le validateur de test ne doit recevoir que les exemples fictifs du pilote. Un contrôle de format ne vaut pas homologation. Avant tout élargissement, vérifier les autorisations par entreprise, les flux de bout en bout avec deux entreprises de test, les déclarations, les preuves, la réversibilité et le contrat du prestataire comme prévu dans [l’étude des plateformes](etude-plateformes-agreees.md).
