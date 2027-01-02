# Visuel de partage de Prokejem Scanner

La carte présente deux photos d’une pièce fictive suivies du résultat obtenu dans Prokejem Scanner. Le recto et le verso ont été créés avec l’outil ImageGen intégré puis enregistrés en JPEG. Le portrait est fictif et les deux faces portent la mention « SPÉCIMEN ».

## Reproduire le résultat

1. Dans « Pièce d’identité », importer `resources/design/scanner-recto.jpg` puis `resources/design/scanner-verso.jpg`. Conserver le cadrage automatique et le rendu couleur.
2. Ouvrir « Options du fichier », choisir « Agrandissement · 130 mm » et télécharger le JPG en définition standard. Enregistrer la page A4 sous `resources/design/scanner-a4.jpg`. L’exemple présente les mêmes faces sur une feuille que le PDF.
3. Vérifier les champs de partage de l’entrée `scanner` dans `app/Support/ToolCatalog.php`. Le sélecteur conserve le nom « Scanner un document ».
4. À la racine du dépôt, avec PHP, Playwright et Chrome, exécuter `node scripts/render-tool-cards.cjs scanner`. La carte de 1 200 × 630 pixels est enregistrée dans `public/images/outils/partage/scanner.jpg`.
5. Ouvrir « Partager le lien » et vérifier la lisibilité de l’avant/après sur mobile. Le paramètre `apercu` du lien WhatsApp reprend automatiquement la version du JPEG.

## Consignes de génération

### Recto

```text
Use case: photorealistic-natural. A single landscape 3:2 documentary smartphone photograph for an "AVANT" example in a French scanner ad. Only the FRONT of one obviously fictional specimen identity card lying on a medium honey-brown wood table. The image is the photograph itself, full bleed edge to edge, no text outside the card, no phone, no fingers, no props, no collage. Top down from close above, with mild perspective and a slight 5 degree COUNTERCLOCKWISE tilt, the entire rectangular card is visible centered with wood on all sides. Thin physical rounded edges and a real soft contact shadow bottom right. The card width fills about 79% of frame width. Soft uneven daylight from upper left, subtle shadow crossing bottom right of the table like a candid photo, legible, no harsh reflection.
Landscape card ratio 1.59:1. Beautiful pale sky blue and turquoise specimen card with a deep blue header and fine aqua wavy lines, faint island and palm tree motif on the right, a little orange stylized sun. Large photographic color head-and-shoulders portrait on left of a fictional adult woman with brown skin, natural curly black hair pulled back, white blouse against light grey. Big exact white French title "CARTE D’IDENTITÉ" along top in navy band. The only other large lettering should be a VERY clear diagonal visible bold red "SPÉCIMEN" watermark across the middle-right. Represent private fields by several simple short flat navy blue oblong lines of unequal length, a tiny abstract signature squiggle. No national emblem, no real country, no flags, no real data, no actual names, no numbers, no encoded data, no QR or barcode, no reproduction of any official document. Photographic realism of the tabletop and portrait, not a vector illustration.
```

### Verso

La photo du recto sert de référence.

```text
Use case: photorealistic-natural. Reference image 1 is the FRONT of a completely fictional specimen card. Create the second distinct landscape 3:2 smartphone photograph for this pair. Now the card has been turned over. Show the BACK ONLY, no face or portrait anywhere and NO "CARTE D'IDENTITÉ" header. Card has a gentle CLOCKWISE tilt of 5 degrees this time (left edge HIGHER than right) and a little perspective, on the same honey brown wood in natural soft uneven daylight. Same physical size in frame, 79 percent of photo width, full wood to all edges of the photograph, all corners of card visible with contact shadow to right. Full bleed. No hand, phone, collage or border.
Design of the reverse side: use the same light turquoise plastic with fine waves, tropical island, palms and orange setting sun motif, with a large decorative island illustration in the left half, a stylized metallic gold contact chip in upper left, horizontal rows of blue block lines in the upper right where fake private information would be. Keep the red bold legible diagonal "SPÉCIMEN" watermark across the middle-right. A wide cream stripe along the bottom carries two rows of groups of small navy chevrons, only tiny abstract arrows like <<<< <<<< <<<, no letters or numbers. This must obviously look like the back side of this same imaginary demo card. Only text on this side is "SPÉCIMEN". No government names, no numbers, no machine-readable code or viable ID data, no actual flags or official logos. No portrait. The final image is one candid close up photograph.
```
