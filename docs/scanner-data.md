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

## Résultats et limites

Une vue est classée correcte si le guide restitue les quatre coins, sans avertissement de cadrage partiel, et si le coin le moins précis se situe à 3 % de la diagonale de l’image ou moins de son annotation. Les permutations circulaires sont permises. Une vue admissible est une vue sans consigne corrective, avant les contrôles de stabilité et de netteté sur plusieurs images. Ces mesures sur images fixes ne donnent pas un taux de réussite de la prise de vue sur téléphone.

| Série | Cadrages corrects avant | Après | Vues correctes admissibles avant | Après | Vues hors tolérance admissibles avant | Après |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| SmartDoc, 360 vues de contrôle | 39 | 187 | 1 | 23 | 0 | 0 |
| Mendeley, 38 vues complémentaires | 13 | 13 | 6 | 6 | 2 | 0 |

Les séquences SmartDoc ont des vues corrélées et beaucoup de feuilles éloignées. Les occultations, les objets sur la feuille et les documents à fond illustré restent difficiles. Le cadre manuel reste disponible. Les essais reproductibles du navigateur sont dans `tests/Browser/scanner.cjs`, `scanner-card.cjs` et `scanner-recovery.cjs`. Les cas privés se rejouent uniquement sur la boucle locale en suivant [le protocole de référence](../tests/Browser/scanner-reference.md).

Le contrôle des plis utilise 36 feuilles synthétiques, avec six largeurs d’ombre, trois inclinaisons et deux teintes de papier. L’écart absolu moyen sur les pixels d’ombre, exprimé sur 255 niveaux de gris, passe de 17,33 à 13,67 après ajout d’une seconde échelle au modèle de restauration. Le test vérifie les traits colorés et l’encre sombre pixel par pixel. Les images SmartDoc et Mendeley ne fournissent pas de vérité terrain de restauration. Cette mesure ne prédit donc pas l’écart à un scanner physique sur une vraie feuille froissée.
