# Facturation électronique de Prokejem

**Étude préliminaire du 21 décembre 2026 · Décision proposée pour le pilote**

Commencer par **SUPER PDP** avec des factures fictives dans son environnement de test. Comparer le résultat à **B2Brouter** si l’inscription doit rester entièrement sous la marque Prokejem. Évaluer **Iopole** sur l’isolation des entreprises et la facilité de reprise des échanges. Cette étude repose sur les listes et documentations publiques. Aucun engagement, compte fournisseur ou essai d’API n’en découle.

Les trois noms figurent dans la [liste DGFiP des opérateurs ayant réussi les contrôles d’interopérabilité](https://www.impots.gouv.fr/je-consulte-la-liste-des-plateformes-agreees), dans le [fichier officiel](https://www.impots.gouv.fr/sites/default/files/media/1_metier/2_professionnel/EV/2_gestion/290_facturation_electronique/listes_plateformes_agreees/liste_pa_attente_rapport_audit.pdf). Vérifier à nouveau cette liste à la signature et avant la première transmission réelle. L’agrément appartient au partenaire. Il ne se transfère pas à Prokejem.

## Ce que chaque partenaire apporte

| Plateforme | Intérêt pour Prokejem | Points à vérifier avant de choisir |
|---|---|---|
| [SUPER PDP](https://www.superpdp.tech/fonctionnalites/) | Tarifs API publics, émission, réception, annuaire, suivi des statuts, transmission des données de transaction et de paiement. Formats annoncés dont Factur-X, UBL et CII. [Bac à sable API](https://www.superpdp.tech/actualites/2025-11-20-bac-a-sable-api-documentation-disponibles/). | Formule standard avec le nom du partenaire à l’inscription. Négocier la marque blanche si nécessaire. Confirmer les unités facturées pour la réception, les refus, les avoirs, les doublons et les déclarations. |
| [B2Brouter](https://www.b2brouter.net/fr/edocsync-pdp/) | Marque blanche annoncée. Prokejem conserverait son interface et la relation client. API documentée, environnement isolé, notifications automatiques des changements de statut. | Obtenir un devis éditeur par entreprise et par volume, vérifier le parcours de mandat, les formats, les flux déclaratifs, le support et le coût de sortie. |
| [Iopole](https://docs.iopole.com/) | Environnement de test ouvert, identification du compte client pour les appels, gestion de plusieurs entreprises à évaluer. [Offres éditeurs](https://go.iopole.com/fr-fr/pappers-iopole-r%C3%A9forme-facturation-electronique) avec marque blanche ou grise. | Demander les conditions commerciales, voir comment déléguer un mandat, tester la séparation des dossiers, la récupération après coupure et l’export des preuves. |

Les pages consultées pour B2Brouter et Iopole ne suffisent pas à chiffrer une offre comparable. L’absence de prix public dans ce relevé ne signifie pas que le service est gratuit.

## Coût du premier scénario

Les [tarifs API publiés de SUPER PDP](https://www.superpdp.tech/tarifs/) indiquent 0,01 € HT par facture sur la première tranche jusqu’à 10 000 factures par mois, 2 € HT par vérification d’identité et un minimum global de 10 € HT par an. Ce minimum est un plancher. La formule gratuite réservée à l’usage direct d’un compte n’entre pas dans ces simulations.

| Hypothèse de volume | Factures par mois | Vérifications initiales supposées | Coût estimé du premier mois HT | Mois suivant sans nouvelle vérification HT |
|---|---:|---:|---:|---:|
| 10 entreprises, 20 factures chacune | 200 | 10 | 22 € | 2 € |
| 100 entreprises, 20 factures chacune | 2 000 | 100 | 220 € | 20 € |
| 500 entreprises, 20 factures chacune | 10 000 | 500 | 1 100 € | 100 € |

Calcul limité aux flux facturés supposés et à une vérification par entreprise. Le nombre réel de vérifications, la dégressivité à la limite du palier, les déclarations, l’archivage, la marque blanche, le support et le temps de développement restent à confirmer par écrit. Aucune modification du prix des abonnements Prokejem.

## Essais à mener avant toute décision commerciale

1. **Distinguer les opérations.** Tester entreprise française vers entreprise française, particulier, client étranger, franchise en base et opérations entre territoires. Recueillir séparément le lieu d’établissement des parties et le territoire de l’opération. À Mayotte et en Guyane, une opération locale et une opération avec la métropole peuvent relever de traitements différents. Vérifier les cas de transmission de données selon la [FAQ DROM de la DGFiP](https://www.impots.gouv.fr/sites/default/files/media/1_metier/2_professionnel/EV/2_gestion/290_facturation_electronique/faq_drom.pdf). Ne rien transmettre sur la seule base du code postal.
2. **Inscrire deux entreprises fictives.** Vérifier les mandats, l’identité et les droits des utilisateurs. Une entreprise ne doit jamais pouvoir lire les factures, modifier l’adresse de réception ou suivre les événements de l’autre. Séparer l’annuaire d’entreprises utilisé pour la saisie et l’annuaire de routage de la facturation.
3. **Vérifier les montants.** Comparer les lignes et totaux du PDF aux données structurées après remise, taxe à plusieurs taux, acompte et avoir partiel. Sur 1 200 € TTC au taux unique de 20 %, un acompte de 30 % représente 360 € et le solde attendu est 840 €. Exiger un contrôle du format par le partenaire et une preuve d’acceptation.
4. **Émettre, recevoir et corriger.** Suivre le même numéro Prokejem jusqu’à la réponse du destinataire. Simuler rejet, refus, correction par avoir, encaissement, interruption réseau puis reprise. Rejouer chaque notification pour vérifier l’absence de doublons. Rapprocher quotidiennement les statuts du partenaire et de Prokejem.
5. **Vérifier la réversibilité.** Obtenir les durées de conservation, les lieux d’hébergement, la liste des sous-traitants, les délais de support, le contrat de traitement des données et les conditions de restitution. Exporter facture structurée originale, représentation lisible, identifiants, preuves et historique avant de quitter le bac à sable.

**Critères de passage en production.** Aucun écart au centime, aucune double émission, accès cloisonnés, récupération prouvée après interruption, refus compréhensible pour l’utilisateur, prix et engagements validés. Séparer dans le tableau de bord les états de création du PDF, de remise technique au partenaire, de réception, de refus et de paiement. Garder les échanges réels désactivés tant que cette chaîne reste à valider.
