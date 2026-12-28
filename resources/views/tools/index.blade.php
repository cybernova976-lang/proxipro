@extends('tools.layout')
@if($tool === 'index')
    @push('head')
        <link rel="stylesheet" href="{{ asset('css/tools-resume.css') }}?v={{ filemtime(public_path('css/tools-resume.css')) }}">
        @vite('resources/js/pdf-form/hub.js')
    @endpush
@endif
@section('content')
    @php($converting = $tool === 'convert')
    <div class="hub-hero">
        <div>
            @if($converting)
                <h1>Convertir <span>un fichier</span></h1>
                <p>Choisissez ce que vous voulez obtenir. Pour réunir plusieurs photos dans un document, sélectionnez « Image en PDF ».</p>
            @else
                <h1>Devis, factures et <span>outils PDF</span></h1>
                <p>Créez un devis, passez à la facturation électronique ou remplissez un PDF depuis votre téléphone ou votre ordinateur.</p>
                <a class="hub-invoicing" href="{{ route('tools.e-invoicing') }}#calendrier">
                    <span>Facturation électronique en France <strong>Voir mes démarches</strong></span>
                    <span aria-hidden="true">→</span>
                </a>
            @endif
            @if($converting)
                <div class="benefits">Sur mobile et ordinateur</div>
            @endif
        </div>
        @include('tools.illustration')
    </div>
    @unless($converting)
        <nav class="tool-shortcuts" aria-label="Accès rapide aux outils de fichiers">
            @foreach(['scanner' => 'indigo', 'pdf-editor' => 'red', 'photo-editor' => 'teal', 'convert' => 'blue', 'compress' => 'purple'] as $key => $color)
                <a href="{{ route('tools.'.$key) }}">
                    @include('tools.icon', ['icon' => $key, 'color' => $color])
                    {{ $key === 'pdf-editor' ? 'Modifier un PDF' : \App\Support\ToolCatalog::PAGES[$key]['name'] }}
                </a>
            @endforeach
        </nav>
        @include('tools.resume-work')
    @endunless
    <section aria-labelledby="catalog-title">
        <div class="catalog-head">
            <h2 id="catalog-title">{{ $converting ? 'Conversions disponibles' : 'Documents et PDF' }}</h2>
            @unless($converting)
                <a class="biz-jump" href="#outils-pro">Modèles et calculs pro ↓</a>
                <label class="tool-search" hidden>
                    <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10.5" cy="10.5" r="7"/><path d="m16 16 6 6"/></svg>
                    <input type="search" id="tool-filter" aria-label="Rechercher un outil" placeholder="Rechercher un outil…" autocomplete="off">
                </label>
            @endunless
        </div>
        <div @class(['catalog-grid', 'conversion-grid' => $converting])>
            @foreach($items as $key => $entry)
                @continue($entry['group'] === 'business')
                @if($entry['group'] === 'create')
                    <article class="card template-card template-{{ $entry['model'] }}" data-search="{{ $entry['title'].' '.$entry['description'] }} modèle exemple">
                        @include('tools.model-preview', ['model' => $entry['model']])
                        <h3>
                            <a class="tool-card template-action" href="{{ route('tools.'.$key) }}">
                                {{ $entry['name'] }} <span aria-hidden="true">→</span>
                            </a>
                        </h3>
                    </article>
                @elseif($entry['group'] === 'guide')
                    <a class="card tool-card invoicing-card" href="{{ route('tools.'.$key) }}" data-search="facturation électronique France réforme calendrier 2026 2027 TPE PME micro-entreprise plateforme agréée Factur-X e-reporting obligation recevoir émettre envoi démarches clients Chorus Pro">
                        <div class="invoicing-art">@include('tools.invoicing-illustration')</div>
                        <div class="invoicing-copy">
                            <h3>{{ $entry['name'] }}</h3>
                            <p>Préparez vos Factur-X et suivez vos paiements.@if(config('einvoicing.controlled')) Envoi et réception via SUPER PDP après activation dans l’espace Pro.@endif</p>
                        </div>
                        <span class="template-action">Consulter le guide <span aria-hidden="true">→</span></span>
                    </a>
                @else
                    <a class="tool-card card" href="{{ route('tools.'.$key) }}" data-search="{{ $entry['title'].' '.$entry['description'] }}">
                        @include('tools.icon', ['icon' => $key, 'color' => $entry['color']])
                        <div><h3>{{ $entry['name'] }}</h3><p>{{ $entry['short'] }}</p></div>
                        <svg class="tool-arrow" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"><path d="M4 12h16m-7-7 7 7-7 7"/></svg>
                    </a>
                @endif
            @endforeach
        </div>
        <p id="tool-empty" role="status" hidden>Aucun outil trouvé. <button type="button" class="text-button">Afficher tous les outils</button></p>
    </section>
    @unless($converting)
        @include('tools.model-dialog')
        @include('tools.business-links')
        <p class="hub-documents">
            @auth
                <a href="{{ route('pro.dashboard') }}">Retrouver mes devis et mes factures dans mon espace pro →</a>
            @else
                <a href="{{ route('quote-tool.landing') }}">Découvrir les générateurs et le suivi des règlements →</a>
            @endauth
        </p>
    @endunless
    @if($converting)
        <section class="faq">
            <h2>Quel format choisir ?</h2>
            <details open>
                <summary>Je veux reprendre le texte d’un scan dans Word</summary>
                <p>Avec <a href="{{ route('tools.pdf-converter') }}">PDF en Word</a>, la reconnaissance optique de caractères (OCR) vous permet de relire et corriger le texte avant de créer le fichier DOCX. La disposition des colonnes et des tableaux peut changer. Pour corriger quelques mots sur la page, utilisez <a href="{{ route('tools.pdf-editor') }}">l’éditeur PDF</a>.</p>
            </details>
            <details>
                <summary>Je dois joindre plusieurs justificatifs en un seul fichier</summary>
                <p>Choisissez <a href="{{ route('tools.image-pdf') }}">Image en PDF</a>, sélectionnez les photos et classez-les dans l’ordre souhaité. Chaque image occupe une page. Si le site de dépôt limite les pièces jointes à 2 Mo, ouvrez <a href="{{ route('tools.compress') }}">Compresser un fichier</a> et choisissez cette taille maximale.</p>
            </details>
            <details>
                <summary>Je veux une image pour une présentation ou un site web</summary>
                <p>Utilisez le JPG pour une photo, le PNG pour du texte fin ou un logo transparent et le WebP pour le web. Vous pouvez <a href="{{ route('tools.word-image') }}">convertir un document Word en image</a>, <a href="{{ route('tools.pdf-image') }}">extraire une page de PDF</a> ou <a href="{{ route('tools.image-converter') }}">changer le format d’une image</a>. Pour ajouter une légende, choisissez <a href="{{ route('tools.photo-editor') }}">Modifier une photo</a>.</p>
            </details>
        </section>
    @else
        <section class="catalog-guide">
            <h2>Quel outil choisir ?</h2>
            <p>Pour corriger du texte en gardant la mise en page, ouvrez <a href="{{ route('tools.pdf-editor') }}">l’éditeur PDF</a>. Pour changer de format ou respecter une limite de taille, choisissez l’une des deux options ci-dessous.</p>
            <div>
                <a class="secondary" href="{{ route('tools.convert') }}">Convertir un fichier →</a>
                <a class="secondary" href="{{ route('tools.compress') }}">Compresser un fichier →</a>
            </div>
        </section>
        <section class="more-tools">
            <div><h2>Outils professionnels</h2><a href="{{ route('quote-tool.landing') }}">Découvrir l’espace pro →</a></div>
            <div><h2>Travaux et services</h2><a href="{{ route('demand.create') }}">Déposer une demande de service →</a></div>
            <div><h2>Annuaire des prestataires</h2><a href="{{ route('services.index') }}">Trouver un service par métier →</a></div>
        </section>
    @endif
@endsection
