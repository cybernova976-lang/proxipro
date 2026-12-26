@extends('tools.layout')
@push('head')
    @vite('resources/js/word-image.js')
@endpush
@section('content')
    <div class="intro">
        <h1>Convertir un fichier Word <span>en image</span></h1>
        <p>Enregistrez une page en JPG ou PNG, ou téléchargez toutes les pages en une seule fois.</p>
        @include('tools.download-note')
    </div>
    <section class="card converter file-tool word-image" aria-label="Convertisseur Word en image">
        <noscript>Activez JavaScript dans votre navigateur pour convertir votre document.</noscript>
        <div id="notice" role="alert" hidden></div>
        <input id="document-file" type="file" accept=".docx,.doc,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/msword" hidden>
        <div class="drop" id="drop">
            @include('tools.icon', ['icon' => $tool, 'color' => $meta['color']])
            <button type="button" class="primary" id="browse" disabled>Choisir un fichier Word</button>
            <span class="drag-help">ou déposez votre document ici</span>
            <small>DOCX ou DOC · 20 Mo maximum</small>
        </div>
        <div id="file-panel" hidden>
            <div class="file-bar">
                <div><strong id="file-title" tabindex="-1"></strong><small id="file-details"></small></div>
                <button type="button" class="text-button" id="file-reset">Changer de fichier</button>
            </div>
            <div class="sheet">
                <div>
                    <div class="preview-actions">
                        <strong>Aperçu de l’image</strong>
                        <button type="button" id="expand-preview" aria-haspopup="dialog">Agrandir</button>
                    </div>
                    <div id="file-preview"><img id="word-preview" alt=""></div>
                    <div class="pages" id="word-pages" hidden>
                        <button type="button" class="secondary" id="previous-page" aria-label="Page précédente">‹</button>
                        <select id="page-number" aria-label="Page à convertir"></select>
                        <button type="button" class="secondary" id="next-page" aria-label="Page suivante">›</button>
                    </div>
                </div>
                <div class="file-settings">
                    <fieldset>
                        <legend>Format de l’image</legend>
                        <div class="word-formats">
                            <label><input type="radio" name="format" value="png" checked> PNG <small>Texte et détails</small></label>
                            <label><input type="radio" name="format" value="jpg"> JPG <small>Photos et partage</small></label>
                        </div>
                    </fieldset>
                    <label for="definition">Définition</label>
                    <select id="definition">
                        <option value="96">Écran</option>
                        <option value="150" selected>Standard</option>
                        <option value="300">Haute définition</option>
                    </select>
                    <small id="image-details" aria-live="polite"></small>
                    <button class="primary" id="file-save" type="button">Télécharger l’image</button>
                    <button class="secondary" type="button" id="create-zip" hidden>Préparer toutes les pages (ZIP)</button>
                    <button class="secondary" id="save-zip" type="button" hidden>Télécharger le ZIP</button>
                </div>
            </div>
            <p id="layout-note" hidden>Certains éléments peuvent s’afficher différemment dans Word. Vérifiez l’aperçu avant de partager vos images.</p>
        </div>
        <p id="file-progress" role="status" aria-live="polite"></p>
        <div class="word-batch" id="batch" hidden>
            <progress id="zip-progress" aria-label="Création du ZIP"></progress>
            <button type="button" id="cancel-zip" class="text-button">Annuler</button>
        </div>
        <p class="privacy">Votre document reste sur votre appareil. Aucun envoi au serveur du fichier Word ou des images.</p>
        <dialog id="preview-dialog" aria-label="Aperçu de la page en grand">
            <div class="preview-actions">
                <strong id="zoom-title"></strong>
                <button class="secondary" type="button" id="close-preview" autofocus>Fermer</button>
            </div>
            <div class="word-zoom"><img id="zoom-image" alt=""></div>
        </dialog>
    </section>
    <section class="faq">
        <h2>Comment convertir un document Word en image ?</h2>
        <p>Choisissez votre fichier, affichez la page voulue et sélectionnez le format. L’aperçu montre l’image que vous allez télécharger. Pour plusieurs pages, préparez un ZIP contenant une image numérotée par page.</p>
        <details>
            <summary>Quel format choisir entre PNG et JPG ?</summary>
            <p>Choisissez PNG pour les lettres, CV et tableaux. Le JPG convient aux pages contenant des photos. Pour imprimer une page, essayez la haute définition. Chaque image est limitée à 10 mégapixels et 5 400 pixels de côté. Vous pouvez aussi <a href="{{ route('tools.image-compressor') }}">compresser l’image</a> après le téléchargement.</p>
        </details>
        <details>
            <summary>Le résultat est-il identique à la mise en page de Word ?</summary>
            <p>Les polices disponibles sur votre appareil, les objets complexes et les sauts de page peuvent modifier le rendu. Pour conserver une mise en page déjà validée dans Word, enregistrez le document en PDF dans Word puis utilisez <a href="{{ route('tools.pdf-image') }}">PDF en image</a>.</p>
        </details>
        <details>
            <summary>Quels fichiers Word puis-je utiliser ?</summary>
            <p>Choisissez un DOCX ou un ancien DOC compatible, sans mot de passe, de 20 Mo maximum. Si un ancien fichier ne s’ouvre pas, enregistrez une copie en DOCX dans Word. Pour un ZIP de plus de 100 Mo, choisissez une définition inférieure ou téléchargez les pages séparément.</p>
        </details>
    </section>
@endsection
