@extends('tools.layout')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/scanner.css') }}?v={{ filemtime(public_path('css/scanner.css')) }}">
    @vite('resources/js/scanner/index.js')
@endpush

@section('content')
<div id="scanner">
    <svg aria-hidden="true" width="0" height="0" class="scan-icons">
        <defs>
            <path id="sc-camera" d="M4 6h3l2-3h6l2 3h3a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2ZM16 13a4 4 0 1 1-8 0 4 4 0 1 1 8 0Z"/>
            <path id="sc-import" d="M12 16V3m-6 6 6-6 6 6M3 15v4a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-4"/>
            <path id="sc-lock" d="M6 10V8a6 6 0 1 1 12 0v2M4 10h16v11H4zM12 14v3"/>
            <path id="sc-rotate" d="M21 11a9 9 0 1 0-3 8M21 4v7h-7"/>
            <path id="sc-delete" d="M3 6h18M9 6V3h6v3m-10 0 1 15h12l1-15M10 10v7m4-7v7"/>
            <path id="sc-down" d="M12 3v13m-5-5 5 5 5-5M3 16v5h18v-5"/>
            <path id="sc-card" d="M4 5h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Zm6 5a2 2 0 1 1-4 0 2 2 0 1 1 4 0ZM5 16c0-4 6-4 6 0m3-6h5m-5 4h3"/>
            <path id="sc-page" d="M14 2H5v20h14V7ZM14 2v5h5m-10 5h6m-6 4h5"/>
            <path id="sc-stack" d="M7 3h13v15H7zM3 7v14h13M10 8h7m-7 4h5"/>
            <path id="sc-replace" d="M3 9a9 9 0 0 1 15-4l3 3m0-6v6h-6M21 15a9 9 0 0 1-15 4l-3-3m0 6v-6h6"/>
            <path id="sc-swap" d="M3 7h17l-4-4m-1 4h5l-4 4M21 17H4l4 4m1-4H4l4-4"/>
            <path id="sc-edit" d="m4 15 12-12 5 5L9 20l-6 1Zm10-10 5 5"/>
        </defs>
    </svg>
    <input type="file" id="document-file" accept="image/jpeg,image/png,image/webp" multiple hidden>
    <input type="file" id="scan-replacement" accept="image/jpeg,image/png,image/webp" hidden>
    <input type="file" id="scan-camera" accept="image/*" capture="environment" hidden>
    <dialog id="scan-source" aria-labelledby="scan-source-title" class="card">
        <h3 id="scan-source-title"></h3>
        <button id="scan-replace-gallery" class="primary"><svg viewBox="0 0 24 24" class="sc-i" aria-hidden="true"><use href="#sc-import"/></svg>Importer une photo</button>
        <button id="scan-replace-camera" class="secondary"><svg viewBox="0 0 24 24" class="sc-i" aria-hidden="true"><use href="#sc-camera"/></svg>Prendre une photo</button>
        <button id="scan-source-cancel">Annuler</button>
    </dialog>
    <dialog id="scan-guide" aria-labelledby="scan-guide-title">
        <div class="scan-guide-head">
            <strong id="scan-guide-title">Prendre une photo</strong>
            <label class="scan-stack"><input type="checkbox" id="scan-series">En série</label>
            <button type="button" id="scan-close" autofocus aria-label="Fermer la caméra">×</button>
        </div>
        <div class="scan-live">
            <video muted playsinline aria-label="Aperçu de la caméra"></video>
        </div>
        <p id="scan-advice" role="status"></p>
        <div class="scan-shutter">
            <button type="button" id="scan-native"><svg viewBox="0 0 24 24" class="sc-i" aria-hidden="true"><use href="#sc-camera"/></svg>Appli photo</button>
            <button type="button" id="scan-finish" hidden>Terminer</button>
            <button type="button" id="scan-snap" aria-label="Prendre la photo" disabled></button>
            <button type="button" id="scan-library" hidden><svg viewBox="0 0 24 24" class="sc-i" aria-hidden="true"><use href="#sc-import"/></svg>Galerie</button>
        </div>
    </dialog>
    <noscript>Activez JavaScript pour scanner vos documents sur cet appareil.</noscript>
    <p id="notice" role="alert" hidden></p>
    <p id="scan-progress" role="status" hidden></p>
    <section id="scan-recovery" class="card" hidden aria-labelledby="scan-wait-title">
        <div role="status">
            <strong id="scan-wait-title"></strong>
            <p id="scan-wait-message"></p>
        </div>
        <button type="button" class="primary" id="scan-retake"><svg viewBox="0 0 24 24" class="sc-i" aria-hidden="true"><use href="#sc-camera"/></svg>Photographier ici</button>
        <button type="button" class="secondary" id="scan-pick">Choisir dans la galerie</button>
        <button type="button" id="scan-dismiss">Annuler</button>
    </section>
    <section id="scan-start">
        <div class="scan-hero card">
            <div class="scan-intro">
                <p class="category">Gratuit · Sans inscription</p>
                <h1>Scanner un <span>document</span></h1>
                <p id="scan-intro">Prenez vos documents en photo ou importez-les. Le scanner détecte les bords après la prise et réunit les pages dans un seul PDF.</p>
            </div>
            <div class="scan-art">@include('tools.scanner-illustration')</div>
            <div class="scan-open">
                <div class="scan-kinds" role="group" aria-label="Type de numérisation">
                    <button id="scan-document" aria-pressed="true"><svg viewBox="0 0 24 24" class="sc-i"><use href="#sc-page"/></svg><span>Document<small>1 à 10 pages</small></span></button>
                    <button id="scan-identity" aria-pressed="false"><svg viewBox="0 0 24 24" class="sc-i"><use href="#sc-card"/></svg><span>Pièce d’identité<small>Recto et verso sur A4</small></span></button>
                </div>
                <button class="primary scan-gallery" data-gallery><svg viewBox="0 0 24 24" class="sc-i"><use href="#sc-import"/></svg><span>Importer des photos</span></button>
                <button class="secondary scan-camera" data-capture><svg viewBox="0 0 24 24" class="sc-i" aria-hidden="true"><use href="#sc-camera"/></svg><span>Prendre une photo</span></button>
                <small class="scan-drop">Vous pouvez aussi glisser ou coller vos photos ici.</small>
                <small id="scan-limits">JPG, PNG ou WebP · 10 pages · 20 Mo par photo</small>
                <div class="scan-links">
                    <button id="scan-batch" data-series hidden>Prise en série</button>
                    <button id="scan-demo">Essayer avec un exemple <span aria-hidden="true">→</span></button>
                </div>
            </div>
        </div>
        <p class="scan-local"><svg viewBox="0 0 24 24" class="sc-i"><use href="#sc-lock"/></svg>Vos photos restent sur votre appareil pendant la numérisation.</p>
        <div class="scan-steps" id="scan-steps">
            <div><b>1</b><h2>Scannez vos documents</h2><p>Gardez les quatre coins visibles. Prokejem détecte les bords et redresse chaque feuille.</p></div>
            <div><b>2</b><h2>Organisez les pages</h2><p>Déplacez les pages dans l’ordre voulu. Ouvrez une page pour ajuster le cadrage ou le rendu.</p></div>
            <div><b>3</b><h2>Téléchargez le PDF</h2><p>Donnez un nom au fichier et enregistrez toutes les pages en un seul PDF, sans filigrane.</p></div>
        </div>
        <div class="scan-steps" id="scan-id-steps" hidden>
            <div><b>1</b><h2>Ajoutez le recto</h2><p>Photographiez la première face ou importez les deux photos ensemble, recto en premier.</p></div>
            <div><b>2</b><h2>Ajoutez le verso</h2><p>Vérifiez les deux faces. Vous pouvez les inverser ou remplacer une photo à tout moment.</p></div>
            <div><b>3</b><h2>Enregistrez la feuille</h2><p>Le recto et le verso sont réunis sur une feuille A4. Téléchargez-la en PDF ou en JPG.</p></div>
        </div>
    </section>
    <section id="scan-studio" hidden aria-labelledby="scan-title">
        <div class="scan-top" id="scan-heading">
            <h2 id="scan-title" tabindex="-1">Mon document</h2>
            <span id="scan-count" aria-live="polite"></span>
            <a id="scan-jump" href="#scan-pdf-title">Créer le PDF ↓</a>
        </div>
        <div class="scan-workspace">
            <div class="scan-pages card">
                <div class="scan-add" id="scan-more">
                    <button data-gallery class="primary"><svg viewBox="0 0 24 24" class="sc-i"><use href="#sc-import"/></svg><span>Ajouter des photos</span></button>
                    <button class="secondary scan-camera" data-capture><svg viewBox="0 0 24 24" class="sc-i" aria-hidden="true"><use href="#sc-camera"/></svg>Prendre une photo</button>
                </div>
                <div id="scan-faces" hidden>
                    <strong id="scan-face" role="status"></strong>
                    <button id="scan-swap" hidden><svg viewBox="0 0 24 24" class="sc-i" aria-hidden="true"><use href="#sc-swap"/></svg>Inverser les faces</button>
                </div>
                <small id="scan-example-info" hidden>Votre première photo remplacera cet exemple.</small>
                <p id="scan-instructions">Faites glisser les pages par les six points pour les classer. Ouvrez une page pour la modifier.</p>
                <div class="scan-pair">
                    <div id="scan-strip" role="group" aria-label="Pages dans l’ordre du PDF"></div>
                    <div id="scan-second" hidden>
                        <button data-gallery class="primary"><svg viewBox="0 0 24 24" class="sc-i" aria-hidden="true"><use href="#sc-import"/></svg><span></span></button>
                        <button data-capture class="scan-camera"><svg viewBox="0 0 24 24" class="sc-i" aria-hidden="true"><use href="#sc-camera"/></svg><span></span></button>
                    </div>
                </div>
                <template id="scan-tile">
                    <div class="scan-tile">
                        <button class="scan-open-page" type="button" aria-controls="scan-editor">
                            <span class="scan-number"></span>
                            <img alt="" draggable="false">
                            <svg viewBox="0 0 24 24" class="sc-i scan-edit" aria-hidden="true"><use href="#sc-edit"/></svg>
                        </button>
                        <span class="scan-grip" aria-hidden="true"><svg viewBox="0 0 24 24" class="sc-i"><path stroke-width="3.5" d="M9 5h0m6 0h0M9 12h0m6 0h0M9 19h0m6 0h0"/></svg></span>
                        <button class="scan-replace" type="button"><svg viewBox="0 0 24 24" class="sc-i" aria-hidden="true"><use href="#sc-replace"/></svg>Remplacer</button>
                    </div>
                </template>
                <p id="scan-duplicate" role="status" hidden>Les deux photos semblent identiques. Vérifiez le verso avant de télécharger.</p>
                <button id="scan-review" hidden></button>
                <p id="scan-edit-hint">Ouvrez une photo pour ajuster le cadrage ou le rendu.</p>
            </div>
            <section class="scan-exports card" aria-labelledby="scan-pdf-title">
                <h3 id="scan-pdf-title" tabindex="-1"><svg viewBox="0 0 24 24" class="sc-i" aria-hidden="true"><use href="#sc-page"/></svg>Mon fichier PDF<small id="scan-summary"></small></h3>
                <div id="scan-sheet-view" hidden>
                    <canvas id="scan-sheet-canvas" aria-label="Aperçu de la feuille A4 avec le recto en haut et le verso en bas"></canvas>
                </div>
                <details id="scan-settings" open>
                    <summary>Options du fichier</summary>
                    <label for="scan-name">Nom du fichier</label>
                    <div class="scan-name"><input id="scan-name" type="text" maxlength="100" placeholder="document-scanne" autocomplete="off" spellcheck="false"><span>.pdf</span></div>
                    <div id="scan-layout" hidden>
                        <label for="scan-size">Grand côté de chaque face</label>
                        <select id="scan-size">
                            <option value="85.6">Format carte · 85,6 mm</option>
                            <option value="130">Agrandissement · 130 mm</option>
                        </select>
                    </div>
                    <label><input id="scan-hd" type="checkbox">Haute définition</label>
                    <label><input id="scan-ocr" type="checkbox" aria-describedby="scan-ocr-help">Texte sélectionnable</label>
                    <small id="scan-ocr-help" hidden>La lecture du français sur cet appareil prend plus de temps et peut faire des erreurs.</small>
                </details>
                <button class="primary" id="file-save"><svg viewBox="0 0 24 24" class="sc-i"><use href="#sc-down"/></svg>Télécharger le PDF</button>
                <button class="secondary" id="scan-sheet-jpg" hidden><svg viewBox="0 0 24 24" class="sc-i" aria-hidden="true"><use href="#sc-down"/></svg>Télécharger en JPG</button>
                <small id="scan-warning">Téléchargez votre document avant de fermer cet onglet.</small>
                <div id="result" hidden aria-live="polite">
                    <strong id="scan-saved"></strong>
                    <a id="scan-file" download>Télécharger à nouveau</a>
                    <button class="secondary" id="scan-share" hidden>Partager le fichier</button>
                    <div id="scan-continue" hidden>
                        <a id="scan-sign" target="_blank" rel="noopener" href="{{ route('tools.pdf-form') }}">Remplir et signer →</a>
                        <a id="scan-edit" target="_blank" rel="noopener" href="{{ route('tools.pdf-editor') }}">Modifier le PDF →</a>
                        <a id="scan-compress" target="_blank" rel="noopener" href="{{ route('tools.pdf-compressor') }}">Alléger le PDF →</a>
                        <small>Les outils de remplissage et de modification peuvent synchroniser les brouillons avec votre compte.</small>
                    </div>
                </div>
            </section>
        </div>
        <div class="scan-footer scan-row">
            <button id="scan-switch" hidden>Réunir recto et verso sur A4</button>
            <button id="scan-reset">Recommencer</button>
        </div>
        <section id="scan-editor" hidden class="card" aria-labelledby="scan-position">
            <div class="scan-top">
                <h3 id="scan-position" tabindex="-1" aria-live="polite">Pages</h3>
                <div class="scan-row" id="scan-order">
                    <button id="scan-prev">← Avancer</button>
                    <button id="scan-next">Reculer →</button>
                </div>
                <button id="scan-back" class="primary">Terminé</button>
            </div>
            <div class="scan-grid">
                <div class="scan-preview">
                    <div class="scan-tabs" role="group" aria-label="Affichage de la page">
                        <button data-view="source">Photo</button>
                        <button data-view="crop">Cadrage</button>
                        <button data-view="result">Résultat</button>
                    </div>
                    <div class="scan-desk">
                        <div id="scan-frame">
                            <canvas id="scan-canvas" aria-label="Aperçu de la page"></canvas>
                            <div id="scan-outline" hidden>
                                <svg viewBox="0 0 1 1" preserveAspectRatio="none" aria-hidden="true">
                                    <path fill-rule="evenodd" fill="#101a3590"/>
                                    <polygon fill="none" stroke="#27e2c7" stroke-width="2.5" vector-effect="non-scaling-stroke"/>
                                </svg>
                                @foreach(['supérieur gauche','supérieur droit','inférieur droit','inférieur gauche'] as $index => $corner)
                                    <button class="scan-handle" data-index="{{ $index }}" aria-label="Coin {{ $corner }}" aria-describedby="scan-help"></button>
                                @endforeach
                            </div>
                        </div>
                    </div>
                    <div id="scan-crop" hidden>
                        <label id="scan-border-option" hidden><input type="checkbox" id="scan-border"><span id="scan-border-label">Élargir légèrement le cadre</span></label>
                        <p id="scan-help">Déplacez les quatre points sur les coins de la feuille avec le doigt, la souris ou les flèches du clavier.</p>
                        <div class="scan-row">
                            <button id="scan-auto">Détection auto</button>
                            <button id="scan-full">Photo entière</button>
                            <button id="process-file" class="primary">Appliquer</button>
                        </div>
                    </div>
                    <div class="scan-row scan-tools">
                        <button id="scan-rotate"><svg viewBox="0 0 24 24" class="sc-i"><use href="#sc-rotate"/></svg>Pivoter</button>
                        <button id="scan-remove"><svg viewBox="0 0 24 24" class="sc-i"><use href="#sc-delete"/></svg>Retirer la page</button>
                    </div>
                </div>
                <div class="scan-options">
                    <p id="scan-info" role="status"></p>
                    <label id="scan-curve" hidden><input type="checkbox" id="scan-flatten"><span id="scan-curve-label">Atténuer la courbure du papier</span></label>
                    <label id="scan-binding" hidden><input type="checkbox" id="scan-fold"><span id="scan-fold-label">Atténuer la pliure centrale</span></label>
                    <label id="scan-stock" hidden><input type="checkbox" id="scan-paper"><span id="scan-profile"></span></label>
                    <label id="scan-surface-option" hidden><input type="checkbox" id="scan-surface">Restaurer la surface du papier par IA</label>
                    <label id="scan-clarity" hidden><input type="checkbox" id="scan-sharpen">Renforcer les petits caractères</label>
                    <div class="scan-filters" role="group" aria-label="Rendu de la page">
                        <h3>Rendu de la page</h3>
                        @foreach(['color'=>'Couleur', 'document'=>'Document'] as $mode => $label)
                            <button data-mode="{{ $mode }}"><i aria-hidden="true"></i>{{ $label }}</button>
                        @endforeach
                    </div>
                    <div id="scan-type" hidden>
                        <button id="scan-read">Identifier le document</button>
                        <small id="scan-kind" role="status"></small>
                    </div>
                    <button id="scan-jpg">Enregistrer cette page en JPG</button>
                </div>
            </div>
        </section>
    </section>
</div>
@endsection
