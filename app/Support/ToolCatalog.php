<?php

namespace App\Support;

final class ToolCatalog
{
    // One entry per public URL. The same list drives routing, menus, metadata and the sitemap.
    // The card heading, link title, preview and outgoing message can all appear together.
    public const PAGES = [
        'index' => [
            'card_title' => 'Essayez l’outil intuitif de création de devis et facture',
            'card_benefit' => '+ outil d’édition PDF',
            'share_title' => 'Prokejem Outils',
            'share_preview' => 'Après activation, envoyez et recevez vos factures électroniques depuis Prokejem via SUPER PDP, plateforme agréée par l’État.',
            'share' => 'Préparez un devis, transformez-le en facture ou modifiez un PDF sur Prokejem, depuis votre téléphone ou votre ordinateur.',
            'path' => '/outils', 'updated' => '2027-01-02',
            'name' => 'Prokejem Outils',
            'title' => 'Devis, factures et outils PDF, Word et photo | Prokejem Outils',
            'description' => 'Créez des devis et des factures en ligne, passez à la facturation électronique avec SUPER PDP, remplissez vos formulaires PDF et retouchez vos photos.',
        ],
        'convert' => [
            'card_title' => 'Convertisseur de fichiers',
            'share_title' => 'Passez du PDF à Word ou à l’image',
            'share_preview' => 'Sans logiciel à installer.',
            'share' => 'Avec Prokejem, changez le format de vos documents ou réunissez plusieurs photos en un seul PDF.',
            'path' => '/outils/convertir-fichier', 'updated' => '2026-12-18',
            'name' => 'Convertir un fichier',
            'title' => 'Convertir un fichier en ligne gratuitement | Prokejem',
            'description' => 'Passez du PDF à Word, de Word à une image ou de plusieurs photos à un seul PDF. Choisissez le format de sortie et convertissez sans inscription.',
        ],
        'compress' => [
            'card_title' => 'Compression de fichiers',
            'share_title' => 'Allégez vos PDF et vos photos',
            'share_preview' => 'Fixez la taille en Ko ou en Mo.',
            'share' => 'Avec Prokejem, comparez le résultat à l’original avant d’envoyer votre fichier en pièce jointe.',
            'path' => '/outils/compresser-fichier', 'updated' => '2026-12-18',
            'name' => 'Compresser un fichier',
            'title' => 'Compresser un fichier gratuitement en ligne | Prokejem',
            'description' => 'Réduisez le poids d’un PDF ou d’une image JPG, PNG ou WebP. Choisissez une taille maximale ou réglez la qualité, puis comparez les deux versions sans inscription.',
        ],
        'create-quote' => [
            'card_title' => 'Devis en ligne',
            'card_benefit' => 'Enregistrez l’accord du client et passez à la facture',
            'share_title' => 'Faites accepter vos devis en ligne',
            'share_preview' => 'Transformez le devis accepté en facture.',
            'share' => 'Indiquez vos prestations et vos tarifs sur Prokejem, puis partagez le devis avec votre client.',
            'path' => '/outils/creer-devis', 'updated' => '2026-12-25', 'model' => 'devis',
            'name' => 'Créer un devis',
            'title' => 'Créer un devis en ligne avec un modèle PDF | Prokejem',
            'description' => 'Créez un devis personnalisé en ligne. Ajoutez vos prestations, la durée de validité et un acompte. Téléchargez votre devis au format PDF.',
            'group' => 'create', 'kind' => 'quote', 'color' => 'indigo',
            'short' => 'Chiffrez vos prestations et téléchargez le devis en PDF.',
        ],
        'create-invoice' => [
            'card_title' => 'Facture en ligne',
            'card_benefit' => 'Calculez la TVA et suivez les paiements',
            'share_title' => 'Créez votre facture avec Prokejem',
            'share_preview' => 'Les montants se calculent automatiquement.',
            'share' => 'Ajoutez vos prestations et vos tarifs sur Prokejem, puis téléchargez votre facture en PDF.',
            'path' => '/outils/creer-facture', 'updated' => '2026-12-25', 'model' => 'facture',
            'name' => 'Créer une facture',
            'title' => 'Créer une facture en ligne avec un modèle PDF | Prokejem',
            'description' => 'Créez une facture en ligne, calculez les montants HT, la TVA et le total TTC. Vérifiez les mentions et téléchargez votre facture au format PDF.',
            'group' => 'create', 'kind' => 'invoice', 'color' => 'teal',
            'short' => 'Calculez la TVA et préparez une facture PDF. Passez à Factur-X dans l’espace Pro.',
        ],
        'e-invoicing' => [
            'card_title' => 'Facturation électronique',
            'card_benefit' => 'Envoi et réception via SUPER PDP après activation',
            'share_title' => 'Facturation électronique avec Prokejem',
            'share_preview' => 'Envoi et réception via SUPER PDP après activation.',
            'share' => 'Découvrez comment créer, envoyer et recevoir une facture électronique avec Prokejem, étape par étape.',
            'path' => '/outils/facturation-electronique', 'updated' => '2026-12-25',
            'name' => 'Facturation électronique',
            'title' => 'Facturation électronique en France avec SUPER PDP | Prokejem',
            'description' => 'Préparez vos factures Factur-X dans Prokejem. Après activation, envoyez et recevez vos factures via SUPER PDP. Suivez chaque étape et consultez vos échéances.',
            'group' => 'guide',
        ],
        'scanner' => [
            'card_title' => 'Scanner un document',
            'card_lines' => ['2 photos,', '1 seule page'],
            'card_alt' => 'Avant, deux photos du recto et du verso d’une carte d’identité fictive. Après, les deux faces réunies sur une seule page A4.',
            'share_title' => 'Recto et verso sur une seule page',
            'share_preview' => 'On dirait un vrai scan… avec seulement deux photos !',
            'share' => 'Essayez ce scanner magique ! Il réunit le recto et le verso de votre pièce d’identité sur une seule page PDF.',
            'path' => '/outils/scanner-document', 'updated' => '2027-01-02',
            'name' => 'Scanner un document',
            'title' => 'Scanner un document en PDF ou JPG gratuitement | Prokejem',
            'description' => 'Scannez et classez jusqu’à 10 pages dans un seul PDF. Redressez vos photos, exportez une page en JPG ou réunissez le recto et le verso d’une carte sur A4.',
            'group' => 'edit', 'color' => 'indigo',
            'short' => 'Scannez plusieurs pages et rassemblez-les dans un seul PDF.',
        ],
        'pdf-form' => [
            'card_title' => 'Formulaires et PDF scannés',
            'card_lines' => ['Essayez ces outils', 'pour remplir vos formulaires', 'ou modifier des fichiers PDF'],
            'share_title' => 'Vos outils PDF sur mobile et ordinateur',
            'share_preview' => 'L’OCR reconnaît le texte de vos documents scannés.',
            'share' => 'Remplissez un formulaire PDF et modifiez vos PDF scannés en préservant la qualité visuelle et la mise en page grâce à la technologie OCR.',
            'path' => '/outils/remplir-formulaire-pdf', 'updated' => '2026-12-25',
            'name' => 'Remplir un formulaire PDF',
            'title' => 'Remplir et signer un formulaire PDF en ligne | Prokejem',
            'description' => 'Remplissez, cochez et signez un formulaire PDF sur téléphone ou ordinateur. Modifiez aussi le texte de vos PDF scannés en conservant la mise en page.',
            'group' => 'edit', 'color' => 'indigo',
            'short' => 'Écrire, cocher des cases et signer un PDF ou une photo.',
        ],
        'pdf-editor' => [
            'card_title' => 'Éditeur PDF efficace',
            'share_title' => 'Modifiez vos PDF, même scannés',
            'share_preview' => 'Corrigez le texte en gardant la mise en page.',
            'share' => 'Avec Prokejem, corrigez le texte directement dans votre PDF en conservant la mise en page.',
            'path' => '/outils/modifier-pdf', 'updated' => '2026-12-25',
            'name' => 'Éditeur PDF efficace',
            'title' => 'Éditeur PDF efficace – Modifier un PDF en ligne | Prokejem Outils',
            'description' => 'Corrigez le texte d’un PDF, même scanné, en conservant la mise en page. Remplacez une image ou signez votre document.',
            'group' => 'edit', 'color' => 'red',
            'short' => 'Modifier le texte d’un PDF, même scanné.',
        ],
        'photo-editor' => [
            'card_title' => 'Éditeur photo',
            'share_title' => 'Détourez et retouchez vos photos',
            'share_preview' => 'Export en JPG, PNG, WebP ou PDF.',
            'share' => 'Avec Prokejem, effacez un objet, floutez un détail ou ajoutez du texte directement sur votre photo.',
            'path' => '/outils/modifier-photo', 'updated' => '2026-12-19',
            'name' => 'Modifier une photo',
            'title' => 'Modifier une photo et son texte en ligne gratuitement | Prokejem',
            'description' => 'Annotez vos photos avec des flèches, bulles, numéros et loupes. Recadrez, détourez, floutez et exportez en PNG, JPG, WebP ou PDF.',
            'group' => 'edit', 'color' => 'teal',
            'short' => 'Recadrer, dessiner, détourer une photo ou annoter une capture d’écran.',
        ],
        'pdf-converter' => [
            'card_title' => 'PDF en Word',
            'share_title' => 'Récupérez le texte d’un scan',
            'share_preview' => 'Fichier Word modifiable.',
            'share' => 'Avec Prokejem, transformez une photo ou un PDF en document Word sans tout retaper.',
            'path' => '/outils/pdf-en-word',
            'name' => 'PDF en Word',
            'title' => 'Convertir un PDF en Word modifiable avec OCR gratuit | Prokejem',
            'description' => 'Transformez un PDF scanné ou une photo en document Word modifiable (.docx). Relisez le texte reconnu en français ou en anglais avant le téléchargement.',
            'group' => 'convert', 'color' => 'blue',
            'short' => 'Récupérer le texte d’un PDF ou d’une photo dans un document Word.',
        ],
        'word-image' => [
            'card_title' => 'Word en image',
            'share_title' => 'Une page Word prête à partager',
            'share_preview' => 'Formats JPG et PNG.',
            'share' => 'Avec Prokejem, exportez une page de votre document Word ou toutes les pages en une seule fois.',
            'path' => '/outils/word-en-image',
            'name' => 'Word en image',
            'title' => 'Convertir un document Word en image JPG ou PNG | Prokejem',
            'description' => 'Transformez un fichier Word DOCX ou DOC en images JPG ou PNG. Prévisualisez chaque page et téléchargez une image ou toutes les pages en ZIP, sans inscription.',
            'group' => 'convert', 'color' => 'blue',
            'short' => 'Enregistrer une page Word en JPG ou PNG, ou toutes les pages dans un ZIP.',
        ],
        'pdf-compressor' => [
            'card_title' => 'Compression PDF',
            'share_title' => 'Réduisez le poids de vos PDF',
            'share_preview' => 'Choisissez la taille à viser.',
            'share' => 'Avec Prokejem, ajustez la qualité des scans et vérifiez la lisibilité du PDF avant de le télécharger.',
            'path' => '/outils/compresser-pdf', 'updated' => '2026-12-18',
            'name' => 'Compresser un PDF',
            'title' => 'Compresser un PDF scanné en ligne gratuitement | Prokejem',
            'description' => 'Allégez un PDF volumineux contenant des scans ou des images. Choisissez la qualité des pages et comparez la taille avant de télécharger la copie.',
            'group' => 'compress', 'color' => 'purple',
            'short' => 'Viser une taille maximale ou régler la qualité d’un document scanné.',
        ],
        'image-pdf' => [
            'card_title' => 'Photos en PDF',
            'share_title' => 'Un seul fichier pour vos justificatifs',
            'share_preview' => 'Photos JPG, PNG et WebP.',
            'share' => 'Avec Prokejem, classez vos photos dans le bon ordre et créez un PDF prêt à envoyer.',
            'path' => '/outils/image-en-pdf',
            'name' => 'Image en PDF',
            'title' => 'Convertir des images JPG, PNG ou WebP en PDF | Prokejem',
            'description' => 'Réunissez plusieurs photos JPG, PNG ou WebP dans un PDF. Organisez les pages dans le bon ordre et téléchargez le document sans envoyer vos images.',
            'group' => 'convert', 'color' => 'orange',
            'short' => 'Réunir une ou plusieurs photos dans un seul fichier PDF.',
        ],
        'pdf-image' => [
            'card_title' => 'PDF en image',
            'share_title' => 'Extrayez la page de votre choix',
            'share_preview' => 'Aucune capture d’écran nécessaire.',
            'share' => 'Avec Prokejem, enregistrez une page en JPG ou PNG et gardez le reste du document privé.',
            'path' => '/outils/pdf-en-image',
            'name' => 'PDF en image',
            'title' => 'Convertir une page PDF en image JPG ou PNG | Prokejem',
            'description' => 'Choisissez une page de votre PDF, prévisualisez-la et enregistrez-la au format JPG ou PNG pour l’insérer dans un autre document.',
            'group' => 'convert', 'color' => 'pink',
            'short' => 'Extraire une page de votre PDF au format JPG ou PNG.',
        ],
        'image-converter' => [
            'card_title' => 'Convertisseur d’images',
            'share_title' => 'Changez le format de vos photos',
            'share_preview' => 'JPG, PNG et WebP.',
            'share' => 'Avec Prokejem, convertissez votre image au format demandé sans modifier l’original.',
            'path' => '/outils/convertir-image',
            'name' => 'Convertir une image',
            'title' => 'Convertir une image en JPG, PNG ou WebP en ligne | Prokejem',
            'description' => 'Passez du JPG au PNG, du PNG au JPG ou créez une image WebP. Vérifiez le format et les dimensions de la copie avant le téléchargement.',
            'group' => 'convert', 'color' => 'cyan',
            'short' => 'Changer le format d’une photo entre JPG, PNG et WebP.',
        ],
        'image-compressor' => [
            'card_title' => 'Compression photo',
            'share_title' => 'Adaptez votre photo au poids autorisé',
            'share_preview' => 'Réglez la taille et la qualité.',
            'share' => 'Avec Prokejem, allégez une photo pour la joindre à un formulaire sans la recadrer.',
            'path' => '/outils/compresser-image', 'updated' => '2026-12-18',
            'name' => 'Compresser une image',
            'title' => 'Compresser une image JPG, PNG ou WebP en ligne | Prokejem',
            'description' => 'Réduisez le poids d’une photo avec un réglage de qualité et de dimensions. Comparez la taille des fichiers et téléchargez la version allégée.',
            'group' => 'compress', 'color' => 'indigo',
            'short' => 'Choisir une taille maximale ou réduire le poids d’une photo avant l’envoi.',
        ],
        'micro-invoice' => [
            'card_title' => 'Facture auto-entrepreneur',
            'share_title' => 'Créez votre facture',
            'share_preview' => 'SIRET, statut et TVA pas à pas.',
            'share' => 'Avec Prokejem, détaillez vos prestations et téléchargez une facture PDF adaptée à votre micro-entreprise.',
            'path' => '/outils/facture-auto-entrepreneur', 'updated' => '2026-12-18',
            'group' => 'business', 'kind' => 'invoice', 'model' => 'facture',
            'name' => 'Créer une facture auto-entrepreneur', 'label' => 'Facture auto-entrepreneur',
            'title' => 'Facture auto-entrepreneur en ligne – Modèle PDF | Prokejem',
            'description' => 'Préparez une facture de micro-entrepreneur avec votre SIRET, votre identité EI et votre régime de TVA. Vérifiez le montant et téléchargez le PDF.',
            'short' => 'Identité EI et choix du régime de TVA.',
        ],
        'work-quote' => [
            'card_title' => 'Devis de travaux',
            'share_title' => 'Chiffrez chaque poste du chantier',
            'share_preview' => 'Main-d’œuvre, matériaux et déplacements.',
            'share' => 'Avec Prokejem, détaillez vos prix et vos délais dans un devis clair pour votre client.',
            'path' => '/outils/devis-travaux', 'updated' => '2026-12-18',
            'group' => 'business', 'kind' => 'quote', 'model' => 'devis',
            'name' => 'Créer un devis de travaux', 'label' => 'Devis de travaux',
            'title' => 'Créer un devis de travaux en ligne – Modèle artisan | Prokejem',
            'description' => 'Chiffrez un chantier par poste, séparez la main-d’œuvre et les fournitures et précisez le lieu, les délais, les déplacements et la gestion des déchets.',
            'short' => 'Main-d’œuvre, matériaux et chantier.',
        ],
        'no-vat-invoice' => [
            'card_title' => 'Facture sans TVA',
            'share_title' => 'Choisissez le motif adapté',
            'share_preview' => 'Modèle à remplir en ligne.',
            'share' => 'Avec Prokejem, vérifiez la mention à faire figurer sur votre facture sans TVA avant de créer le PDF.',
            'path' => '/outils/facture-sans-tva', 'updated' => '2026-12-22',
            'group' => 'business', 'kind' => 'invoice', 'model' => 'facture',
            'name' => 'Modèle de facture sans TVA', 'label' => 'Facture sans TVA',
            'title' => 'Modèle de facture sans TVA à remplir en ligne | Prokejem',
            'description' => 'Établissez une facture sans TVA en choisissant le motif adapté. Vérifiez les lignes à 0 %, la mention à faire figurer et le montant à régler.',
            'short' => 'Taux zéro et motif à vérifier.',
        ],
        'deposit-invoice' => [
            'card_title' => 'Facture d’acompte',
            'share_title' => 'Calculez l’avance et le solde',
            'share_preview' => 'TVA répartie par taux.',
            'share' => 'Indiquez le montant du contrat et le pourcentage demandé. Prokejem calcule l’acompte à facturer.',
            'path' => '/outils/facture-acompte', 'updated' => '2026-12-18',
            'group' => 'business', 'kind' => 'invoice', 'model' => 'facture',
            'name' => 'Créer une facture d’acompte', 'label' => 'Facture d’acompte',
            'title' => 'Créer une facture d’acompte – Calcul et PDF | Prokejem',
            'description' => 'Renseignez le montant du contrat et le pourcentage demandé. Calculez la part de TVA par taux, le montant de l’acompte et le solde indicatif.',
            'short' => 'Calcul par taux et solde à prévoir.',
        ],
        'service-quote' => [
            'card_title' => 'Devis de prestation',
            'share_title' => 'Présentez vos tarifs et vos délais',
            'share_preview' => 'À l’heure, à la journée ou au forfait.',
            'share' => 'Avec Prokejem, indiquez ce que comprend votre prestation et ce que le client recevra.',
            'path' => '/outils/devis-prestation-de-service', 'updated' => '2026-12-18',
            'group' => 'business', 'kind' => 'quote', 'model' => 'devis',
            'name' => 'Créer un devis de prestation de service', 'label' => 'Devis de prestation de service',
            'title' => 'Devis de prestation de service en ligne – Modèle PDF | Prokejem',
            'description' => 'Préparez votre devis au forfait, à l’heure ou à la journée. Détaillez les livrables, les délais et le périmètre de votre prestation avant de générer le PDF.',
            'short' => 'Tarif horaire, journalier ou forfait.',
        ],
        'mayotte-invoicing' => [
            'card_title' => 'Facturer à Mayotte',
            'share_title' => 'Identifiez vos démarches',
            'share_preview' => 'Ventes locales et clients en métropole.',
            'share' => 'Avec Prokejem, vérifiez comment facturer selon le lieu de la prestation et le type de client.',
            'path' => '/outils/facturation-electronique-mayotte', 'updated' => '2026-12-18',
            'group' => 'business', 'regional' => true,
            'name' => 'Facturation électronique à Mayotte', 'label' => 'Facturation électronique à Mayotte',
            'title' => 'Facturation électronique à Mayotte – Guide pratique | Prokejem',
            'description' => 'Votre entreprise est à Mayotte ou travaille avec un client mahorais ? Identifiez les règles de facturation et les cas de transmission de données à vérifier.',
            'short' => 'Cas locaux et échanges avec la métropole.',
        ],
        'vat-calculator' => [
            'card_title' => 'Calculateur de TVA',
            'share_title' => 'Passez du HT au TTC et inversement',
            'share_preview' => 'Taux courants ou personnalisés.',
            'share' => 'Entrez un prix sur Prokejem pour obtenir immédiatement le montant HT, la TVA et le total TTC.',
            'path' => '/outils/calculateur-tva', 'updated' => '2026-12-22',
            'group' => 'business',
            'name' => 'Calculateur de TVA HT et TTC', 'label' => 'Calculateur de TVA',
            'title' => 'Calculateur de TVA – Passer du HT au TTC et inversement | Prokejem',
            'description' => 'Calculez le prix hors taxes, la TVA et le prix TTC à partir de l’un des deux montants. Taux usuels et personnalisés, calcul immédiat sans compte.',
            'short' => 'Du HT au TTC et du TTC au HT.',
        ],
        'quote-to-invoice' => [
            'card_title' => 'Du devis à la facture',
            'share_title' => 'Évitez la double saisie',
            'share_preview' => 'À partir d’un devis Prokejem accepté.',
            'share' => 'Reprenez les coordonnées du client et les prestations du devis, puis vérifiez les acomptes déjà versés.',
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
            'card_title' => 'Vos devis et factures',
            'card_benefit' => 'Suivez les paiements et relancez vos clients',
            'share_title' => 'Du devis accepté à la facture réglée',
            'share_preview' => 'Retrouvez vos devis et factures au même endroit.',
            'share' => 'Avec Prokejem, faites accepter vos devis en ligne, créez les factures et relancez vos clients.',
        ],
    ];

