# Pilote Factur-X et SUPER PDP

Le point d’entrée est [Facturation électronique](https://www.prokejem.fr/pro/facturation-electronique) dans **Espace Pro → Factures**. L’accès exige une session Prokejem. Les copies préparées depuis les documents émis restent dans l’espace de leur propriétaire. Seuls les scénarios fictifs peuvent être transmis au bac à sable.

## Périmètre

| Parcours | Traitement |
| --- | --- |
| Facture, acompte ou avoir émis | Contrôle des identités et des montants, PDF/A-3b avec pièce jointe CII au profil EN 16931, téléchargement du PDF et du XML. Un avoir référence le numéro et la date de sa facture. |
| Client professionnel | Renseigner le territoire du client et le lieu d’imposition. Confirmer l’adresse de facturation proposée à partir du SIREN avant de figer la copie. Le SIREN seul ne prouve aucune inscription dans l’annuaire. |
| Particulier | Export lisible avec données structurées. La préparation du e-reporting des ventes simples avec TVA produit des lignes par taux, sans coordonnées du particulier. Les contrôles français du flux interentreprises ne s’appliquent pas à cette transmission. |
| Paiement | Un règlement enregistré alimente le journal. Préparation des données d’encaissement pour les services simples avec TVA sans option sur les débits. Vérification humaine pour les avoirs, acomptes, franchises et opérations mixtes. |
| Outre-mer | Examiner séparément l’émetteur, le client et l’opération. Une opération locale sans TVA à Mayotte ou en Guyane peut sortir du dispositif. Les situations transfrontalières ou incertaines restent à vérifier. Voir la [FAQ DROM de la DGFiP](https://www.impots.gouv.fr/sites/default/files/media/1_metier/2_professionnel/EV/2_gestion/290_facturation_electronique/faq_drom.pdf). |
| Acheteur public | Orientation vers Chorus Pro avec vérification des références. |
| Fournisseurs | Simulation locale ou relève des originaux PDF et XML du compte de test, réponse et suivi dans le journal. |

## Activer le bac à sable

Par défaut, ouvrir **Essais** pour tester localement une facture entre entreprises et une vente à un particulier, ou **Fournisseurs** pour recevoir un exemple. Les scénarios réutilisent leur propre dossier, séparé du registre des ventes.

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

3. Après chargement de la configuration, vérifier le libellé **Bac à sable SUPER PDP**. Chaque connexion contrôle l’environnement et l’identifiant d’entreprise fournis par `companies/me`. Un environnement de production bloque le traitement. Aucun paramètre ne permet d’activer l’envoi de factures personnelles.
4. Utiliser **Vérifier le destinataire de test** pour les deux entreprises préconfigurées. Prokejem contrôle la ligne Peppol de l’émetteur et compare les deux numéros et les deux adresses à ceux de l’exemple SUPER PDP. Toute différence bloque l’envoi. Les adresses de réponse sont exclues. Avec des SIREN conventionnels, utiliser l’annuaire de test. Vérifier l’adresse, puis préparer et déposer l’exemple. Un nouveau contrôle du destinataire et du format précède le dépôt. Rapprocher la référence locale et l’identifiant partenaire. L’accusé technique de dépôt ne prouve ni la réception ni le paiement.
5. Pour tester la réception, faire envoyer un exemple à l’entreprise de test par un autre compte fictif. Ouvrir **Fournisseurs**, relever les documents par lots de dix, contrôler l’original, approuver ou refuser avec un motif. Les originaux sont limités à 8 Mio par fichier.
6. Dans SUPER PDP, ouvrir la fiche de l’émetteur fictif et choisir un régime de TVA compatible avec l’exemple de services, par exemple le réel normal mensuel sans option sur les débits. Dans **Essais**, transmettre la vente fictive et le règlement fictif séparément. Le statut `pending` indique la prise en compte dans le bac à sable et ne vaut pas validation fiscale.

Les deux entreprises préconfigurées utilisent des identifiants fictifs qui échouent aux contrôles de saisie d’un SIREN réel. Leur traitement est limité aux exemples créés en mémoire, sans identifiant de facture ni rattachement à un client Prokejem. Les documents émis par les membres conservent leurs contrôles de validité.

Pour interrompre les essais, retirer `SUPERPDP_TEST_USER_ID` de la configuration du service, redéployer et vérifier le retour à la simulation locale. En cas de rotation des accès, remplacer les deux identifiants confidentiels dans le gestionnaire de secrets et vérifier à nouveau l’environnement et le destinataire.

La commande `php artisan einvoices:sync-sandbox` effectue une relève et rapproche jusqu’à vingt dossiers par exécution. Elle ne soumet aucune facture. Pour un dépôt sans accusé, la recherche s’appuie sur la référence externe dans les cent premières factures sortantes. Si aucun résultat n’est retrouvé, vérifier la référence directement chez le partenaire. Une opération ambiguë reste bloquée pour éviter une seconde remise. Les données de déclaration nécessitent un rapprochement manuel en cas de réponse ambiguë.

## Conservation et mise en service

Les fichiers, les métadonnées et les justificatifs sont chiffrés avec le chiffrement applicatif de Laravel. Les exports sont réservés au propriétaire. Vérifier l’empreinte SHA-256 du PDF dans le journal JSON. La lecture seule conserve les téléchargements. Sauvegarder la base et la clé applicative séparément et tester la restauration. Les dossiers suivent la suppression du compte. Prévoir un export avant clôture et une solution d’archivage réglementaire indépendante.

Les tests automatisés sont dans `tests/Feature/Pro/EInvoicingTest.php`. Contrôler en plus les PDF fictifs avec veraPDF, les schémas Factur-X et les règles EN 16931, puis les règles françaises sur les exemples interentreprises. Le validateur externe ne doit recevoir que les exemples fictifs du pilote. Un contrôle de format ne vaut pas homologation. Avant tout élargissement, vérifier les mandats par entreprise, les flux de bout en bout avec deux entreprises de test, les déclarations, les preuves, la réversibilité et le contrat du prestataire comme prévu dans [l’étude des plateformes](etude-plateformes-agreees.md).
