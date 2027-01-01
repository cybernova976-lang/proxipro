# Évaluation du scanner Prokejem

## Origine et usage des données

Le classifieur de contours embarqué a été entraîné sur [SmartDoc 2015, challenge 1, version 2.0.0](https://github.com/jchazalon/smartdoc15-ch1-dataset/releases/tag/v2.0.0). La [documentation des auteurs](https://github.com/jchazalon/smartdoc15-ch1-dataset) décrit les coordonnées des quatre coins. L’archive contrôlée contient 24 889 vues de 30 documents imprimés dans 150 séquences. Nous avons redimensionné 12 vues régulièrement espacées de chaque séquence à 400 × 225 pixels. Les vues des cinq arrière-plans d’un même document restent dans le même lot.

| Usage | Documents par catégorie | Vues |
| --- | --- | ---: |
| Entraînement | 001, 002, 003 | 1 080 |
| Réglage des critères de cadrage | 004 | 360 |
| Contrôle sur des documents distincts | 005 | 360 |

La régression logistique apprend à évaluer une proposition de cadrage à partir de la continuité des bords, du contraste de part et d’autre, de l’uniformité intérieure et de la perspective. Les exemples positifs sont les coins annotés et les bonnes propositions géométriques. Les négatifs comprennent des côtés déplacés artificiellement et de mauvaises propositions géométriques. Le modèle appris comprend un biais et huit poids. Il intervient lorsque les autres méthodes n’ont pas confirmé la page. Le réseau de segmentation ONNX existant est inchangé. Le téléphone charge les poids avec le code du scanner. Le serveur ne reçoit ni les photos ni les lectures OCR.

L’échantillon complémentaire provient de [Shima Dizaj, A New Image Dataset for Document Corner Localization, Mendeley Data, v1, 2019](https://doi.org/10.17632/x3nm4cxr83.1). La série de contrôle comprend 38 paires photo et CSV, identifiées dans le script, sur 48 tirées parmi les paires disponibles. Nous avons gardé les annotations dans le cadre avant et après prise en compte de l’orientation EXIF. Les vues sont ramenées à 400 pixels sur le grand côté. Cette série sert aussi à régler les garde-fous du déclenchement. Certaines annotations sont approximatives et certaines scènes montrent des objets concurrents.

Les deux sources sont sous [Creative Commons Attribution 4.0](https://creativecommons.org/licenses/by/4.0/). Les opérations effectuées sont l’échantillonnage, le changement de résolution, la normalisation des coordonnées et, pour SmartDoc, l’extraction de mesures et l’apprentissage. Aucune image ni transcription ne figure dans le dépôt. Le corpus de travail reste sous `tmp/`, exclu du déploiement.

Référence SmartDoc demandée par les auteurs — Jean-Christophe Burie, Joseph Chazalon, Mickaël Coustaty, Sébastien Eskenazi, Muhammad Muzzamil Luqman, Maroua Mehri, Nibal Nayef, Jean-Marc Ogier, Sophea Prum et Marçal Rusinol, *ICDAR2015 Competition on Smartphone Document Capture and OCR (SmartDoc)*, 13th International Conference on Document Analysis and Recognition, 2015.

## Reproduire les mesures

Avec Python 3.11 ou plus récent, Pillow et les dépendances Node du projet, placer les archives officielles dans un dossier de travail local. Le script SmartDoc contrôle le SHA-256 publié. Les miniatures sont stockées hors de la racine publique.

```sh
python scripts/prepare-smartdoc.py tmp/doc-corpora/frames.tar.gz tmp/doc-corpora/smart
python scripts/prepare-mendeley.py tmp/doc-corpora/mendeley.zip tmp/doc-corpora/mendeley
node scripts/train-scanner-edges.mjs tmp/doc-corpora/smart
node scripts/scanner-benchmark.mjs tmp/doc-corpora/smart dev tmp/doc-corpora/dev.json
node scripts/scanner-benchmark.mjs tmp/doc-corpora/smart test tmp/doc-corpora/test.json
node scripts/scanner-benchmark.mjs tmp/doc-corpora/mendeley external tmp/doc-corpora/external.json
node scripts/scanner-crease-benchmark.mjs
```

Le script d’entraînement régénère `resources/js/scanner/edge-model.js` à partir de 5 334 propositions, dont 1 146 positives. Pour mesurer la version de référence, copier les deux scripts de mesure dans un dossier de travail de la révision `3dafbec3` et les exécuter avec les mêmes miniatures et dépendances. Les dimensions du guide et la disponibilité du modèle sont fixées pour cette comparaison.

## Première version du classifieur de contours, de `3dafbec3` à `77273898`

Une vue est classée correcte si le guide restitue les quatre coins, sans avertissement de cadrage partiel, et si le coin le moins précis se situe à 3 % de la diagonale de l’image ou moins de son annotation. Les permutations circulaires sont permises. Une vue admissible est une vue sans consigne corrective, avant les contrôles de stabilité et de netteté sur plusieurs images. Ces mesures sur images fixes ne donnent pas un taux de réussite de la prise de vue sur téléphone.

| Série | Cadrages corrects avant | Après | Vues correctes admissibles avant | Après | Vues hors tolérance admissibles avant | Après |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| SmartDoc, 360 vues de contrôle | 39 | 187 | 1 | 23 | 0 | 0 |
| Mendeley, 38 vues complémentaires | 13 | 13 | 6 | 6 | 2 | 0 |

Les séquences SmartDoc ont des vues corrélées et beaucoup de feuilles éloignées. Les occultations, les objets sur la feuille et les documents à fond illustré restent difficiles. Le cadre manuel reste disponible. Les essais reproductibles du navigateur sont dans `tests/Browser/scanner.cjs`, `scanner-card.cjs` et `scanner-recovery.cjs`. Les cas privés se rejouent uniquement sur la boucle locale en suivant [le protocole de référence](../tests/Browser/scanner-reference.md).

Le contrôle des plis utilise 36 feuilles synthétiques, avec six largeurs d’ombre, trois inclinaisons et deux teintes de papier. L’écart absolu moyen sur les pixels d’ombre, exprimé sur 255 niveaux de gris, passe de 17,33 à 13,67 après ajout d’une seconde échelle au modèle de restauration. Le test vérifie les traits colorés et l’encre sombre pixel par pixel. Les images SmartDoc et Mendeley ne fournissent pas de vérité terrain de restauration. Cette mesure ne prédit donc pas l’écart à un scanner physique sur une vraie feuille froissée.

## Détection des coins, suivi et redressement des formulaires

La référence pour cette série est la version `77273898`. Les données restent sur le poste de développement. Seuls les paramètres appris et le code d’analyse sont intégrés au scanner. L’entraînement s’exécute hors ligne sur un seul fil de calcul. Il n’y a aucun entraînement à l’ouverture du scanner.

### 1. Coins de la feuille

Un réseau de huit neurones cachés estime la fiabilité de chaque intersection de deux côtés. Il utilise douze mesures sur les deux branches du coin, notamment le contraste, la continuité et la texture. Les 1 080 vues SmartDoc d’entraînement donnent 30 240 exemples de coins, dont 8 640 positifs. Les autres sont déplacés ou situés à l’intérieur de la page. Les quatre scores sont combinés avec la géométrie et les mesures de bord. Un cadrage déjà confirmé par la caméra reste prioritaire.

Avec la segmentation ONNX disponible et la même tolérance de 3 % sur le pire coin, les résultats du guide sur image fixe sont les suivants.

| Série | Cadrages corrects avant | Après | Vues correctes admissibles avant | Après | Vues hors tolérance admissibles après |
| --- | ---: | ---: | ---: | ---: | ---: |
| SmartDoc, 360 vues de contrôle | 187 | 239 | 23 | 40 | 0 |
| Mendeley, 38 vues complémentaires | 13 | 16 | 6 | 7 | 0 |

### 2. Suivi pendant le déplacement du téléphone

Sur les 150 séquences SmartDoc, le script prend une vue sur trois du début à la fin, à 320 × 180 pixels. Les 8 346 vues se répartissent en 5 007 pour l’apprentissage sur 90 séquences, 1 645 pour le réglage sur 30 séquences et 1 694 pour le contrôle sur 30 séquences. Les documents restent répartis comme dans le test sur images fixes. Le filtre apprend trois coefficients de lissage à partir des déplacements observés et de leur version stabilisée à l’aide des annotations. Un cadre suivi à distance ou maintenu pendant une perte de détection ne peut pas déclencher seul la prise de vue.

La relecture principale teste le guide avant la disponibilité du modèle de segmentation. L’archive indique l’ordre des vues. Pour comparer les versions, chaque séquence est ramenée à dix secondes sur une horloge simulée. La sélection de la photo utilise la netteté de la miniature et autorise une prise par séquence.

| Mesure de contrôle | Avant | Après |
| --- | ---: | ---: |
| Vues avec quatre coins corrects | 983 | 1 251 |
| Vues avec cadre affiché correct après suivi | 992 | 1 252 |
| Vues correctes admissibles avant stabilisation | 70 | 164 |
| Vues hors tolérance admissibles | 0 | 0 |
| Séquences avec déclenchement dans la tolérance | 0 | 6 |
| Séquences avec déclenchement hors tolérance | 0 | 0 |

Les autres séquences ne déclenchent pas. Une feuille trop éloignée, masquée ou en mouvement peut être localisée sans réunir les conditions pour une photo nette. Ces résultats ne mesurent pas la fréquence de réussite sur un téléphone physique. L’option `--model` active la segmentation à la cadence du guide avec une vue de retard. L’option `--document=datasheet005` limite le test aux cinq arrière-plans d’un document. Les chronométrages couvrent le guide et le suivi, hors décodage et inférence ONNX. La mémoire maximale est celle du processus Node complet.

### 3. Déformation et ombres des plis

Un second réseau, avec dix neurones cachés, apprend sur 1 600 paires de profils de lignes simulés, soit 49 600 positions. À partir de la mesure bruitée, il estime la position de la ligne déformée pour construire la correction vers la grille plane. Le déplacement reste borné, s’annule aux marges et exige au moins deux séparateurs continus. Les ombres larges et progressives sont traitées séparément en contrôlant les deux côtés du pli.

Sur 48 formulaires synthétiques déformés, les quatre séparateurs sont retrouvés sur 44 pages contre 40 auparavant. L’écart absolu moyen à l’horizontale après application de la carte de correction passe de 1,01 à 0,53 pixel à 1 280 pixels de haut. Les douze témoins plats restent plats. Sur les 36 essais d’éclairage décrits plus haut, l’écart moyen sur l’ombre passe de 13,67 à 9,42 sur 255 et les 110 664 pixels d’encre contrôlés restent identiques. Les gains portent sur l’ensemble de la correction, détection et filtrage compris.

Les originaux privés sont réservés au contrôle local et ne participent à aucun apprentissage. Sur deux formulaires réels, la variation moyenne de rectitude mesurée sur les quatre séparateurs à la même échelle est inférieure à 0,01 pixel. L’effet sur des feuilles très froissées reste à confirmer par des paires réelles de photographies et de scans à plat.

### Reproduction

Utiliser les miniatures et les archives préparées plus haut. La préparation des séquences est distincte de celle des images fixes. Les scripts d’apprentissage régénèrent respectivement `corner-model.js`, `motion-model.js` et `fold-model.js`.

```sh
python scripts/prepare-smartdoc.py tmp/doc-corpora/frames.tar.gz tmp/scan-lab/video --sequence
node scripts/train-scanner-corners.mjs tmp/doc-corpora/smart
node scripts/train-scanner-tracking.mjs tmp/scan-lab/video
node scripts/train-scanner-folds.mjs
node scripts/scanner-benchmark.mjs tmp/doc-corpora/smart test tmp/scan-lab/released.json
node scripts/scanner-benchmark.mjs tmp/doc-corpora/mendeley external tmp/scan-lab/released-external.json
node scripts/scanner-sequence-benchmark.mjs tmp/scan-lab/video test tmp/scan-lab/current.json
node scripts/scanner-fold-benchmark.mjs
node scripts/scanner-crease-benchmark.mjs
```

Pour la comparaison, extraire `resources/js/scanner` à la révision `77273898` dans `tmp/scan-lab/old`. Copier les scripts de mesure dans `tmp/scan-lab/old/scripts` et lancer ces copies depuis la racine du dépôt en choisissant des fichiers de résultats distincts. Ajouter `--legacy` au test vidéo de référence pour reproduire le moment où l’ancienne caméra commençait à mémoriser les prises.

### Contrôle du cadrage après insertion

L’option `--still` mesure le premier cadrage après insertion de la photo, sans guidage préalable ni action sur « Détection auto ». Elle utilise la miniature annotée comme image de travail et comme image de détail. Elle ne mesure donc ni la netteté d’un original à pleine résolution ni la vitesse de l’appareil photo. Les quatre coins doivent se trouver à une distance maximale de leur repère respectif égale à 3 % de la diagonale de l’image. Le contrôle accepte une rotation du cycle des coins.

- `correct` compte les cadres complets qui respectent la tolérance.
- `review` regroupe les cadres partiels et les photos pour lesquelles aucun cadre n’a été retenu.
- `incorrect` compte les cadres déclarés complets qui dépassent la tolérance.

```sh
node scripts/scanner-benchmark.mjs tmp/doc-corpora/smart test tmp/scan-lab/photos-test.json --still
node scripts/scanner-benchmark.mjs tmp/doc-corpora/mendeley external tmp/scan-lab/photos-external.json --still
```

Pour isoler les changements de géométrie, on peut ajouter `--seeds=chemin.json` aux deux versions à comparer. Ce fichier local doit associer chaque nom de miniature à quatre points normalisés ou à `null` si la segmentation a échoué. Comparer les résultats par fichier afin de détecter les bons cadrages perdus, même si le total augmente. Conserver les photos privées hors du dépôt.

## Capture lente, fonds clairs et plis larges

La référence de cette série est `8d5a8258`. Le nouveau classifieur de bord compare la teinte du centre et du pourtour, puis la continuité et la texture de chaque côté. Le script `train-scanner-rim.mjs` utilise uniquement les 1 080 vues SmartDoc d’entraînement décrites ci-dessus. Il produit 6 229 propositions dont 1 775 positives. Seuls les dix poids et le biais sont embarqués. La vérification complémentaire de la photo conserve le cadrage modifiable et peut signaler un contour incertain.

| Épreuve | Référence | Nouvelle version |
| --- | ---: | ---: |
| SmartDoc, cadrages corrects sur les 360 vues de réglage | 262 | 271 |
| SmartDoc, corrects / à revoir / hors tolérance sur les 360 vues de contrôle | 252 / 105 / 3 | 260 / 97 / 3 |
| Mendeley, mêmes catégories sur les 38 vues complémentaires | 23 / 9 / 6 | 23 / 9 / 6 |
| Cadres affichés dans la tolérance sur les 1 694 vues du guide | 1 252 | 1 344 |
| Prises dans la tolérance sur 30 séquences, résolution de sortie inconnue | 6 | 6 |
| Prises dans la tolérance sur 30 séquences, grand côté simulé de 2 560 px | 6 | 11 |
| Prises dans la tolérance sur les mêmes séquences avec segmentation ONNX active et grand côté de 2 560 px | 5 | 11 |
| Écart absolu moyen des séparateurs courbés, 48 formulaires synthétiques | 0,526 px | 0,118 px |
| Écart absolu moyen de luminosité dans les plis, 36 feuilles synthétiques | 9,42 / 255 | 4,10 / 255 |

Les contrôles sur images fixes utilisent les mêmes prédictions de segmentation pour les deux versions. Le signal de prudence `checkEdges` ne change pas la géométrie et reste compté dans le résultat mesuré, y compris si un avertissement a été affiché sur un mauvais cadrage. Les 360 vues de contrôle proviennent de six documents distincts. Ces documents ont déjà servi à des évaluations antérieures. Le jeu Mendeley est également connu.

Les relectures du guide utilisent des miniatures annotées de 320 × 180 pixels. La segmentation ONNX est désactivée sauf dans la ligne qui précise son activation. Avec `--model`, chaque prédiction est disponible à l’exposition suivante. L’option `--sensor` donne au guide les dimensions théoriques de la photo enregistrée pour vérifier le nombre de pixels utiles. Elle ne modifie aucun pixel de la miniature. Aucune des prises de ces trois relectures ne dépasse la tolérance. Une prise manuelle reste disponible. La qualité optique et la cadence d’un téléphone physique restent à mesurer séparément.

Le test navigateur `scanner-card.cjs` ajoute un retard bref au recto et un retard continu de 495 ms au verso. Pour une analyse tardive, le navigateur compare l’image mesurée à une exposition plus récente. Il tolère une petite translation commune, puis vérifie la répartition des traits, les couleurs, la mise au point et les reflets. Les coordonnées enregistrées restent celles de la photo sélectionnée. Au-delà de 950 ms, le résultat est abandonné. Le déclencheur manuel reste utilisable.

Les essais de plis vérifient aussi 110 664 pixels d’encre inchangés et un déplacement nul sur les témoins plats. Les chiffres synthétiques mesurent les motifs simulés. Ils ne prédisent pas la fidélité des caractères sur un papier réel.

### Comparer deux versions sur le même poste

Utiliser des dossiers distincts pour les photos et les séquences. L’option `--test-only` limite la préparation des séquences aux documents de contrôle. Le fichier d’entraînement se régénère hors ligne sur la partition complète des photos. Exécuter les mêmes mesures dans les deux versions, en conservant les résultats de la première sous les noms `avant-photos.json` et `avant-video.json`. Pour une ancienne version sans option `--sensor`, employer la même copie du script de relecture avec les modules de cette version.

```sh
python scripts/prepare-smartdoc.py tmp/doc-corpora/frames.tar.gz tmp/scan-lab/video-test --sequence --test-only
node scripts/train-scanner-rim.mjs tmp/doc-corpora/smart
node scripts/scanner-benchmark.mjs tmp/doc-corpora/smart test tmp/scan-lab/photos.json --still
node scripts/scanner-sequence-benchmark.mjs tmp/scan-lab/video-test test tmp/scan-lab/video.json --sensor=2560
node scripts/compare-scanner.mjs tmp/scan-lab/avant-photos.json tmp/scan-lab/photos.json
node scripts/compare-scanner.mjs tmp/scan-lab/avant-video.json tmp/scan-lab/video.json
node scripts/scanner-fold-benchmark.mjs
node scripts/scanner-crease-benchmark.mjs
node --test --test-concurrency=1 tests/js/scanner*.test.mjs
```

Le comparateur échoue en cas de jeu différent, de bon cadrage perdu, de nouvelle erreur de cadrage sur photo, de prise perdue ou de nouvelle image hors tolérance admissible au déclenchement. Toute mauvaise prise dans la nouvelle version échoue aussi. Pour tester la segmentation active, ajouter `--model` aux deux relectures.

### Comparer le fond du papier à une numérisation à plat

Avec le module facultatif `@napi-rs/canvas` disponible en développement, lancer `node scripts/scanner-paper-benchmark.mjs reference.jpg photo1.jpg photo2.jpg` sur des fichiers locaux du même formulaire à l’endroit. Le script utilise le cadrage géométrique et le rendu Document, sans segmentation préalable. Il n’écrit aucun fichier. Les médianes RVB des zones claires et peu contrastées sont comparées sur une grille de 8 × 12 cellules. La variation de la différence rouge-bleu entre voisins horizontaux donne un indice de bruit coloré. Vérifier le nombre de cellules communes et le signalement des vues partielles. Cette mesure ne compare ni les caractères ni leur position.
