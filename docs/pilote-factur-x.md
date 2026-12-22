# Pilote Factur-X et SUPER PDP

Le point d’entrée est [Facturation électronique](https://www.prokejem.fr/pro/facturation-electronique) dans **Espace Pro → Factures**. L’accès exige une session Prokejem. Les copies préparées depuis les documents émis restent dans l’espace de leur propriétaire. Seuls les scénarios fictifs peuvent être transmis au bac à sable. L’accès délégué des entreprises est distinct et désactivé par défaut.

## Connexion d’une entreprise et contrôle du dépôt

L’écran [Mon entreprise et SUPER PDP](https://www.prokejem.fr/pro/facturation-electronique/entreprise) permet de vérifier le profil, de consulter les contrôles du partenaire et de retirer une autorisation, y compris en lecture seule. La version sans accès partenaire propose la préparation locale et les essais fictifs. Aucune inscription et aucun envoi ne se déclenchent à la consultation.

Pour un pilote réel autorisé, vérifier les conditions commerciales et l’entreprise volontaire avant de configurer une application OAuth dédiée au logiciel. Utiliser le flux [Authorization Code de SUPER PDP](https://www.superpdp.tech/documentation/4/#authorization-code), sans scope, avec cette URL de retour exacte pour le domaine principal.

`https://www.prokejem.fr/pro/facturation-electronique/entreprise/retour`

Cette URL est construite avec `APP_URL`. Vérifier le domaine HTTPS canonique, les sessions de navigateur et l’absence de paramètres de retour dans les journaux. Les secrets restent dans les variables privées du service web. Ne jamais réutiliser les identifiants du bac à sable.

| Paramètre | Fonction |
| --- | --- |
| `SUPERPDP_OAUTH_CLIENT_ID` et `SUPERPDP_OAUTH_CLIENT_SECRET` | Application de production de l’éditeur. Leur présence seule ne donne aucun accès. |
| `SUPERPDP_OAUTH_PILOT_IDS` | Identifiants numériques des comptes Prokejem autorisés, séparés par des virgules. Liste vide par défaut. |
| `SUPERPDP_OAUTH_SEND` | Laisser à `false` pendant la vérification des accès et de l’annuaire. Seule la valeur booléenne `true` autorise la validation du fichier puis son dépôt après confirmation individuelle. |
| `SUPERPDP_OAUTH_RECEIVE` | Ouvrir la réception des originaux aux entreprises vérifiées ayant demandé la réception. |
| `SUPERPDP_OAUTH_REPLY` | Autoriser les réponses individuelles aux factures fournisseurs éligibles, après vérification de la réception. |
| `SUPERPDP_OAUTH_AUTO_SYNC` | Proposer la relève périodique aux entreprises. Chaque utilisateur l’active ou la suspend dans son espace. |
| `SUPERPDP_OAUTH_REPORT` | Autoriser la remise manuelle des données de vente et d’encaissement éligibles. Un dépôt international exige également `SUPERPDP_OAUTH_SEND`. |

1. Renseigner le SIRET dans **Statut et conformité**. Ouvrir la connexion et autoriser l’entreprise chez SUPER PDP. Par défaut, le choix de réception est masqué. L’option de réception permet de décider chez le partenaire. Prokejem ne remplace ni ne supprime de ligne dans l’annuaire.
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

## Conservation et mise en service

Les fichiers, les métadonnées et les justificatifs sont chiffrés avec le chiffrement applicatif de Laravel. Les exports sont réservés au propriétaire. Vérifier l’empreinte SHA-256 du PDF dans le journal JSON. La lecture seule conserve les téléchargements. Sauvegarder la base et la clé applicative séparément et tester la restauration. Les dossiers suivent la suppression du compte. Prévoir un export avant clôture et une solution d’archivage réglementaire indépendante.

Les tests du bac à sable sont dans `tests/Feature/Pro/EInvoicingTest.php`. Contrôler en plus les PDF fictifs avec veraPDF, les schémas Factur-X et les règles EN 16931, puis les règles françaises sur les exemples interentreprises. Le validateur de test ne doit recevoir que les exemples fictifs du pilote. Un contrôle de format ne vaut pas homologation. Avant tout élargissement, vérifier les autorisations par entreprise, les flux de bout en bout avec deux entreprises de test, les déclarations, les preuves, la réversibilité et le contrat du prestataire comme prévu dans [l’étude des plateformes](etude-plateformes-agreees.md).
