# Comparer les versions du scanner en local

Le scénario ouvre le scanner dans Chrome à 375 px de large et importe un original à la fois. Il mesure le délai avant aperçu, l’identification facultative et l’export JPG HD. Il exécute aussi le guide sur la vignette d’origine figée. Ce dernier contrôle ne mesure ni la stabilité d’une main ni la mise au point d’un téléphone.

## Constituer les références

Créer un dossier privé hors du projet, en dehors de toute racine web ou de tout dossier synchronisé. Garder les originaux, les copies de comparaison et les éventuels scans machine dans ce dossier. Le programme bloque les requêtes vers les autres sites et les méthodes autres que GET. Utiliser uniquement une installation locale maîtrisée, une base de test et les ressources OCR et IA locales. Les JPG produits contiennent le document entier. Les supprimer avec le dossier de résultats dès qu’ils ne sont plus utiles.

Dans ce dossier, créer un fichier JSON en UTF-8. Les chemins relatifs partent du dossier de ce fichier.

```json
[
  { "id": 1, "group": "a", "split": "development", "file": "fiche.jpg", "kind": "Fiche de procédure", "profile": "Fiche illustrée", "partial": false },
  { "id": 2, "group": "a", "split": "development", "file": "fiche-serree.jpg", "kind": "Fiche de procédure", "partial": true, "warning": 3 },
  { "id": 3, "group": "b", "split": "validation", "file": "cahier.jpg", "kind": "Page lignée", "profile": "Cahier" }
]
```

- Donner à chaque fichier un identifiant entier positif unique et le libellé exact attendu dans `kind`. Les autres contrôles sont facultatifs. `profile` correspond au début du libellé du rendu. `partial` concerne le cadrage après import. `warning` désigne le coin que le guide doit signaler avant la rotation automatique, de 0 à 3 dans le sens horaire depuis le haut gauche.
- Attribuer le même groupe à toutes les prises du même document. Garder les exemples de réglage dans `development`. Réserver des documents indépendants à `validation` et figer les réglages avant de les examiner. Le scénario refuse de mélanger les deux usages d’un même groupe.
- Enrichir progressivement la collection avec des exemples fictifs ou anonymisés de formats, fonds, éclairages, plis, angles et téléphones différents. Inclure des contours incomplets et des reflets. Une prise recadrée d’un original déjà utilisé reste dans son groupe.

## Rejouer une version

Compiler avec `npm run build` et démarrer le site de test sur la boucle locale. Avec Playwright disponible pour Node et Chrome installé, exécuter depuis le dépôt, en choisissant un dossier de sortie neuf à chaque fois.

```sh
node tests/Browser/scanner-reference.cjs http://127.0.0.1:8000 ../prive/cas.json ../prive/essai-01
```

Le rapport `result.json` contient les durées en millisecondes, la géométrie, le conseil de cadrage et le libellé du type. La transcription OCR complète et les noms de fichier ne sont pas conservés dans le rapport. Une attente non satisfaite donne un code de sortie non nul. Contrôler aussi les JPG à la même échelle, en particulier les bords, les caractères fins, les lignes, les photos et les aplats de couleur.

Pour comparer les temps, garder le même ordre de photos, les mêmes ressources locales et le même appareil. Séparer le premier chargement et alterner les versions sur plusieurs passages sans autre tâche lourde. Comparer les médianes par opération et examiner aussi les ralentissements individuels. Vérifier la caméra en mouvement séparément avec `scanner.cjs`, `scanner-card.cjs` et un téléphone physique avant de généraliser les résultats.
