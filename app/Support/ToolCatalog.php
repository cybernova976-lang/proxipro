<?php

namespace App\Support;

final class ToolCatalog
{
    // One entry per public URL. The same list drives routing, menus, metadata and the sitemap.
    // Messaging apps can show the link preview (share_preview) and the sender's text (share) together.
    public const PAGES = [
        'index' => [
            'share_preview' => 'Corrigez le texte d’un document scanné, remplissez et signez un formulaire PDF ou retouchez une photo sans rien installer.',
            'share' => 'Créez vos devis et vos factures avec Prokejem. Dans l’espace Pro, vérifiez les mentions obligatoires et préparez vos factures électroniques au format Factur-X pour votre plateforme agréée.',
            'path' => '/outils', 'updated' => '2026-12-22',
            'name' => 'Prokejem Outils',
            'title' => 'Devis, factures et outils PDF, Word et photo | Prokejem Outils',
            'description' => 'Créez vos devis et factures en ligne, découvrez la facturation électronique en France, modifiez vos PDF et photos, convertissez ou compressez vos fichiers.',
        ],
        'convert' => [
            'share_preview' => 'Choisissez le format demandé, prévisualisez le résultat et téléchargez votre fichier sans créer de compte.',
            'share' => 'On vous demande un autre format ? Avec Prokejem, passez d’un PDF à Word, d’un document à une image ou de plusieurs photos à un PDF, sans rien installer.',
            'path' => '/outils/convertir-fichier', 'updated' => '2026-12-18',
            'name' => 'Convertir un fichier',
            'title' => 'Convertir un fichier en ligne gratuitement | Prokejem',
            'description' => 'Passez du PDF à Word, de Word à une image ou de plusieurs photos à un seul PDF. Choisissez le format de sortie et convertissez sans inscription.',
        ],
        'compress' => [
            'share_preview' => 'Gardez une copie plus légère pour vos envois et conservez l’original sur votre appareil.',
            'share' => 'Pièce jointe refusée car trop lourde ? Indiquez la taille demandée et comparez le résultat avec votre fichier d’origine sur Prokejem. Ça marche pour les PDF et les photos.',
            'path' => '/outils/compresser-fichier', 'updated' => '2026-12-18',
            'name' => 'Compresser un fichier',
            'title' => 'Compresser un fichier gratuitement en ligne | Prokejem',
            'description' => 'Réduisez le poids d’un PDF ou d’une image JPG, PNG ou WebP. Choisissez une taille maximale ou réglez la qualité, puis comparez les deux versions sans inscription.',
        ],
        'create-quote' => [
            'share_preview' => 'Détaillez vos prix, précisez la durée de validité de votre offre et téléchargez un devis prêt à envoyer.',
            'share' => 'Un client vous demande un devis ? Listez vos prestations et fixez l’acompte sur Prokejem. Votre premier devis PDF est gratuit, sans inscription.',
            'path' => '/outils/creer-devis', 'updated' => '2026-12-18', 'model' => 'devis',
            'name' => 'Créer un devis',
            'title' => 'Créer un devis en ligne avec un modèle PDF | Prokejem',
            'description' => 'Créez un devis personnalisé en ligne. Ajoutez vos prestations, la durée de validité et un acompte. Téléchargez votre premier devis PDF sans inscription.',
            'group' => 'create', 'kind' => 'quote', 'color' => 'indigo',
            'short' => 'Chiffrez vos prestations et téléchargez le devis en PDF.',
        ],
        'create-invoice' => [
            'share_preview' => 'Retrouvez le détail des prix hors taxes, de la TVA et du montant à régler dans un PDF prêt à envoyer.',
            'share' => 'Votre client attend sa facture ? Indiquez vos prestations et Prokejem calcule les totaux. Votre première facture PDF est offerte, sans inscription.',
            'path' => '/outils/creer-facture', 'updated' => '2026-12-22', 'model' => 'facture',
            'name' => 'Créer une facture',
            'title' => 'Créer une facture en ligne avec un modèle PDF | Prokejem',
            'description' => 'Créez une facture en ligne, calculez les montants HT, la TVA et le total TTC. Vérifiez les mentions et téléchargez votre première facture PDF sans inscription.',
            'group' => 'create', 'kind' => 'invoice', 'color' => 'teal',
            'short' => 'Préparez les mentions de la facturation électronique et calculez la TVA.',
        ],
        'e-invoicing' => [
            'share_preview' => 'Suivez la facture d’un électricien, de sa création au format Factur-X jusqu’à sa réception par le client.',
            'share' => 'Facturation électronique, quelles dates vous concernent ? Avec Prokejem, vérifiez vos échéances selon votre activité et suivez un exemple pas à pas.',
            'path' => '/outils/facturation-electronique', 'updated' => '2026-12-22',
            'name' => 'Facturation électronique',
            'title' => 'Facturation électronique en France – Obligations 2026 et 2027 | Prokejem',
            'description' => 'Quand devez-vous recevoir et envoyer vos factures électroniques en France ? Sélectionnez votre entreprise et vos clients pour voir vos démarches et un exemple.',
            'group' => 'guide',
        ],
        'pdf-form' => [
            'share_preview' => 'Écrivez sur les pointillés, cochez les cases et ajoutez la date, même si vous partez d’une photo du formulaire.',
            'share' => 'Un formulaire à renvoyer aujourd’hui ? Remplissez-le et signez-le sur votre téléphone avec Prokejem. Pas besoin d’imprimante ni de scanner.',
            'path' => '/outils/remplir-formulaire-pdf', 'updated' => '2026-12-18',
            'name' => 'Remplir un formulaire PDF',
            'title' => 'Remplir et signer un formulaire PDF en ligne | Prokejem',
            'description' => 'Remplissez un formulaire PDF, un scan ou une photo. Écrivez sur les pointillés, cochez les cases, datez et signez votre copie sur mobile ou ordinateur.',
            'group' => 'edit', 'color' => 'indigo',
            'short' => 'Écrire, cocher des cases et signer un PDF ou une photo.',
        ],
        'pdf-editor' => [
            'share_preview' => 'Remplacez un mot ou une image sur la page, ajoutez votre signature et téléchargez la copie corrigée.',
            'share' => 'Une erreur sur un PDF scanné ? Avec Prokejem, corrigez le texte directement sur la page en gardant la mise en page. Essayez sur un exemple sans inscription.',
            'path' => '/outils/modifier-pdf', 'updated' => '2026-12-18',
            'name' => 'Modifier un PDF scanné',
            'title' => 'Modifier un PDF scanné en ligne gratuitement | Prokejem Outils',
            'description' => 'Corrigez le texte d’un PDF scanné directement sur la page, remplacez une image ou ajoutez votre signature. Essayez sur un exemple sans inscription.',
            'group' => 'edit', 'color' => 'red',
            'short' => 'Corriger le texte et les images en conservant la mise en page.',
        ],
        'photo-editor' => [
            'share_preview' => 'Recadrez une image, détourez un objet ou floutez les informations personnelles sur une capture d’écran.',
            'share' => 'Besoin de montrer exactement où se trouve le problème ? Ajoutez une flèche ou entourez un détail sur votre photo avec Prokejem, sans installer d’application.',
            'path' => '/outils/modifier-photo', 'updated' => '2026-12-19',
            'name' => 'Modifier une photo',
            'title' => 'Modifier une photo et son texte en ligne gratuitement | Prokejem',
            'description' => 'Annotez vos photos avec des flèches, bulles, numéros et loupes. Recadrez, détourez, floutez et exportez en PNG, JPG, WebP ou PDF.',
            'group' => 'edit', 'color' => 'teal',
            'short' => 'Recadrer, dessiner, détourer une photo ou annoter une capture d’écran.',
        ],
        'pdf-converter' => [
            'share_preview' => 'Ouvrez une photo ou un scan, relisez le texte reconnu en français ou en anglais et téléchargez un fichier Word modifiable.',
            'share' => 'Un document papier à remettre à jour ? Avec Prokejem, reprenez le texte dans Word sans avoir à tout retaper.',
            'path' => '/outils/pdf-en-word',
            'name' => 'PDF en Word',
            'title' => 'Convertir un PDF en Word modifiable avec OCR gratuit | Prokejem',
            'description' => 'Transformez un PDF scanné ou une photo en document Word modifiable (.docx). Relisez le texte reconnu en français ou en anglais avant le téléchargement.',
            'group' => 'convert', 'color' => 'blue',
            'short' => 'Récupérer le texte d’un PDF ou d’une photo dans un document Word.',
        ],
        'word-image' => [
            'share_preview' => 'Prévisualisez les pages de votre document et téléchargez celle qui vous intéresse ou toutes les images dans un ZIP.',
            'share' => 'Envie de montrer une page Word dans une conversation ? Avec Prokejem, enregistrez-la en JPG ou PNG. Votre destinataire pourra la lire sans ouvrir Word.',
            'path' => '/outils/word-en-image',
            'name' => 'Word en image',
            'title' => 'Convertir un document Word en image JPG ou PNG | Prokejem',
            'description' => 'Transformez un fichier Word DOCX ou DOC en images JPG ou PNG. Prévisualisez chaque page et téléchargez une image ou toutes les pages en ZIP, sans inscription.',
            'group' => 'convert', 'color' => 'blue',
            'short' => 'Enregistrer une page Word en JPG ou PNG, ou toutes les pages dans un ZIP.',
        ],
        'pdf-compressor' => [
            'share_preview' => 'Réduisez le poids des scans et des images de votre document en ajustant la qualité des pages.',
            'share' => 'Votre PDF dépasse la limite du site ? Choisissez la taille visée sur Prokejem, puis vérifiez que les pages restent lisibles avant de télécharger la copie allégée.',
            'path' => '/outils/compresser-pdf', 'updated' => '2026-12-18',
            'name' => 'Compresser un PDF',
            'title' => 'Compresser un PDF scanné en ligne gratuitement | Prokejem',
            'description' => 'Allégez un PDF volumineux contenant des scans ou des images. Choisissez la qualité des pages et comparez la taille avant de télécharger la copie.',
            'group' => 'compress', 'color' => 'purple',
            'short' => 'Viser une taille maximale ou régler la qualité d’un document scanné.',
        ],
        'image-pdf' => [
            'share_preview' => 'Regroupez les pages d’un dossier ou les deux faces d’un justificatif, sans envoyer vos photos au serveur.',
            'share' => 'Plusieurs justificatifs à envoyer en un seul fichier ? Avec Prokejem, mettez vos photos dans le bon ordre et téléchargez un PDF unique depuis votre téléphone.',
            'path' => '/outils/image-en-pdf',
            'name' => 'Image en PDF',
            'title' => 'Convertir des images JPG, PNG ou WebP en PDF | Prokejem',
            'description' => 'Réunissez plusieurs photos JPG, PNG ou WebP dans un PDF. Organisez les pages dans le bon ordre et téléchargez le document sans envoyer vos images.',
            'group' => 'convert', 'color' => 'orange',
            'short' => 'Réunir une ou plusieurs photos dans un seul fichier PDF.',
        ],
        'pdf-image' => [
            'share_preview' => 'Récupérez un schéma ou une illustration en enregistrant la page qui le contient, prête à insérer dans une présentation.',
            'share' => 'Besoin de partager une seule page ? Avec Prokejem, envoyez-la en JPG ou en PNG et gardez le reste du document pour vous.',
            'path' => '/outils/pdf-en-image',
            'name' => 'PDF en image',
            'title' => 'Convertir une page PDF en image JPG ou PNG | Prokejem',
            'description' => 'Choisissez une page de votre PDF, prévisualisez-la et enregistrez-la au format JPG ou PNG pour l’insérer dans un autre document.',
            'group' => 'convert', 'color' => 'pink',
            'short' => 'Extraire une page de votre PDF au format JPG ou PNG.',
        ],
        'image-converter' => [
            'share_preview' => 'Choisissez le format de sortie et vérifiez les dimensions de l’image avant de récupérer votre copie.',
            'share' => 'Le site refuse le format de votre photo ? Convertissez-la en JPG, PNG ou WebP sur Prokejem, directement dans votre navigateur.',
            'path' => '/outils/convertir-image',
            'name' => 'Convertir une image',
            'title' => 'Convertir une image en JPG, PNG ou WebP en ligne | Prokejem',
            'description' => 'Passez du JPG au PNG, du PNG au JPG ou créez une image WebP. Vérifiez le format et les dimensions de la copie avant le téléchargement.',
            'group' => 'convert', 'color' => 'cyan',
            'short' => 'Changer le format d’une photo entre JPG, PNG et WebP.',
        ],
        'image-compressor' => [
            'share_preview' => 'Indiquez la taille maximale acceptée ou ajustez les dimensions et la qualité de votre image.',
            'share' => 'Une photo trop lourde bloque votre inscription ? Sur Prokejem, comparez le résultat avec l’original et téléchargez la version allégée.',
            'path' => '/outils/compresser-image', 'updated' => '2026-12-18',
            'name' => 'Compresser une image',
            'title' => 'Compresser une image JPG, PNG ou WebP en ligne | Prokejem',
            'description' => 'Réduisez le poids d’une photo avec un réglage de qualité et de dimensions. Comparez la taille des fichiers et téléchargez la version allégée.',
            'group' => 'compress', 'color' => 'indigo',
            'short' => 'Choisir une taille maximale ou réduire le poids d’une photo avant l’envoi.',
        ],
        'micro-invoice' => [
            'share_preview' => 'Détaillez les prestations, les prix et les conditions de paiement pour que votre client sache combien et quand régler.',
            'share' => 'Auto-entrepreneur, vous préparez votre première facture ? Le modèle Prokejem vous guide pour renseigner votre SIRET, choisir votre régime de TVA et obtenir un PDF.',
            'path' => '/outils/facture-auto-entrepreneur', 'updated' => '2026-12-18',
            'group' => 'business', 'kind' => 'invoice', 'model' => 'facture',
            'name' => 'Créer une facture auto-entrepreneur', 'label' => 'Facture auto-entrepreneur',
            'title' => 'Facture auto-entrepreneur en ligne – Modèle PDF | Prokejem',
            'description' => 'Préparez une facture de micro-entrepreneur avec votre SIRET, votre identité EI et votre régime de TVA. Vérifiez le montant et téléchargez le PDF.',
            'short' => 'Identité EI et choix du régime de TVA.',
        ],
        'work-quote' => [
            'share_preview' => 'Précisez le lieu des travaux, les délais et la gestion des déchets dans un devis prêt à présenter au client.',
            'share' => 'Un chantier à chiffrer ? Séparez la main-d’œuvre, les matériaux et les déplacements avec le modèle de devis Prokejem. Votre client voit le détail de chaque poste.',
            'path' => '/outils/devis-travaux', 'updated' => '2026-12-18',
            'group' => 'business', 'kind' => 'quote', 'model' => 'devis',
            'name' => 'Créer un devis de travaux', 'label' => 'Devis de travaux',
            'title' => 'Créer un devis de travaux en ligne – Modèle artisan | Prokejem',
            'description' => 'Chiffrez un chantier par poste, séparez la main-d’œuvre et les fournitures et précisez le lieu, les délais, les déplacements et la gestion des déchets.',
            'short' => 'Main-d’œuvre, matériaux et chantier.',
        ],
        'no-vat-invoice' => [
            'share_preview' => 'Retrouvez au même endroit vos coordonnées, les prestations détaillées et les conditions de paiement.',
            'share' => 'Quel motif indiquer sur une facture sans TVA ? Le modèle Prokejem vous guide pour choisir et vérifier la mention adaptée à votre situation.',
            'path' => '/outils/facture-sans-tva', 'updated' => '2026-12-22',
            'group' => 'business', 'kind' => 'invoice', 'model' => 'facture',
            'name' => 'Modèle de facture sans TVA', 'label' => 'Facture sans TVA',
            'title' => 'Modèle de facture sans TVA à remplir en ligne | Prokejem',
            'description' => 'Établissez une facture sans TVA en choisissant le motif adapté. Vérifiez les lignes à 0 %, la mention à faire figurer et le montant à régler.',
            'short' => 'Taux zéro et motif à vérifier.',
        ],
        'deposit-invoice' => [
            'share_preview' => 'Détaillez les prestations et les remises. Prokejem répartit la TVA de l’acompte selon les taux du contrat.',
            'share' => 'Votre client verse un acompte ? Saisissez le montant du contrat et le pourcentage sur Prokejem pour calculer l’acompte et voir le solde restant.',
            'path' => '/outils/facture-acompte', 'updated' => '2026-12-18',
            'group' => 'business', 'kind' => 'invoice', 'model' => 'facture',
            'name' => 'Créer une facture d’acompte', 'label' => 'Facture d’acompte',
            'title' => 'Créer une facture d’acompte – Calcul et PDF | Prokejem',
            'description' => 'Renseignez le montant du contrat et le pourcentage demandé. Calculez la part de TVA par taux, le montant de l’acompte et le solde indicatif.',
            'short' => 'Calcul par taux et solde à prévoir.',
        ],
        'service-quote' => [
            'share_preview' => 'Distinguez le travail prévu, les livrables et les frais pour que votre client sache exactement ce qu’il accepte.',
            'share' => 'Vous facturez à l’heure, à la journée ou au forfait ? Avec le modèle Prokejem, précisez votre tarif, les délais et ce qui est inclus dans la prestation.',
            'path' => '/outils/devis-prestation-de-service', 'updated' => '2026-12-18',
            'group' => 'business', 'kind' => 'quote', 'model' => 'devis',
            'name' => 'Créer un devis de prestation de service', 'label' => 'Devis de prestation de service',
            'title' => 'Devis de prestation de service en ligne – Modèle PDF | Prokejem',
            'description' => 'Préparez votre devis au forfait, à l’heure ou à la journée. Détaillez les livrables, les délais et le périmètre de votre prestation avant de générer le PDF.',
            'short' => 'Tarif horaire, journalier ou forfait.',
        ],
        'mayotte-invoicing' => [
            'share_preview' => 'Comparez une vente locale et une prestation pour un client en métropole, étape par étape.',
            'share' => 'Vous facturez à Mayotte ou travaillez avec un client mahorais ? Retrouvez sur Prokejem des exemples concrets pour comprendre les démarches selon la situation de votre client.',
            'path' => '/outils/facturation-electronique-mayotte', 'updated' => '2026-12-18',
            'group' => 'business', 'regional' => true,
            'name' => 'Facturation électronique à Mayotte', 'label' => 'Facturation électronique à Mayotte',
            'title' => 'Facturation électronique à Mayotte – Guide pratique | Prokejem',
            'description' => 'Votre entreprise est à Mayotte ou travaille avec un client mahorais ? Identifiez les règles de facturation et les cas de transmission de données à vérifier.',
            'short' => 'Cas locaux et échanges avec la métropole.',
        ],
        'vat-calculator' => [
            'share_preview' => 'Affichez ensemble le montant HT, la TVA et le prix TTC avec un taux courant ou personnalisé.',
            'share' => 'Vous connaissez le prix TTC et cherchez le montant hors taxes ? Avec Prokejem, faites le calcul dans les deux sens, sans inscription.',
            'path' => '/outils/calculateur-tva', 'updated' => '2026-12-22',
            'group' => 'business',
            'name' => 'Calculateur de TVA HT et TTC', 'label' => 'Calculateur de TVA',
            'title' => 'Calculateur de TVA – Passer du HT au TTC et inversement | Prokejem',
            'description' => 'Calculez le prix hors taxes, la TVA et le prix TTC à partir de l’un des deux montants. Taux usuels et personnalisés, calcul immédiat sans compte.',
            'short' => 'Du HT au TTC et du TTC au HT.',
        ],
        'quote-to-invoice' => [
            'share_preview' => 'Avant de finaliser votre facture, vérifiez les dates de prestation et de paiement ainsi que les acomptes déjà versés.',
            'share' => 'Votre devis est accepté ? Reprenez les coordonnées du client et les prestations de votre devis Prokejem pour préparer la facture sans tout ressaisir.',
            'path' => '/outils/transformer-devis-en-facture', 'updated' => '2026-12-18',
            'group' => 'business', 'kind' => 'invoice', 'model' => 'facture',
            'name' => 'Transformer un devis en facture', 'label' => 'Du devis à la facture',
            'title' => 'Transformer un devis en facture en ligne | Prokejem',
            'description' => 'Reprenez les coordonnées du client et les lignes d’un devis Prokejem, vérifiez les dates et les acomptes, puis préparez votre facture sans double saisie.',
            'short' => 'Reprenez les lignes de votre devis.',
        ],
    ];

    // The Espace Pro presentation has its own public route outside /outils.
    public const SHARE_PAGES = self::PAGES + [
        'landing' => [
            'group' => 'create',
            'name' => 'Devis et factures en ligne',
            'share_preview' => 'De l’acceptation du devis en ligne aux relances des factures impayées, découvrez les outils de suivi de l’espace Pro.',
            'share' => 'Votre client a accepté le devis ? Avec Prokejem, transformez-le en facture et suivez le règlement au même endroit. Créez votre premier devis sans inscription.',
        ],
    ];

    /** Public routes only. Never reuse the current URL, which may contain a private document ID. */
    public static function shareUrl(string $key): string
    {
        return route($key === 'landing' ? 'quote-tool.landing' : 'tools.'.$key);
    }

    public static function documentPage(string $kind, mixed $source): string
    {
        return is_string($source) && (self::PAGES[$source]['kind'] ?? null) === $kind
            ? $source : 'create-'.$kind;
    }

    public static function items(?string $group = null): array
    {
        return array_filter(self::PAGES, static fn (array $page) =>
            isset($page['group']) && ($group === null || $page['group'] === $group)
        );
    }
}
