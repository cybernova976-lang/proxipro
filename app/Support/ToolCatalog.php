<?php

namespace App\Support;

final class ToolCatalog
{
    // One entry per public URL. The same list drives routing, menus, metadata and the sitemap.
    public const PAGES = [
        'index' => [
            'path' => '/outils', 'updated' => '2026-12-18',
            'name' => 'Prokejem Outils',
            'title' => 'Devis, factures et outils PDF, Word et photo | Prokejem Outils',
            'description' => 'Créez un devis ou une facture en ligne. Modifiez un PDF scanné ou une photo, convertissez un fichier en Word, en PDF ou en image et réduisez sa taille.',
        ],
        'convert' => [
            'path' => '/outils/convertir-fichier',
            'name' => 'Convertir un fichier',
            'title' => 'Convertir un fichier en ligne – PDF, Word, JPG, PNG et WebP | Prokejem',
            'description' => 'Convertissez un PDF en Word, un document Word ou PDF en image, plusieurs photos en PDF ou changez le format d’une image entre JPG, PNG et WebP.',
        ],
        'compress' => [
            'path' => '/outils/compresser-fichier',
            'name' => 'Compresser un fichier',
            'title' => 'Compresser un fichier PDF ou une image en ligne | Prokejem',
            'description' => 'Réduisez la taille d’un PDF scanné ou d’une image JPG, PNG ou WebP avant un envoi. Comparez le poids de la copie à celui de votre fichier.',
        ],
        'create-quote' => [
            'path' => '/outils/creer-devis', 'updated' => '2026-12-18', 'model' => 'devis',
            'name' => 'Créer un devis',
            'title' => 'Créer un devis en ligne avec un modèle PDF | Prokejem',
            'description' => 'Créez un devis personnalisé en ligne. Ajoutez vos prestations, la durée de validité et un acompte. Téléchargez votre premier devis PDF sans inscription.',
            'group' => 'create', 'color' => 'indigo',
            'short' => 'Chiffrez vos prestations et téléchargez le devis en PDF.',
        ],
        'create-invoice' => [
            'path' => '/outils/creer-facture', 'updated' => '2026-12-18', 'model' => 'facture',
            'name' => 'Créer une facture',
            'title' => 'Créer une facture en ligne avec un modèle PDF | Prokejem',
            'description' => 'Créez une facture en ligne, calculez les montants HT, la TVA et le total TTC. Vérifiez les mentions et téléchargez votre première facture PDF sans inscription.',
            'group' => 'create', 'color' => 'teal',
            'short' => 'Préparez les mentions de la facturation électronique et calculez la TVA.',
        ],
        'e-invoicing' => [
            'path' => '/outils/facturation-electronique', 'updated' => '2026-12-18',
            'name' => 'Facturation électronique',
            'title' => 'Facturation électronique en France – Calendrier 2026 et 2027 | Prokejem',
            'description' => 'Vérifiez les dates de réception et d’émission selon votre entreprise, les quatre nouvelles mentions et le rôle des plateformes agréées. Cas de Mayotte inclus.',
            'group' => 'guide',
        ],
        'pdf-editor' => [
            'path' => '/outils/modifier-pdf',
            'name' => 'Modifier un PDF scanné',
            'title' => 'Modifier un PDF scanné en ligne gratuitement | Prokejem Outils',
            'description' => 'Modifiez un fichier PDF scanné, corrigez son texte ou remplissez un formulaire. Vérifiez la mise en page et téléchargez une copie sans inscription.',
            'group' => 'edit', 'color' => 'red',
            'short' => 'Corriger le texte et remplir un formulaire sans déplacer les autres éléments.',
        ],
        'photo-editor' => [
            'path' => '/outils/modifier-photo',
            'name' => 'Modifier une photo',
            'title' => 'Modifier une photo et son texte en ligne – JPG et PNG | Prokejem',
            'description' => 'Retouchez le texte d’une photo, ajoutez une légende ou un logo et dessinez sur une image. Enregistrez une copie en JPG, en PNG ou en PDF.',
            'group' => 'edit', 'color' => 'teal',
            'short' => 'Retoucher un texte, ajouter une légende ou un logo sur une image.',
        ],
        'pdf-converter' => [
            'path' => '/outils/pdf-en-word',
            'name' => 'PDF en Word',
            'title' => 'Convertir un PDF en Word modifiable avec OCR gratuit | Prokejem',
            'description' => 'Transformez un PDF scanné ou une photo en document Word modifiable (.docx). Relisez le texte reconnu en français ou en anglais avant le téléchargement.',
            'group' => 'convert', 'color' => 'blue',
            'short' => 'Récupérer le texte d’un PDF ou d’une photo dans un document Word.',
        ],
        'word-image' => [
            'path' => '/outils/word-en-image',
            'name' => 'Word en image',
            'title' => 'Convertir un document Word en image JPG ou PNG | Prokejem',
            'description' => 'Transformez un fichier Word DOCX ou DOC en images JPG ou PNG. Prévisualisez chaque page et téléchargez une image ou toutes les pages en ZIP, sans inscription.',
            'group' => 'convert', 'color' => 'blue',
            'short' => 'Enregistrer une page Word en JPG ou PNG, ou toutes les pages dans un ZIP.',
        ],
        'pdf-compressor' => [
            'path' => '/outils/compresser-pdf',
            'name' => 'Compresser un PDF',
            'title' => 'Compresser un PDF scanné en ligne gratuitement | Prokejem',
            'description' => 'Allégez un PDF volumineux contenant des scans ou des images. Choisissez la qualité des pages et comparez la taille avant de télécharger la copie.',
            'group' => 'compress', 'color' => 'purple',
            'short' => 'Alléger un document scanné pour l’envoyer par e-mail ou le déposer en ligne.',
        ],
        'image-pdf' => [
            'path' => '/outils/image-en-pdf',
            'name' => 'Image en PDF',
            'title' => 'Convertir des images JPG, PNG ou WebP en PDF | Prokejem',
            'description' => 'Réunissez plusieurs photos JPG, PNG ou WebP dans un PDF. Organisez les pages dans le bon ordre et téléchargez le document sans envoyer vos images.',
            'group' => 'convert', 'color' => 'orange',
            'short' => 'Réunir une ou plusieurs photos dans un seul fichier PDF.',
        ],
        'pdf-image' => [
            'path' => '/outils/pdf-en-image',
            'name' => 'PDF en image',
            'title' => 'Convertir une page PDF en image JPG ou PNG | Prokejem',
            'description' => 'Choisissez une page de votre PDF, prévisualisez-la et enregistrez-la au format JPG ou PNG pour l’insérer dans un autre document.',
            'group' => 'convert', 'color' => 'pink',
            'short' => 'Extraire une page de votre PDF au format JPG ou PNG.',
        ],
        'image-converter' => [
            'path' => '/outils/convertir-image',
            'name' => 'Convertir une image',
            'title' => 'Convertir une image en JPG, PNG ou WebP en ligne | Prokejem',
            'description' => 'Passez du JPG au PNG, du PNG au JPG ou créez une image WebP. Vérifiez le format et les dimensions de la copie avant le téléchargement.',
            'group' => 'convert', 'color' => 'cyan',
            'short' => 'Changer le format d’une photo entre JPG, PNG et WebP.',
        ],
        'image-compressor' => [
            'path' => '/outils/compresser-image',
            'name' => 'Compresser une image',
            'title' => 'Compresser une image JPG, PNG ou WebP en ligne | Prokejem',
            'description' => 'Réduisez le poids d’une photo avec un réglage de qualité et de dimensions. Comparez la taille des fichiers et téléchargez la version allégée.',
            'group' => 'compress', 'color' => 'indigo',
            'short' => 'Réduire le poids et les dimensions d’une photo avant de la partager.',
        ],
    ];

    public static function items(?string $group = null): array
    {
        return array_filter(self::PAGES, static fn (array $page) =>
            isset($page['group']) && ($group === null || $page['group'] === $group)
        );
    }
}