    // Regional advice remains available under "Outre-mer" in the national guide.
    public const DIRECTORY = [
        'PDF et Word' => ['pdf-editor', 'pdf-form', 'pdf-converter', 'pdf-image', 'pdf-compressor', 'word-image'],
        'Photos et fichiers' => ['scanner', 'photo-editor', 'image-pdf', 'image-converter', 'image-compressor', 'convert', 'compress'],
        'Devis et factures' => ['create-quote', 'work-quote', 'service-quote', 'quote-to-invoice', 'create-invoice', 'deposit-invoice'],
        'Outils pro' => ['vat-calculator', 'micro-invoice', 'no-vat-invoice', 'e-invoicing', 'landing'],
    ];

    /** The two most useful next actions come first on small screens. */
    public static function shortcuts(string $tool): array
    {
        return match ($tool) {
            'pdf-editor' => ['pdf-form', 'pdf-converter', 'photo-editor', 'pdf-compressor'],
            'pdf-form' => ['pdf-editor', 'image-pdf', 'pdf-compressor', 'pdf-converter'],
            'scanner' => ['pdf-form', 'pdf-editor', 'pdf-compressor', 'image-pdf'],
            'photo-editor' => ['pdf-editor', 'scanner', 'image-pdf', 'image-compressor'],
            'image-pdf' => ['scanner', 'photo-editor', 'pdf-form', 'pdf-compressor'],
            'pdf-image' => ['pdf-editor', 'photo-editor', 'image-pdf', 'image-compressor'],
            'image-converter', 'image-compressor' => ['photo-editor', 'image-pdf', 'pdf-image', 'pdf-editor'],
            'word-image' => ['pdf-converter', 'photo-editor', 'image-pdf', 'image-compressor'],
            'pdf-converter' => ['pdf-editor', 'word-image', 'pdf-form', 'pdf-image'],
            'convert', 'compress', 'pdf-compressor' => ['pdf-editor', 'pdf-form', 'photo-editor', 'image-pdf'],
            'create-quote', 'work-quote', 'service-quote' => ['create-invoice', 'vat-calculator', 'quote-to-invoice', 'pdf-form'],
            'create-invoice', 'micro-invoice', 'no-vat-invoice', 'deposit-invoice', 'quote-to-invoice'
                => ['create-quote', 'vat-calculator', 'e-invoicing', 'pdf-form'],
            'landing' => ['vat-calculator', 'pdf-form', 'quote-to-invoice', 'e-invoicing'],
            default => ['create-quote', 'create-invoice', 'pdf-editor', 'pdf-form'],
        };
    }

    public static function shareImage(string $key): string
    {
        if (! isset(self::SHARE_PAGES[$key])) {
            throw new \InvalidArgumentException('Page de partage inconnue.');
        }

        $path = 'images/outils/partage/'.$key.'.jpg';

        // A deployment changes the timestamps of every asset, even when the card is identical.
        return asset($path).'?v='.hash_file('crc32b', public_path($path));
    }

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
