# Aperçu de partage du formulaire PDF

L’illustration transparente `resources/design/pdf-form-ocr.png` a été créée avec l’outil ImageGen intégré. Elle sert uniquement à la préparation du visuel. Le logo officiel et le texte du catalogue sont intégrés au moment du rendu pour conserver une typographie nette, y compris sur mobile.

## Mettre à jour la carte

Le nom court du sélecteur reste dans `card_title`. Les trois groupes de mots dans `card_lines` déterminent le texte visible et sa transcription pour les réseaux sociaux. Le champ `share` contient le message qui accompagne le lien unique vers le formulaire.

Après une modification de `app/Support/ToolCatalog.php`, exécuter `node scripts/render-tool-cards.cjs pdf-form` avec PHP et Playwright puis contrôler le JPEG de 1 200 × 630 pixels dans `public/images/outils/partage/pdf-form.jpg`. Le partage WhatsApp utilise l’empreinte de ce JPEG pour actualiser l’aperçu.

## Consigne utilisée pour l’illustration

```text
Use case: ads-marketing. Asset type: a single isolated premium 3D editorial illustration for the right side of a French PDF software banner. Create JUST the cutout on true transparency. Design a sculptural white PDF form, in a slight dynamic clockwise tilt and gently curved like a real floating sheet, seen from near front. Give it a subtle tactile matte finish, a small folded top-right corner and a second barely visible sheet offset behind it for depth. A substantial vivid vermilion red softly rounded rectangular tab overlaps the upper-left edge, with ONLY the three letters "PDF" in clean heavy white sans serif. On the paper: two crisp emerald green squares with neat bold white checkmarks; aligned short alternating midnight navy and pale lavender horizontal lines in place of text. On the lower half of that SAME form, clearly visible, a glowing electric blue OCR scanning selection with four strong right-angle focus brackets and a straight bright turquoise scan line crossing the typographic letters "Aa" in deep ink navy. A refined three-dimensional indigo and cobalt blue pen, with brushed gold tip and narrow gold accents, floats diagonally over the lower right edge with its point touching next to that selection, as if editing. Balanced composition, cohesive single group. Art-directed premium financial software product illustration, precise geometry, polished material contrasts, realistic studio rim light and soft self shadows. Bold, highly recognizable at small sizes, substantial forms, sparing details. Aspect ratio square; center the entire compact arrangement, fill the frame generously but leave 5% transparent margin around all edges so NOTHING is cut off. Transparent background, no surface, no backdrop, no hands, no people, no faces, no extra floating badges or panels, no scattered decoration, no gradients behind the group, no logos, no signature, no watermark, no other writing or words except "PDF" and "Aa".
```
