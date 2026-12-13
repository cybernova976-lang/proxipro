@extends('tools.layout')
@section('title', 'Convertir un PDF scanné en Word modifiable gratuitement | Prokejem Outils')
@section('description', 'Transformez un PDF scanné ou une photo en document Word modifiable (.docx). Reconnaissance de texte en français et anglais, relecture et téléchargement sans inscription.')
@push('head')
    @vite('resources/js/pdf-word/index.js')
@endpush
@section('content')
    <div class="intro">
        <h1>Convertir un PDF scanné <span>en Word</span></h1>
        <p>Récupérez le texte d’un scan ou d’une photo. La mise en page peut changer dans Word.</p>
        <p>Pour conserver la mise en page, <a href="{{ route('tools.pdf-editor') }}">modifiez directement le PDF →</a></p>
    </div>
    <section class="card converter" aria-label="Convertisseur de documents">
        <noscript>Activez JavaScript dans votre navigateur pour convertir le document sur votre appareil.</noscript>
        <div id="notice" role="alert" hidden></div>
        <input id="document-file" type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" hidden>
        <div id="choose">
            <div class="drop" id="drop">
                @include('tools.pdf-symbol')
                <button class="primary" type="button" id="browse" disabled>
                    <svg aria-hidden="true" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V3m-6 6 6-6 6 6M4 15v4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4"/></svg>
                    Choisir un fichier
                </button>
                <span class="drag-help">ou déposez-le ici</span>
                <small>PDF, JPG ou PNG · 20 Mo et 20 pages maximum</small>
            </div>
            <div class="sample"><button type="button" id="sample" data-url="{{ asset('exemples/exemple-scan.pdf') }}" disabled>Essayer avec un exemple</button></div>
        </div>
        <div id="busy" hidden>
            <h2 tabindex="-1" id="stage" role="status">Lecture du document…</h2>
            <progress id="progress" max="100" aria-label="Progression de la conversion"></progress>
            <p id="wait-text">Gardez cette page ouverte.</p>
            <button type="button" class="secondary" id="cancel">Annuler</button>
        </div>
        <div id="workspace" hidden>
            <div class="file-bar">
                <div><strong id="filename" tabindex="-1"></strong><small id="fileinfo"></small></div>
                <button type="button" id="reset" class="text-button">Retirer le fichier</button>
            </div>
            <div id="result" hidden>
                <p id="quality"></p>
                <button class="primary" id="save" type="button">Télécharger le Word (.docx)</button>
                <p id="saved" role="status" hidden>Document prêt. Vous pouvez corriger le texte et le télécharger à nouveau.</p>
            </div>
            <div class="pages" id="pager">
                <button class="secondary" type="button" id="prev" aria-label="Page précédente">←</button>
                <span id="current" aria-live="polite"></span>
                <button class="secondary" type="button" id="next" aria-label="Page suivante">→</button>
            </div>
            <div class="sheet">
                <div class="reference">
                    <div class="sheet-header">
                        <strong>Original</strong>
                        <button class="text-button" type="button" id="rotate" title="Tourner cette page de 90 degrés">↻ Tourner</button>
                        <button class="text-button" type="button" id="zoom">Agrandir</button>
                    </div>
                    <div id="preview"></div>
                </div>
                <div id="options">
                    <h2>Préparer la conversion</h2>
                    <label for="language">Langue du document</label>
                    <select id="language">
                        <option value="fra">Français</option>
                        <option value="eng">Anglais</option>
                    </select>
                    <label for="mode">Lecture du texte</label>
                    <select id="mode">
                        <option value="auto">Automatique</option>
                        <option value="ocr">Relire chaque page par OCR</option>
                    </select>
                    <small>Choisissez l’OCR si du texte manque dans un PDF déjà numérisé.</small>
                    <button class="primary" type="button" id="convert">Convertir en Word <span aria-hidden="true">→</span></button>
                </div>
                <div id="review" hidden>
                    <div class="sheet-header">
                        <label for="transcript" tabindex="-1" id="review-title">Texte modifiable</label>
                        <button id="check-line" class="text-button" type="button" hidden>Vérifier une ligne</button>
                    </div>
                    <div id="detail" hidden><canvas aria-label="Agrandissement de la ligne à vérifier"></canvas></div>
                    <textarea id="transcript" lang="fr" aria-describedby="hint" spellcheck="false" autocomplete="off" autocorrect="off" autocapitalize="off" placeholder="Aucun texte détecté. Vous pouvez saisir le texte de cette page."></textarea>
                    <small id="hint" role="status"></small>
                </div>
            </div>
            <button type="button" class="text-button" id="restart" hidden>Reprendre les réglages</button>
        </div>
        <div class="privacy">
            <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2 3 6v6q1 7 9 10 8-3 9-10V6ZM8 12l3 3 5-6"/></svg>
            <span>Votre fichier reste sur votre appareil. Conversion gratuite, sans inscription.</span>
        </div>
    </section>
    <dialog id="enlarge" aria-label="Aperçu de la page originale">
        <form method="dialog"><button class="secondary">Fermer ×</button></form>
        <div id="full-page"></div>
    </dialog>
    <section class="faq" aria-label="Questions fréquentes">
        <h2>À savoir avant de convertir</h2>
        <details>
            <summary>Comment obtenir un texte facile à modifier ?</summary>
            <p>Utilisez un scan net et droit, ou photographiez la feuille à plat, sans ombre. Vérifiez le sens de chaque page. Si le texte est déjà sélectionnable, la lecture automatique le récupère directement. Sinon, la reconnaissance optique de caractères (OCR) lit le texte imprimé.</p>
        </details>
        <details>
            <summary>Que devient la mise en page du PDF ?</summary>
            <p>Le fichier Word contient le texte modifiable et peut reconstituer des tableaux simples. La disposition peut changer. Les images, signatures et cachets ne sont pas reproduits. Pour les formulaires et les notes manuscrites, vérifiez surtout les noms, les dates et les montants.</p>
        </details>
        <details>
            <summary>Mon document est-il conservé ?</summary>
            <p>Le navigateur télécharge les outils de lecture depuis Prokejem et travaille sur votre appareil. Le document et le texte ne sont pas envoyés au serveur. Retirez le fichier une fois terminé. Le document Word téléchargé reste sur votre appareil.</p>
        </details>
    </section>
    <aside class="related">
        <strong>Vous préparez des devis ou des factures ?</strong>
        <a href="{{ route('quote-tool.landing') }}">Découvrir l’espace Pro <span aria-hidden="true">→</span></a>
    </aside>
@endsection
