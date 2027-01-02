@php
    // A tool can belong to several filters while keeping a single link in the grid.
    $filters = ['all' => 'Tous', 'pdf' => 'PDF', 'photos' => 'Photos', 'convert' => 'Convertir', 'compress' => 'Compresser', 'pro' => 'Devis et factures'];
    $cards = [
        'scanner' => ['pdf photos', 'Numérisez vos documents et classez les pages dans un seul PDF.'],
        'image-pdf' => ['pdf photos convert', 'Réunissez vos photos JPG, PNG ou WebP dans un PDF.', 'Photos en PDF'],
        'pdf-editor' => ['pdf', 'Corrigez du texte et remplacez des images, même sur un scan.', 'Modifier un PDF'],
        'pdf-form' => ['pdf', 'Complétez un formulaire, cochez les cases et ajoutez votre signature.', 'Remplir et signer'],
        'photo-editor' => ['photos', 'Recadrez, détourez ou annotez une photo.'],
        'pdf-compressor' => ['pdf compress', 'Réduisez la taille de votre PDF pour l’envoyer plus facilement.'],
        'pdf-converter' => ['pdf convert', 'Récupérez le texte d’un PDF ou d’un scan dans Word.'],
        'pdf-image' => ['pdf photos convert', 'Enregistrez une page en JPG ou PNG.'],
        'word-image' => ['photos convert', 'Transformez les pages d’un document Word en images.'],
        'image-converter' => ['photos convert', 'Passez du JPG au PNG ou au WebP et inversement.'],
        'image-compressor' => ['photos compress', 'Allégez une photo en choisissant la taille à atteindre.'],
        'convert' => ['convert', 'Retrouvez toutes les conversions entre PDF, Word et images.'],
        'compress' => ['compress', 'Choisissez un poids maximal pour un PDF ou une photo.'],
        'create-quote' => ['pro', 'Chiffrez vos prestations et préparez un devis personnalisé.'],
        'create-invoice' => ['pro', 'Calculez la TVA et éditez votre facture à partir d’un modèle.'],
        'e-invoicing' => ['pro', 'Consulter le guide pour préparer et envoyer vos factures électroniques.'],
    ];
@endphp
<header class="catalog-intro">
    <h1>PDF, photos et <span>documents pro</span></h1>
    <p>Scannez, modifiez et convertissez vos fichiers. Créez vos devis et factures en ligne.</p>
</header>
@include('tools.resume-work')
<div class="catalog-bar" hidden>
    <div role="group" aria-label="Filtrer par catégorie">
        @foreach($filters as $category => $label)
            <button type="button" data-category="{{ $category }}" aria-pressed="{{ $category === 'all' ? 'true' : 'false' }}">{{ $label }}</button>
        @endforeach
    </div>
    <label class="tool-search">
        <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10.5" cy="10.5" r="7"/><path d="m16 16 6 6"/></svg>
        <input type="search" id="tool-filter" aria-label="Rechercher un outil" placeholder="Rechercher un outil" autocomplete="off">
    </label>
</div>
<nav class="tool-shortcuts" aria-label="Documents et PDF">
    @foreach($cards as $key => $card)
        @php
            $entry = \App\Support\ToolCatalog::PAGES[$key];
            $name = $card[2] ?? $entry['name'];
            $model = $entry['model'] ?? null;
            $keywords = match ($key) {
                'scanner' => 'numériser en série assembler regrouper réunir rassembler plusieurs documents photos pièce identité',
                'image-pdf' => 'assembler fusionner regrouper rassembler plusieurs photos',
                'e-invoicing' => 'réforme calendrier 2026 2027 TPE PME micro-entreprise e-reporting obligation recevoir émettre envoi démarches clients Chorus Pro',
                'photo-editor' => 'annoter flouter détourer bulles flèches numéros loupes capture écran PNG JPG WebP',
                default => $model ? 'modèle exemple' : '',
            };
            $search = $entry['title'].' '.($entry['short'] ?? '').' '.$keywords;
            if (! in_array($key, ['photo-editor', 'convert', 'compress'])) {
                $search .= ' '.$entry['description'];
            }
        @endphp
        @if($model)
            <article class="catalog-item template-card template-{{ $model }}" data-groups="{{ $card[0] }}" data-search="{{ $search }}">
                @include('tools.catalog-icon', ['icon' => $key])
                @include('tools.model-preview', ['model' => $model])
                <h2><a class="tool-card template-action" href="{{ route('tools.'.$key) }}">{{ $name }}</a></h2>
                <p>{{ $card[1] }}</p>
            </article>
        @else
            <a @class(['catalog-item', 'tool-card', 'invoicing-card' => $key === 'e-invoicing'])
               href="{{ route('tools.'.$key) }}" data-groups="{{ $card[0] }}" data-search="{{ $search }}">
                @include('tools.catalog-icon', ['icon' => $key])
                <h2>{{ $name }}</h2>
                <p>{{ $card[1] }}</p>
            </a>
        @endif
    @endforeach
</nav>
<p id="tool-empty" role="status" hidden>Aucun outil trouvé. <button type="button" class="text-button">Afficher tous les outils</button></p>
