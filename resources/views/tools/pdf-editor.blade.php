@extends('tools.layout')
@php($photo = $tool === 'photo-editor')
@push('head')
    <link rel="stylesheet" href="{{ asset('css/pdf-editor.css') }}?v={{ filemtime(public_path('css/pdf-editor.css')) }}">
    @if($photo)
        <link rel="stylesheet" href="{{ asset('css/photo-editor.css') }}?v={{ filemtime(public_path('css/photo-editor.css')) }}">
    @else
        <link rel="stylesheet" href="{{ asset('css/pdf-form.css') }}?v={{ filemtime(public_path('css/pdf-form.css')) }}">
        <link rel="stylesheet" href="{{ asset('css/pdf-edit-workspace.css') }}?v={{ filemtime(public_path('css/pdf-edit-workspace.css')) }}">
    @endif
    @vite('resources/js/pdf-editor/index.js')
@endpush
@section('content')
    <div id="intro-editor" @unless($photo) class="pf" @endunless>
        @if($photo)
            <div class="intro">
                <h1>Éditeur <span>photo</span></h1>
                <p>Retirez le fond, effacez un objet ou ajoutez du texte. Téléchargez votre photo en JPG, PNG, WebP ou PDF.</p>
                @auth
                    <p><a href="{{ route('pro.creations.index') }}">Retrouver mes créations dans l’Espace Pro →</a></p>
                @endauth
            </div>
            <section class="card converter" aria-label="{{ $meta['name'] }}">
                <noscript>Activez JavaScript pour ouvrir le fichier sur votre appareil.</noscript>
                <div id="notice" role="alert" hidden></div>
                <input id="document-file" type="file" accept=".jpg,.jpeg,.png,image/jpeg,image/png" hidden>
                <div class="photo-entry">
                <div class="photo-input">
                <div class="drop" id="drop">
                    @include('tools.icon', ['icon' => $tool, 'color' => $meta['color']])
                    <button class="primary" type="button" id="browse" disabled>
                        <svg aria-hidden="true" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V3m-6 6 6-6 6 6M4 15v4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4"/></svg>
                        <b id="browse-label">Ouvrir ma photo</b>
                    </button>
                    <span class="drag-help">ou déposez votre fichier ici</span>
                    <small>JPG ou PNG · 20 Mo maximum · Jusqu’à 40 mégapixels</small>
                </div>
                <label class="photo-hd-choice"><input type="checkbox" id="photo-hd">
                    <span><b>Haute définition</b><small>Jusqu’à 16 Mpx au lieu de 10. Utilise plus de mémoire.</small></span>
                </label>
                <div class="sample"><button type="button" id="sample" disabled>Essayer avec un exemple</button></div>
                </div>
                @include('tools.photo-start')
                </div>
                <p class="privacy">
                    <svg aria-hidden="true" width="18" height="20" viewBox="0 0 18 20" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="2" y="8" width="14" height="10" rx="2"/><path d="M5 8V6a4 4 0 1 1 8 0v2M9 12v3"/></svg>
                    Retouche et téléchargement sur votre appareil. Envoi à Prokejem uniquement si vous enregistrez ou publiez votre création.
                </p>
            </section>
            @include('tools.photo-templates')
        @else
            @include('tools.pdf-edit-welcome')
        @endif
        <section class="faq">
            @if($photo)
            <h2>Comment retoucher une photo ?</h2>
            <p>Ouvrez votre image ou partez d’une toile vierge. Pour essayer les outils sans fichier, choisissez l’exemple ou un modèle.</p>
            <details>
                <summary>Comment supprimer l’arrière-plan ou effacer un objet ?</summary>
                <p>Dans « Retoucher », choisissez « Détourer » pour isoler le sujet. Affinez le masque avec « Effacer » et « Restaurer ». Pour retirer un objet, peignez dessus avec « Gomme magique ». L’outil reconstitue la zone à partir des pixels voisins. Vérifiez le résultat avec « Voir avant » puis appliquez la retouche.</p>
            </details>
            <details>
                <summary>Comment personnaliser un modèle pour les réseaux sociaux ?</summary>
                <p>Choisissez un modèle, puis touchez son titre dans « Calques ». Changez le texte et sa couleur, déplacez-le sur le visuel ou ajoutez votre logo. Utilisez « Enregistrer » pour retrouver vos calques dans « Mes créations ». Le téléchargement les réunit dans une seule image.</p>
            </details>
            <details>
                <summary>Comment publier un visuel ou le modifier plus tard ?</summary>
                <p>« Enregistrer » conserve votre projet privé dans l’Espace Pro. Choisissez « Calques » pour ajouter des textes, images et dessins qui resteront modifiables. Les retouches et les corrections faites dans « Texte et logo » sont intégrées au fond. L’historique des annulations reste dans la session.</p>
                <p>« Publier » permet d’envoyer une copie sur votre profil prestataire public, de l’ajouter à une annonce active ou de préparer une nouvelle annonce. Pour actualiser une copie déjà en ligne, choisissez à nouveau sa destination et confirmez la publication.</p>
            </details>
            <details>
                <summary>Comment dessiner une flèche ou entourer un détail ?</summary>
                <p>Avec « Annoter », glissez pour dessiner une flèche ou un cadre. Touchez l’objet pour modifier sa couleur, son style ou ses dimensions. Placez une bulle pour écrire, des étapes pour numéroter les actions ou une loupe pour montrer un détail. Enregistrez la création dans votre espace pour retrouver les objets modifiables.</p>
                <p>Dans « Dessiner », choisissez une flèche ou une ellipse. Sélectionnez une couleur ou prélevez-la sur la photo avec la pipette. Faites glisser la souris ou le doigt sur l’image. Maintenez Maj pour tracer un cercle ou un carré. La gomme retire uniquement vos dessins.</p>
            </details>
            <details>
                <summary>Comment recadrer, retourner ou redimensionner ma photo ?</summary>
                <p>Dans « Format », ajustez le cadre puis choisissez « Recadrer ». Vous pouvez aussi faire pivoter la photo, la retourner en miroir ou saisir une largeur en pixels. Les proportions sont conservées par défaut. La flèche « Annuler » permet de revenir en arrière.</p>
            </details>
            <details>
                <summary>Comment modifier le texte d’une image ?</summary>
                <p>Dans « Texte et logo », touchez les mots à corriger. Si le cadre englobe toute la photo, choisissez « Modifier le texte de l’image » et encadrez une ligne. Pour écrire sans effacer le fond, utilisez « Ajouter ».</p>
                <p>Quand les caractères sont bien séparés, « Reprendre les lettres de la photo » conserve leurs formes. Pour des lettres absentes de l’image, choisissez une police proche ou utilisez « Importer une police ». Votre fichier TTF, OTF, WOFF ou WOFF2 reste sur votre appareil et la police est disponible jusqu’à la fermeture de la photo.</p>
            </details>
            <details>
                <summary>Comment modifier une photo prise au téléphone ?</summary>
                <p>Choisissez une photo JPG ou PNG. Pour une lecture plus précise, photographiez la feuille à plat et de face, sans reflets. Vérifiez le cadre avant de corriger chaque ligne. La copie PDF conserve les proportions de la photo, avec un grand côté limité à 29,7 cm.</p>
            </details>
            <details>
                <summary>Comment enregistrer la photo modifiée ?</summary>
                <p>Appliquez vos modifications et choisissez le format avant de télécharger la copie. Le PNG et le WebP conservent les zones transparentes visibles sous forme de damier. En JPG et en PDF, ces zones deviennent blanches. Activez « Haute définition » avant l’ouverture pour garder jusqu’à 16 mégapixels et 8 192 pixels de côté. En mode standard, les photos sont ramenées à 10 mégapixels et 5 400 pixels de côté au maximum.</p>
            </details>
            <details>
                <summary>Comment ajouter un logo sur une image ?</summary>
                <p>Dans « Calques », touchez « Image » pour importer votre logo. Déplacez-le sur la photo et réglez sa taille et son opacité. Choisissez un logo PNG transparent pour laisser apparaître la photo autour du motif.</p>
            </details>
            <details>
                <summary>Comment envoyer une photo retouchée de moins de 1 Mo ?</summary>
                <p>Téléchargez la photo, puis ouvrez <a href="{{ route('tools.compress') }}">Compresser un fichier</a>. Choisissez la limite de 1 Mo et vérifiez le poids obtenu. Si vous devez réunir plusieurs clichés, vous pouvez aussi <a href="{{ route('tools.image-pdf') }}">regrouper vos photos en PDF</a>.</p>
            </details>
            @else
            <h2>Comment modifier un fichier PDF scanné ?</h2>
            <p>Ouvrez un PDF ou essayez l’exemple. Cliquez sur la ligne à corriger et relisez le texte reconnu. Modifiez-le directement sur la page, puis cliquez sur « Appliquer » ou passez à la ligne suivante. Vérifiez le résultat avant de télécharger la copie.</p>
            <details>
                <summary>Comment reprendre mes corrections sur un autre appareil ?</summary>
                <p>Ouvrez votre PDF et choisissez « Synchroniser ». Connectez-vous et confirmez l’envoi à votre compte. Attendez la mention « Synchronisé » ou choisissez « Pause ». Sur l’autre appareil, connectez-vous au même compte et cliquez sur « Reprendre » dans « Mes PDF synchronisés ».</p>
                <p>Sans synchronisation, la sauvegarde automatique reste dans ce navigateur. Les brouillons expirent après 7 jours d’inactivité. Téléchargez votre copie pour la conserver.</p>
            </details>
            <details open>
                <summary>Mon PDF est une image et le texte ne se sélectionne pas</summary>
                <p>La reconnaissance de caractères (OCR) lit le texte de la zone choisie. Si plusieurs lignes sont sélectionnées, utilisez « Encadrer » et tracez un cadre autour d’une seule ligne. Pour reprendre des paragraphes entiers dans un document modifiable, choisissez <a href="{{ route('tools.pdf-converter') }}">PDF en Word</a>.</p>
            </details>
            <details>
                <summary>Comment compléter un formulaire sans modifier le texte imprimé ?</summary>
                <p>Cliquez sur le texte à côté de la case pour le corriger. Si l’éditeur reconnaît un emplacement de date ou d’heure sur les pointillés, tapez uniquement les chiffres. Les séparateurs imprimés restent en place. Pour cocher des cases ou compléter tout un formulaire, utilisez <a href="{{ route('tools.pdf-form') }}">Remplir un formulaire PDF</a>. Vous pouvez aussi <a href="{{ route('tools.photo-editor') }}">modifier une photo JPG ou PNG</a>.</p>
            </details>
            <details>
                <summary>Comment retrouver l’aspect du scan ?</summary>
                <p>Le réglage « Auto » mesure les contours des lettres et le grain du papier près du texte. Ajustez le curseur « Aspect scanné » pour obtenir un texte plus net ou plus doux. Seule la correction est traitée.</p>
            </details>
            <details>
                <summary>Comment corriger une écriture manuscrite ?</summary>
                <p>Choisissez « Manuscrit » et encadrez une ligne à la fois. Vérifiez la transcription, surtout les noms, accents et chiffres. Vous pouvez aussi écrire à main levée avec « Dessiner ».</p>
            </details>
            <details>
                <summary>Comment remplacer un logo, une photo ou une signature ?</summary>
                <p>Touchez l’élément ou encadrez-le avec « Image ». Importez un fichier PNG ou JPEG, ou dessinez votre propre signature. Une signature scannée est une image.</p>
            </details>
            <details>
                <summary>Que devient l’ancien texte ?</summary>
                <p>Le remplacement efface les pixels dans le cadre. Le téléchargement crée un nouveau PDF à partir des images finales des pages, sans les couches de texte du fichier source. L’original reste sur votre appareil. Les textes, liens et champs ne sont plus interactifs dans la copie et les signatures numériques ne sont pas conservées.</p>
            </details>
            <details>
                <summary>Comment garder la même police et la même taille ?</summary>
                <p>Cliquez sur une ligne et attendez la proposition de lecture. Écrivez sur la page ou dans « Votre texte ». L’éditeur estime la police, la taille, le gras et l’italique d’après les lettres visibles sur le scan et les polices disponibles sur votre appareil. Si le texte est plus long, le cadre s’étend dans l’espace libre sans réduire la taille.</p>
            </details>
            <details>
                <summary>Comment modifier le texte d’une image ou d’un bandeau ?</summary>
                <p>Cliquez sur les lettres. Si toute l’image est sélectionnée, choisissez « Modifier le texte de l’image » et encadrez une ligne au plus près. Le fond dans le cadre est reconstitué avec une couleur et un grain estimés. Sur une photo ou un motif complexe, vérifiez l’aperçu avant de valider.</p>
            </details>
            <details>
                <summary>Que faire si la reconnaissance se trompe ?</summary>
                <p>Vous pouvez saisir directement votre texte et ajuster son apparence. Un fond uni donne le meilleur résultat. Les pointillés et traits détectés peuvent être conservés.</p>
            </details>
            <details>
                <summary>Je veux remplir une case vide</summary>
                <p>Choisissez « Ajouter » et touchez la case. Le texte s’inscrit sur fond transparent. Ajustez le cadre avec ses poignées.</p>
            </details>
            @endif
        </section>
        <div class="related">
            <a href="{{ route('tools.pdf-converter') }}">Extraire le texte dans Word →</a>
            <a href="{{ route('tools.compress') }}">Compresser la copie avant l’envoi →</a>
        </div>
    </div>
    <section id="editor" aria-label="{{ $meta['name'] }}" @if($photo) data-studio="text" @else class="pf pe" @endif hidden>
        @if($photo)
            <div class="edit-bar">
                <div class="file-title"><strong id="filename" tabindex="-1"></strong><button id="close" class="text-button">Fermer</button>
                    <button id="photo-full" aria-pressed="false" aria-keyshortcuts="F" title="Plein écran (F)">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 10V4h6m4 0h6v6m0 4v6h-6m-4 0H4v-6"/></svg><span>Plein écran</span>
                    </button>
                </div>
                <div class="edit-history">
                    <button id="undo" aria-label="Annuler la dernière modification" title="Annuler" disabled>↶</button>
                    <button id="redo" aria-label="Rétablir la modification" title="Rétablir" disabled>↷</button>
                </div>
                <div class="project-actions">
                    <button id="photo-open" type="button" title="Ouvrir une autre image" aria-label="Ouvrir une autre image">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 19V5h7l2 3h8v3M3 19l3-8h16l-3 8Z"/></svg>
                    </button>
                    <button id="photo-copy" type="button" title="Copier toute l’image" aria-label="Copier toute l’image">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 8h13v13H8ZM4 16H3V3h13v1"/></svg>
                    </button>
                    <button id="save-project" class="secondary" type="button">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 3h12l5 5v13H3V3h1Zm3 0v7h9V3M7 21v-7h10v7"/></svg>Enregistrer
                    </button>
                    <button id="publish-project" type="button">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m8 7 4-4 4 4M12 3v12M4 12v8h16v-8"/></svg>Publier
                    </button>
                </div>
                <select id="photo-format" aria-label="Format de téléchargement">
                    <option value="jpg">JPG</option><option value="png">PNG</option><option value="pdf">PDF</option><option value="webp">WebP</option>
                </select>
                <button id="download" class="primary" disabled>
                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v13m-6-6 6 6 6-6M3 16v4h18v-4"/></svg>
                    Télécharger
                </button>
            </div>
        @else
            @include('tools.pdf-file-bar', ['editing' => true])
            @include('tools.pdf-drafts-bar', ['editing' => true])
        @endif
        <p id="feedback" role="status" hidden></p>
        @if($photo)
            <div id="workspace-controls" role="group" aria-label="Affichage du studio" hidden>
                <button id="workspace-rail" aria-pressed="true" aria-controls="annotation-tools">Annotations</button>
                <button id="workspace-panel" aria-pressed="true" aria-controls="photo-panel">Propriétés</button>
                <button id="workspace-focus" aria-pressed="false">Photo seule</button>
            </div>
            <canvas id="photo-precision" width="200" height="200" hidden aria-hidden="true"></canvas>
            @include('tools.photo-project')
        @else
            <div class="pe-status">
                <p id="instruction" role="status"></p>
                <p id="inline-help" hidden>Écrivez dans le cadre. Entrée valide, Maj + Entrée ajoute une ligne.</p>
                <span id="pe-total"></span>
            </div>
        @endif
        <div class="{{ $photo ? 'desk' : 'pf-desk' }}">
            @if($photo)
                @include('tools.photo-rail')
                <div id="art-menu" role="group" aria-label="Actions sur l’annotation" hidden>
                    @foreach(['edit'=>'Écrire','copy'=>'Copier','paste'=>'Coller','duplicate'=>'Dupliquer','front'=>'Avancer','back'=>'Reculer','remove'=>'Supprimer'] as $action=>$title)
                        <button data-art-action="{{ $action }}">{{ $title }}</button>
                    @endforeach
                </div>
            @endif
            <div class="{{ $photo ? 'worktop' : 'pf-canvas' }} card">
                @if($photo)
                    @include('tools.photo-toolbar')
                @endif
                <div class="{{ $photo ? 'toolbar' : 'pf-bar' }}" role="group" aria-label="Outils">
                    <button id="line" data-mode="line" aria-pressed="true" title="Modifier une ligne">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 21 5-1L21 7l-4-4L4 16ZM14 6l4 4M3 21h18"/></svg>Modifier
                    </button>
                    <button id="region" data-mode="region" aria-pressed="false" title="Délimiter une zone précise">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2" stroke-dasharray="4 4"/></svg>Encadrer
                    </button>
                    <button id="handwriting" data-mode="handwriting" aria-pressed="false" title="Lire une ligne manuscrite">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 17 2-6 10-9 4 4-10 9-6 2Zm10-13 4 4M3 21q4-3 7-1t6-1q2-2 5 0"/></svg>Manuscrit
                    </button>
                    <button id="graphic" data-mode="graphic" aria-pressed="false" title="Logo, photo ou signature">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m4 18 5-4 3 2 4-5 5 6"/></svg>Image
                    </button>
                    <button id="add" data-mode="add" aria-pressed="false" title="Écrire sur un fond transparent">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M12 5v14"/></svg>Ajouter
                    </button>
                    @unless($photo)
                        <strong id="pe-review-title"></strong>
                        <button id="pf-review" type="button" aria-pressed="false" title="Afficher le résultat sans les repères">
                            <svg class="pe-eye" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="pe-pencil" viewBox="0 0 24 24" aria-hidden="true"><path d="m3 21 5-1L21 7l-4-4L4 16ZM14 6l4 4M3 21h18"/></svg>
                            <span>Aperçu</span>
                        </button>
                    @endunless
                </div>
                @if($photo)
                    <div class="view-controls">
                        <div class="pager"><button id="previous" aria-label="Page précédente">‹</button><span id="counter"></span><button id="next" aria-label="Page suivante">›</button></div>
                        <div><button id="minus" aria-label="Zoom arrière">−</button><button id="fit" title="Adapter à la largeur" aria-label="Adapter à la largeur">100 %</button><button id="plus" aria-label="Zoom avant">+</button></div>
                    </div>
                    <p id="instruction" role="status"></p>
                    <p id="inline-help" hidden>Écrivez dans le cadre. Entrée valide, Maj + Entrée ajoute une ligne. Déplacez le cadre avec la poignée à six points.</p>
                @else
                    <div class="pf-nav">
                        @include('tools.pdf-page-switcher', ['editing' => true])
                        <div class="pf-zoom-controls">
                            <button id="minus" aria-label="Zoom arrière">−</button>
                            <button id="fit" title="Adapter à la largeur" aria-label="Adapter à la largeur">100 %</button>
                            <button id="plus" aria-label="Zoom avant">+</button>
                        </div>
                    </div>
                    <div class="pf-view">
                        <div id="pf-numbers" role="group" aria-label="Miniatures des pages" hidden></div>
                @endif
                <div id="scroll" tabindex="0" role="region" aria-label="{{ $photo ? 'Photo' : 'Page du PDF' }}">
                    @unless($photo)<div id="pf-stack"></div>@endunless
                    <div id="sheet" tabindex="0" role="group" aria-label="{{ $photo ? 'Photo à modifier' : 'Sélection dans le PDF. Utilisez les flèches pour viser, puis Entrée.' }}">
                        <div id="page-image"></div>
                        <div id="regions" aria-hidden="true"></div>
                        <span id="cursor" aria-hidden="true"></span>
                        <div id="patches"></div>
                        @if($photo)
                            <canvas id="retouch-preview" hidden aria-hidden="true"></canvas>
                            <canvas id="photo-ink" aria-hidden="true" hidden></canvas>
                            <canvas id="photo-preview" aria-hidden="true" hidden></canvas>
                            <div id="photo-surface" hidden>
                                <span id="repair-marker" hidden aria-hidden="true"></span>
                                <div id="photo-guides" aria-hidden="true"></div>
                                <div id="set-handles"></div>
                                <div id="art-handles" hidden></div>
                                <span id="layer-target" hidden></span>
                                <span id="retouch-target" hidden></span>
                                <span id="photo-band" hidden></span>
                                <div id="photo-box" hidden>
                                    @foreach(['nw', 'ne', 'se', 'sw'] as $corner)
                                        <span data-corner="{{ $corner }}"></span>
                                    @endforeach
                                </div>
                            </div>
                            <textarea id="art-inline" rows="2" maxlength="400" hidden aria-label="Texte de la bulle" placeholder="Écrivez ici"></textarea>
                        @endif
                        <canvas id="source-mask" hidden></canvas>
                        <div id="frame" hidden>
                            <canvas id="draft" hidden></canvas>
                            <textarea id="inline-text" hidden rows="1" wrap="off" maxlength="3000" spellcheck="false"
                                      aria-label="Modifier le texte sur la page" aria-describedby="inline-help" autocomplete="off"></textarea>
                            <span id="grip" hidden title="Déplacer le cadre" aria-hidden="true"></span>
                            <span data-handle="nw"></span><span data-handle="ne"></span>
                            <span data-handle="se"></span><span data-handle="sw"></span>
                        </div>
                    </div>
                </div>
                @unless($photo)</div>@endunless
            </div>
            <aside class="card inspector" id="{{ $photo ? 'photo-panel' : 'pf-side' }}" aria-label="Réglages et corrections">
                @if($photo)
                    @include('tools.photo-annotations')
                    @include('tools.photo-retouch')
                    @include('tools.photo-layers')
                    @include('tools.photo-settings')
                @endif
                <div id="idle">
                    <div class="detected">
                        <div class="zone-heading">
                            <h2>{{ $photo ? 'Zones détectées' : 'Sur cette page' }}</h2>
                            <button id="toggle-regions" aria-pressed="false" class="text-button">Voir les zones</button>
                        </div>
                        <div id="breakdown"></div>
                        <p id="zone-help">{{ $photo ? 'Touchez une zone pour la modifier. Le type proposé peut être corrigé.' : 'Touchez une catégorie pour parcourir les zones détectées.' }}</p>
                    </div>
                    <h2>{{ $photo ? 'Textes et logos modifiés' : 'Mes modifications' }}</h2>
                    <small id="review-summary" role="status" hidden></small>
                    <div id="history"></div>
                    <p id="guide">Vos modifications apparaîtront ici.</p>
                </div>
                <div id="settings" hidden>
                    <h2 id="editing">Modifier le texte</h2>
                    <label class="type-label" for="kind">Type de zone</label>
                    <select id="kind">
                        <option value="print">Texte imprimé</option>
                        <option value="handwriting">Texte manuscrit</option>
                        <option value="logo">Logo</option>
                        <option value="signature">Signature</option>
                        <option value="image">Photo ou image</option>
                    </select>
                    <div class="comparison">
                        <small>Original</small><div id="original"></div>
                        <div id="after" hidden><small>Aperçu de la correction</small><canvas id="proof"></canvas></div>
                    </div>
                    <div id="text-entry">
                        <label for="text">Votre texte</label>
                        <textarea id="text" rows="2" maxlength="3000" spellcheck="true" placeholder="Saisissez votre texte ici"></textarea>
                    </div>
                    <small id="recognition" role="status"></small>
                    <div id="readings"></div>
                    <div id="artwork" hidden>
                        <button id="image-text" class="secondary">Modifier le texte de l’image</button>
                        <input id="picture-file" type="file" accept="image/png,image/jpeg" hidden>
                        <button id="picture" class="secondary">Importer une image</button>
                        <button id="move" class="secondary">Déplacer ou redimensionner</button>
                        <small>PNG ou JPEG · 10 Mo maximum</small>
                    </div>
                    <button id="draw" class="secondary" hidden>Dessiner</button>
                    <div id="pen" hidden>
                        <span>Votre tracé</span>
                        <canvas id="drawing" width="900" height="350" aria-label="Dessinez ici avec le doigt, le stylet ou la souris"></canvas>
                        <button class="text-button" id="clear-drawing">Recommencer</button>
                    </div>
                    <label class="erase"><input id="erase" type="checkbox"> Effacer la zone</label>
                    <div class="style-row" id="typography">
                        <select id="family" aria-label="Police">
                            <option value="sans">Arial</option>
                            <option value="calibri">Calibri</option>
                            <option value="calibriLight">Calibri Light</option>
                            <option value="light">Segoe UI Light</option>
                            <option value="georgia">Georgia</option>
                            <option value="tahoma">Tahoma</option>
                            <option value="verdana">Verdana</option>
                            <option value="serif">Times</option>
                            <option value="mono">Courier</option>
                            <option value="script">Cursive</option>
                        </select>
                        <input id="size" aria-label="Taille en points" title="Taille en points" type="number" step="0.1" min="3" max="144">
                        <button id="bold" aria-label="Gras" aria-pressed="false" title="Gras">G</button>
                        <button id="italic" aria-label="Italique" aria-pressed="false" title="Italique">I</button>
                    </div>
                    <small id="style-info" role="status"></small>
                    @if ($photo)
                        <div id="photo-fonts">
                            <label class="erase" id="original-letters-row" hidden>
                                <input type="checkbox" id="original-letters"> Reprendre les lettres de la photo
                            </label>
                            <button type="button" class="text-button" id="font-import">Importer une police</button>
                            <input id="font-file" type="file" accept=".ttf,.otf,.woff,.woff2" hidden>
                            <small id="font-status" role="status"></small>
                            <details id="font-fine">
                                <summary>Comparer et ajuster les lettres</summary>
                                <div id="font-suggestions" hidden>
                                    <small>Polices proches du texte détecté</small>
                                    <div id="font-choices"></div>
                                </div>
                                <label for="font-width">Largeur <output id="width-value"></output></label>
                                <input id="font-width" type="range" min="65" max="145" value="100">
                                <div id="font-tracking">
                                    <label for="font-spacing">Espacement <output id="spacing-value"></output></label>
                                    <input id="font-spacing" type="range" min="-8" max="30" value="0">
                                </div>
                                <button type="button" class="text-button" id="font-reset">Rétablir les proportions</button>
                            </details>
                        </div>
                    @endif
                    <div id="scan-look">
                        <div class="scan-heading">
                            <label for="texture">Aspect scanné</label>
                            <output for="texture" id="texture-value">Auto</output>
                            <button type="button" class="text-button" id="texture-auto" aria-label="Rétablir l’aspect automatique" title="Rétablir l’aspect automatique">↺ Auto</button>
                        </div>
                        <input id="texture" type="range" min="0" max="200" value="100" step="5">
                        <div class="range-ends" aria-hidden="true"><span>Net</span><span>Plus doux</span></div>
                    </div>
                    <div class="palette">
                        <label id="ink-control">Encre <input id="ink" type="color"></label>
                        <label id="paper-control">Fond <input id="paper" type="color"></label>
                    </div>
                    <label class="erase" hidden><input id="keep-lines" type="checkbox" checked> Conserver les traits détectés</label>
                    <small id="fit-message" role="status"></small>
                    <div id="review-area" hidden>
                        <small id="review-reason" role="status"></small>
                        <label class="erase"><input id="review-check" type="checkbox"> J’ai vérifié cette zone</label>
                    </div>
                    <div class="decisions">
                        <button id="cancel" class="secondary">Annuler</button>
                        <button id="apply" class="primary">Appliquer</button>
                    </div>
                    <button id="remove" class="text-button" hidden>Retirer cette correction</button>
                    <small class="adjust">Cliquez sur une autre zone pour continuer. Les corrections valides sont appliquées, les textes incomplets restent en brouillon.</small>
                </div>
                <small class="caution">Remplacer ou effacer supprime les pixels du cadre dans la copie. « Ajouter » laisse le fond intact. {{ $photo ? 'Le PNG et le WebP conservent la transparence. En JPG et en PDF, le fond devient blanc.' : 'Le PDF téléchargé contient des images fixes, sans texte sélectionnable, champs actifs ni signatures numériques.' }} Vérifiez les zones sensibles avant tout partage.</small>
            </aside>
        </div>
        @unless($photo)
            @include('tools.pdf-overview', ['editing' => true])
        @endunless
    </section>
    @unless($photo)
        @include('tools.pdf-drafts-dialogs', ['editing' => true])
    @endunless
@endsection
