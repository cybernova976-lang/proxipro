@extends('tools.layout')
@section('content')
    @php($converting = $tool === 'convert')
    <div class="hub-hero">
        <div>
            @if($converting)
                <h1>Convertir <span>un fichier</span></h1>
                <p>Choisissez un format de sortie pour votre document Word, votre PDF ou votre image. Vous pouvez aussi réunir plusieurs photos en un seul document.</p>
            @else
                <h1>Devis, factures et <span>outils PDF</span></h1>
                <p>Créez un devis ou une facture, convertissez un fichier Word, modifiez ou compressez un PDF ou une photo.</p>
            @endif
            <div class="benefits">
                <svg aria-hidden="true" width="18" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M12 2 3 6v5q1 7 9 11 8-4 9-11V6Z"/><path d="m8 12 3 3 5-6"/></svg>
                {{ $converting ? 'Gratuit · Sans inscription · Sur votre appareil' : 'Premier devis et première facture gratuits, sans inscription' }}
            </div>
        </div>
        @include('tools.illustration')
    </div>
    <section aria-labelledby="catalog-title">
        <div class="catalog-head">
            <h2 id="catalog-title">{{ $converting ? 'Conversions disponibles' : 'Documents et PDF' }}</h2>
            @unless($converting)
                <label class="tool-search" hidden>
                    <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10.5" cy="10.5" r="7"/><path d="m16 16 6 6"/></svg>
                    <input type="search" id="tool-filter" aria-label="Rechercher un outil" placeholder="Rechercher un outil…" autocomplete="off">
                </label>
            @endunless
        </div>
        <div @class(['catalog-grid', 'conversion-grid' => $converting])>
            @foreach($items as $key => $entry)
                <a class="tool-card card {{ $entry['group'] === 'create' ? 'commercial-card' : '' }}" href="{{ route('tools.'.$key) }}" data-search="{{ $entry['title'].' '.$entry['description'] }}">
                    @include('tools.icon', ['icon' => $key, 'color' => $entry['color']])
                    <div><h3>{{ $entry['name'] }}</h3><p>{{ $entry['short'] }}</p>
                        @if($entry['group'] === 'create')<small>Premier PDF offert · 7 jours d’essai sans carte</small>@endif
                    </div>
                    <svg class="tool-arrow" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"><path d="M4 12h16m-7-7 7 7-7 7"/></svg>
                </a>
            @endforeach
        </div>
        <p id="tool-empty" role="status" hidden>Aucun outil trouvé. <button type="button" class="text-button">Afficher tous les outils</button></p>
    </section>
    @unless($converting)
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
                <p>Choisissez <a href="{{ route('tools.image-pdf') }}">Image en PDF</a>, sélectionnez les photos et classez-les dans l’ordre souhaité. Chaque image occupe une page. Si le résultat dépasse la limite de votre messagerie, vous pouvez ensuite <a href="{{ route('tools.pdf-compressor') }}">compresser le PDF</a>.</p>
            </details>
            <details>
                <summary>Je veux une image pour une présentation ou un site web</summary>
                <p>Utilisez le JPG pour une photo, le PNG pour du texte fin ou un logo transparent et le WebP pour le web. Vous pouvez <a href="{{ route('tools.word-image') }}">convertir un document Word en image</a>, <a href="{{ route('tools.pdf-image') }}">extraire une page de PDF</a> ou <a href="{{ route('tools.image-converter') }}">changer le format d’une image</a>.</p>
            </details>
        </section>
    @else
        <section class="catalog-guide">
            <h2>Quel outil choisir ?</h2>
            <p>Pour corriger du texte en gardant la mise en page, choisissez <a href="{{ route('tools.pdf-editor') }}">Modifier un PDF scanné</a>. Pour changer de format ou respecter une limite de taille, choisissez l’une des deux options ci-dessous.</p>
            <div>
                <a class="secondary" href="{{ route('tools.convert') }}">Convertir un fichier →</a>
                <a class="secondary" href="{{ route('tools.compress') }}">Compresser un fichier →</a>
            </div>
        </section>
        <section class="more-tools">
            <div><h2>Outils professionnels</h2><a href="{{ route('quote-tool.landing') }}">Découvrir l’espace pro →</a></div>
            <div><h2>Travaux et services</h2><a href="{{ route('demand.create') }}">Déposer une demande de service →</a></div>
        </section>
    @endif
@endsection
