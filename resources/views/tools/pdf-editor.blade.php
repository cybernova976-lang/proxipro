@extends('tools.layout')
@section('title', 'Modifier un PDF scanné en ligne gratuitement | Prokejem Outils')
@section('description', 'Corrigez du texte sur un PDF scanné, ajoutez des informations à un formulaire et enregistrez une copie en PDF. Traitement sur votre appareil, sans inscription.')
@section('crumb', 'Modifier un PDF')
@push('head')
    <link rel="stylesheet" href="{{ asset('css/pdf-editor.css') }}?v={{ filemtime(public_path('css/pdf-editor.css')) }}">
    @vite('resources/js/pdf-editor/index.js')
@endpush
@section('content')
    <div id="intro-editor">
        <div class="intro">
            <h1>Modifier un <span>PDF scanné</span></h1>
            <p>Corrigez un passage ou remplissez un formulaire sur la page d’origine. Gardez les images, les tableaux et la mise en page de votre scan.</p>
        </div>
        <section class="card converter" aria-label="Ouvrir un PDF">
            <noscript>Activez JavaScript pour ouvrir le PDF sur votre appareil.</noscript>
            <div id="notice" role="alert" hidden></div>
            <input id="document-file" type="file" accept=".pdf,application/pdf" hidden>
            <div class="drop" id="drop">
                @include('tools.edit-symbol')
                <button class="primary" type="button" id="browse" disabled>
                    <svg aria-hidden="true" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V3m-6 6 6-6 6 6M4 15v4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4"/></svg>
                    Ouvrir mon PDF
                </button>
                <span class="drag-help">ou déposez-le ici</span>
                <small>PDF · 20 Mo et 20 pages maximum</small>
            </div>
            <div class="sample"><button type="button" id="sample" data-url="{{ asset('exemples/exemple-scan.pdf') }}" disabled>Essayer avec un exemple</button></div>
            <p class="privacy">
                <svg aria-hidden="true" width="18" height="20" viewBox="0 0 18 20" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="2" y="8" width="14" height="10" rx="2"/><path d="M5 8V6a4 4 0 1 1 8 0v2M9 12v3"/></svg>
                Votre document reste sur votre appareil. Aucun envoi au serveur.
            </p>
        </section>
        <section class="faq">
            <h2>Comment modifier mon scan ?</h2>
            <p>Cliquez sur une ligne ou encadrez quelques mots. Vérifiez le texte proposé, tapez votre correction et choisissez « Appliquer ». Téléchargez ensuite votre copie PDF.</p>
            <details>
                <summary>Que devient le contenu d’origine ?</summary>
                <p>Seule la zone choisie est recouverte. Les pixels d’origine restent dans le fichier et peuvent être récupérés. N’utilisez pas cet outil pour dissimuler des données confidentielles. Une modification peut invalider une signature numérique.</p>
            </details>
            <details>
                <summary>Que faire si la reconnaissance se trompe ?</summary>
                <p>Vous pouvez saisir directement votre texte et ajuster son apparence. Un fond uni donne le meilleur résultat. L’outil ne reconstitue pas les motifs ou les traits recouverts par la sélection.</p>
            </details>
            <details>
                <summary>Je veux remplir une case vide</summary>
                <p>Choisissez « Ajouter » et touchez la case. Le texte s’inscrit sur fond transparent. Ajustez le cadre avec ses poignées.</p>
            </details>
        </section>
        <div class="related"><span>Besoin d’extraire le texte ?</span> <a href="{{ route('tools.pdf-converter') }}">Convertir en Word →</a></div>
    </div>
    <section id="editor" aria-label="Éditeur PDF" hidden>
        <div class="edit-bar">
            <div class="file-title"><strong id="filename" tabindex="-1"></strong><button id="close" class="text-button">Fermer</button></div>
            <div class="edit-history">
                <button id="undo" aria-label="Annuler la dernière modification" title="Annuler" disabled>↶</button>
                <button id="redo" aria-label="Rétablir la modification" title="Rétablir" disabled>↷</button>
            </div>
            <button id="download" class="primary" disabled>
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v13m-6-6 6 6 6-6M3 16v4h18v-4"/></svg>
                Télécharger le PDF
            </button>
        </div>
        <p id="feedback" role="status" hidden></p>
        <div class="desk">
            <div class="worktop card">
                <div class="toolbar" role="group" aria-label="Outils">
                    <button id="line" data-mode="line" aria-pressed="true" title="Modifier une ligne">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 21 5-1L21 7l-4-4L4 16ZM14 6l4 4M3 21h18"/></svg>Modifier
                    </button>
                    <button id="region" data-mode="region" aria-pressed="false" title="Délimiter une zone précise">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2" stroke-dasharray="4 4"/></svg>Encadrer
                    </button>
                    <button id="add" data-mode="add" aria-pressed="false" title="Écrire sur un fond transparent">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7V4h14v3M10 4v16m-3 0h6M19 11v6m-3-3h6"/></svg>Ajouter
                    </button>
                </div>
                <div class="view-controls">
                    <div class="pager"><button id="previous" aria-label="Page précédente">‹</button><span id="counter"></span><button id="next" aria-label="Page suivante">›</button></div>
                    <div><button id="minus" aria-label="Zoom arrière">−</button><button id="fit" title="Adapter à la largeur" aria-label="Adapter à la largeur">100 %</button><button id="plus" aria-label="Zoom avant">+</button></div>
                </div>
                <p id="instruction" role="status"></p>
                <div id="scroll" tabindex="0" role="region" aria-label="Page du PDF">
                    <div id="sheet" tabindex="0" role="group" aria-label="Sélection dans le PDF. Utilisez les flèches pour viser, puis Entrée.">
                        <div id="page-image"></div>
                        <span id="cursor" aria-hidden="true"></span>
                        <div id="patches"></div>
                        <div id="frame" hidden>
                            <canvas id="draft" hidden></canvas>
                            <span data-handle="nw"></span><span data-handle="ne"></span>
                            <span data-handle="se"></span><span data-handle="sw"></span>
                        </div>
                    </div>
                </div>
            </div>
            <aside class="card inspector" aria-label="Réglages et corrections">
                <div id="idle">
                    <h2>Mes modifications</h2>
                    <div id="history"></div>
                    <div id="guide">
                        <p><strong>1.</strong> Touchez le texte à corriger.</p>
                        <p><strong>2.</strong> Vérifiez votre correction sur la page.</p>
                        <p><strong>3.</strong> Appliquez-la et téléchargez le PDF.</p>
                    </div>
                </div>
                <div id="settings" hidden>
                    <h2 id="editing">Modifier le texte</h2>
                    <div class="comparison">
                        <small>Original</small><div id="original"></div>
                        <div id="after" hidden><small>Aperçu de la correction</small><canvas id="proof"></canvas></div>
                    </div>
                    <label for="text">Votre texte</label>
                    <textarea id="text" rows="2" maxlength="3000" spellcheck="true" placeholder="Saisissez votre texte ici"></textarea>
                    <small id="recognition" role="status"></small>
                    <label class="erase"><input id="erase" type="checkbox"> Effacer le texte de la zone</label>
                    <div class="style-row">
                        <select id="family" aria-label="Police">
                            <option value="sans">Arial</option>
                            <option value="serif">Times</option>
                            <option value="mono">Courier</option>
                        </select>
                        <input id="size" aria-label="Taille en points" title="Taille en points" type="number" step="0.5" min="3" max="144">
                        <button id="bold" aria-label="Gras" aria-pressed="false" title="Gras">G</button>
                    </div>
                    <div class="palette">
                        <label>Texte <input id="ink" type="color"></label>
                        <label id="paper-control">Fond <input id="paper" type="color"></label>
                    </div>
                    <small id="fit-message" role="status"></small>
                    <div class="decisions">
                        <button id="cancel" class="secondary">Annuler</button>
                        <button id="apply" class="primary">Appliquer</button>
                    </div>
                    <button id="remove" class="text-button" hidden>Retirer cette correction</button>
                    <small class="adjust">Déplacez le cadre ou tirez ses coins pour ajuster la zone.</small>
                </div>
                <small class="caution">Les corrections recouvrent l’original, qui reste récupérable. Pour protéger des données confidentielles, utilisez un outil de caviardage.</small>
            </aside>
        </div>
    </section>
@endsection
