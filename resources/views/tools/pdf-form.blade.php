@extends('tools.layout')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/pdf-form.css') }}?v={{ filemtime(public_path('css/pdf-form.css')) }}">
    @vite('resources/js/pdf-form/index.js')
@endpush

@section('content')
<div class="pf" id="pdf-form">
    <noscript>Activez JavaScript pour remplir votre document sur cet appareil.</noscript>
    <div id="notice" role="alert" hidden></div>
    <div id="pf-welcome">
        <section id="pf-account" class="card" data-api="{{ route('form-drafts.index', [], false) }}" data-member="{{ auth()->check() ? '1' : '0' }}">
            <div class="pf-account-head">
                <svg width="26" height="26" viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="4" width="15" height="12" rx="2"/><path d="M6 20h6m-3-4v4"/><rect x="14" y="9" width="8" height="12" rx="1.5" fill="white"/><path d="M18 18h.1"/></svg>
                <div><h2>Mes formulaires synchronisés</h2>
                    <p id="pf-account-info">Commencez sur ordinateur, continuez sur téléphone avec le même compte Prokejem.</p>
                </div>
                <button type="button" class="secondary" id="pf-account-refresh">{{ auth()->check() ? 'Actualiser' : 'Se connecter' }}</button>
            </div>
            <div id="pf-online-list" class="pf-draft-rows"></div>
        </section>
        <section id="pf-drafts" class="card" aria-labelledby="pf-drafts-title" hidden>
            <h2 id="pf-drafts-title">Reprendre mon travail</h2>
            <p>Brouillons de ce navigateur, sans compte. Ils expirent après 7 jours d’inactivité.</p>
            <div id="pf-draft-list" class="pf-draft-rows"></div>
        </section>
        <section class="pf-hero card">
            <div class="pf-pitch">
                <h1>Remplir un formulaire <span>PDF</span></h1>
                <p>Écrivez sur les lignes, cochez les cases et signez directement sur le document, même à partir d’une photo.</p>
                <div class="pf-storage">
                    <label><input id="pf-auto" type="checkbox" checked> Sauvegarde automatique sans compte</label>
                    <small id="pf-storage-hint">Le fichier et vos réponses restent 7 jours dans ce navigateur après votre dernière activité. Sur un appareil partagé, décochez cette option.</small>
                </div>
                <div id="drop" class="pf-drop">
                    <input type="file" id="document-file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" hidden>
                    <button class="primary" type="button" id="browse" disabled>
                        <svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V3m-6 6 6-6 6 6M4 15v4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4"/></svg>
                        Choisir mon formulaire
                    </button>
                    <small>Ou déposez un PDF, JPG ou PNG ici</small>
                    <small>20 Mo maximum · 20 pages par PDF</small>
                </div>
                <button class="text-button" type="button" id="sample" disabled>Essayer avec un exemple <span aria-hidden="true">→</span></button>
            </div>
            <div class="pf-visual" aria-hidden="true">
                <div class="pf-paper">
                    <div class="pf-emblem"><i></i><i></i><i></i></div>
                    <strong>Fiche d’inscription</strong>
                    <span>Nom et prénom</span>
                    <b>Camille Martin</b>
                    <span>Adresse e-mail</span>
                    <b class="pf-writing">camille@exemple.fr</b>
                    <span>Disponibilités</span>
                    <div class="pf-check-example"><i>✓</i> Matin <i></i> Après-midi</div>
                    <span>Signature</span>
                    <svg width="113" height="40" viewBox="0 0 113 40"><path d="M21 21C63 -13 26 1 11 22S31 39 48 13C40 29 36 35 46 21S50 21 51 24S58 14 62 17S60 24 66 22L92 12M11 36 107 21"/></svg>
                </div>
                <svg class="pf-pointer" viewBox="0 0 40 48" width="38" height="46"><path d="M4 3l32 19-14 4 8 15-7 4-9-16-10 9Z" stroke="white" fill="#5147ef"/></svg>
            </div>
        </section>
        <p class="pf-private"><svg width="19" height="21" viewBox="0 0 24 24" aria-hidden="true"><path d="m12 2 9 4v5c0 6-5 10-9 11-4-1-9-5-9-11V6Z M8 12l3 3 5-6"/></svg>
            Aucun envoi au serveur sans votre accord pour synchroniser ce formulaire.</p>
        <section class="pf-steps">
            <div><b>01</b><h2>Ouvrez le document</h2><p>Formulaire interactif, feuille scannée ou photo prise avec votre téléphone.</p></div>
            <div><b>02</b><h2>Remplissez les zones</h2><p>Suivez les repères violets ou touchez un espace libre. Réutilisez une réponse sur plusieurs pages.</p></div>
            <div><b>03</b><h2>Vérifiez et signez</h2><p>Tracez votre signature au doigt ou à la souris. Téléchargez une copie PDF en gardant votre original.</p></div>
        </section>
        <section class="faq">
            <h2>Comment remplir un formulaire PDF en ligne ?</h2>
            <details><summary>Comment passer de mon ordinateur à mon téléphone ?</summary>
                <p>Dans le formulaire, choisissez « Synchroniser », connectez-vous et confirmez le compte. Le fichier, les réponses, les photos et les signatures sont transmis à Prokejem et chiffrés sur le serveur. Après confirmation, le brouillon du compte remplace le brouillon local.</p>
                <p>Attendez « Synchronisé » ou choisissez « Pause ». Sur votre autre appareil, connectez-vous au même compte et ouvrez « Mes formulaires synchronisés » puis « Reprendre ». Une connexion Internet est nécessaire. Chaque compte peut conserver 10 brouillons, qui expirent après 7 jours sans modification. La suppression sur le compte s’applique à tous les appareils.</p>
            </details>
            <details open><summary>Comment écrire sur un formulaire scanné ?</summary>
                <p>Ouvrez votre fichier puis sélectionnez un repère. Pour compléter une zone non repérée, choisissez « Texte » et touchez le papier à l’endroit voulu. Déplacez la réponse avec sa poignée et ajustez sa largeur. Les repères ne figurent pas dans le PDF téléchargé.</p>
            </details>
            <details><summary>Comment remplir une date, un horaire ou un choix déjà imprimé ?</summary>
                <p>Touchez les pointillés reconnus et saisissez la date ou l’heure en une fois, par exemple « 06012027 » ou « 0830 ». Vous pouvez aussi utiliser le calendrier ou le sélecteur d’heure. Prokejem place les chiffres de part et d’autre des séparateurs imprimés.</p>
                <p>Si les options imprimées sont repérées, touchez votre choix pour le souligner. Touchez une autre option pour changer de réponse ou la même pour l’effacer. Vérifiez le résultat dans « Aperçu ».</p>
            </details>
            <details><summary>Comment remplir plusieurs pages ou un formulaire Cerfa ?</summary>
                <p>Faites défiler le document pour passer d’une page à l’autre ou touchez une miniature pour y aller directement. Un point vert indique la présence de réponses. Utilisez le bouton du panneau pour agrandir la zone de travail. Les champs PDF classiques restent interactifs. Sur un scan, les repères proposés sont indicatifs. Les PDF chiffrés, les formulaires XFA et les documents déjà signés numériquement nécessitent un lecteur adapté.</p>
            </details>
            <details><summary>Comment saisir une date ou écrire sans cases ?</summary>
                <p>Cliquez sur le champ dans le document et écrivez par exemple 15/04/1990. Quand vous quittez le champ, les chiffres se placent dans les cases. Pour garder le texte en continu, activez « Texte libre » au-dessus du document. Vérifiez le format demandé par l’organisme avant l’envoi.</p>
            </details>
            <details><summary>Comment corriger une réponse et copier du texte ?</summary>
                <p>Touchez une réponse pour la modifier ou choisir sa couleur. Sélectionnez quelques mots et choisissez « Gras » ou « Italique ». Pour reprendre du texte imprimé, choisissez « Sélectionner », surlignez le passage puis utilisez « Copier » ou « Insérer ». Sur une photo ou un scan, lancez la lecture du texte et vérifiez les mots reconnus.</p>
            </details>
            <details><summary>Comment changer de document ?</summary>
                <p>Choisissez « Remplacer » pour ouvrir un autre fichier ou « Retirer » pour revenir à l’accueil de l’outil. Le fichier d’origine reste sur votre appareil.</p>
            </details>
            <details><summary>Comment ajouter une photo d’identité ?</summary>
                <p>Touchez un cadre repéré, déposez une image dessus ou choisissez « Photo » pour ajouter une image JPG ou PNG de 10 Mo maximum. Placez-la et vérifiez le cadrage avant le téléchargement.</p>
            </details>
            <details><summary>Puis-je dater et signer le PDF sur mon téléphone ?</summary>
                <p>Choisissez « Date » pour insérer la date du jour ou saisir une autre date. Avec « Signer », tracez votre propre signature puis touchez son emplacement. La signature dessinée est une image, sans certificat numérique.</p>
            </details>
            <details><summary>Comment reprendre un formulaire après une pause ?</summary>
                <p>Avec la sauvegarde locale, attendez « Enregistré » avant de fermer l’onglet ou choisissez « Pause ». Revenez ici avec le même appareil et le même profil de navigateur, puis choisissez « Reprendre ». Aucun compte n’est nécessaire. Le brouillon local comprend le fichier, les réponses, les photos et les signatures placées. Toute personne utilisant ce profil peut le rouvrir.</p>
                <p>Supprimez le brouillon après usage sur un appareil partagé. Les brouillons expirés sont effacés à la prochaine ouverture de l’outil. La navigation privée ou l’effacement des données du site peuvent les faire disparaître plus tôt. Téléchargez votre PDF pour garder une copie durable.</p>
            </details>
            <details><summary>Que devient mon fichier après la saisie ?</summary>
                <p>Les réponses, signatures et fichiers sont traités dans votre navigateur. Les éléments ajoutés librement sont intégrés au PDF téléchargé et restent modifiables dans le brouillon. Pour modifier un texte déjà imprimé, ouvrez l’<a href="{{ route('tools.pdf-editor') }}">éditeur de PDF scanné</a>.</p>
            </details>
        </section>
        <div class="related">
            <a href="{{ route('tools.pdf-editor') }}">Modifier un PDF →</a>
            <a href="{{ route('tools.image-pdf') }}">Regrouper des photos en PDF →</a>
            <a href="{{ route('tools.pdf-compressor') }}">Compresser le PDF →</a>
        </div>
    </div>
    <p id="pf-progress" role="status" hidden></p>
    <section id="pf-work" aria-label="Remplissage du document" hidden>
        <div class="pf-top">
            <div class="pf-file">
                <strong id="pf-name"></strong>
                <button type="button" id="pf-replace" title="Remplacer le document">
                    <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h17l-4-4m5 14H4l4 4"/></svg>Remplacer
                </button>
                <button type="button" id="pf-close" title="Retirer le document de cette page">
                    <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3m-10 0 1 15h12l1-15M10 10v7m4-7v7"/></svg>Retirer
                </button>
            </div>
            <div class="pf-actions">
                <button type="button" class="secondary" id="pf-toggle-side" aria-controls="pf-side" aria-expanded="true" aria-label="Masquer le panneau" title="Masquer le panneau">
                    <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><rect x="2.5" y="4" width="19" height="16" rx="2.5"/><path d="M15 4v16m-8-11 3 3-3 3"/></svg>
                    <span>Masquer le panneau</span>
                </button>
                <button type="button" class="secondary" id="pf-undo" title="Annuler (Ctrl + Z)" aria-label="Annuler" disabled>↶</button>
                <button type="button" class="secondary" id="pf-redo" title="Rétablir (Ctrl + Y)" aria-label="Rétablir" disabled>↷</button>
                <button type="button" class="primary" id="download" disabled>
                    <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v13m-5-5 5 5 5-5M4 15v4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4"/></svg>Télécharger le PDF
                </button>
            </div>
        </div>
        <div class="pf-savebar">
            <span id="pf-save-status" role="status"></span>
            <button type="button" id="pf-sync">Synchroniser</button>
            <button type="button" id="pf-pause">Pause</button>
            <button type="button" id="pf-storage-options" aria-haspopup="dialog">Sauvegarde</button>
        </div>
        <div class="pf-desk">
            <div class="pf-canvas card">
                <div class="pf-bar" role="group" aria-label="Outils de remplissage">
                    @foreach(['text' => ['T','Texte'], 'tick' => ['✓','Cocher'], 'cross' => ['×','Croix'], 'date' => ['','Date'], 'photo' => ['','Photo'], 'sign' => ['','Signer']] as $type => [$symbol,$label])
                        <button type="button" data-place="{{ $type }}" aria-pressed="{{ $type === 'text' ? 'true' : 'false' }}">
                            @if($type === 'date')
                                <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4m8-4v4m-8 7h3m-3 3h7"/></svg>
                            @elseif($type === 'photo')
                                <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="9" cy="9" r="2"/><path d="m4 18 5-5 3 3 4-5 5 6"/></svg>
                            @elseif($type === 'sign')
                                <svg viewBox="0 0 24 24" width="19" height="19" aria-hidden="true"><path d="m3 17 2-6 10-9 4 4L9 16Zm9-12 4 4M2 22q6-5 10-2t9-1"/></svg>
                            @else
                                <b aria-hidden="true">{{ $symbol }}</b>
                            @endif
                            {{ $label }}
                        </button>
                    @endforeach
                    <button data-place="select" type="button" aria-pressed="false" title="Sélectionner et copier du texte">
                        <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M8 3h6m-3 0v18m-3 0h6M3 7h4m-4 5h4m-4 5h4M15 7h6m-6 5h6m-6 5h6"/></svg>Sélectionner
                    </button>
                    <button id="pf-review" type="button" aria-pressed="false">
                        <svg viewBox="0 0 24 24" width="19" height="19" aria-hidden="true"><path d="M2 12q10-15 20 0-10 15-20 0Z"/><circle cx="12" cy="12" r="3"/></svg>Aperçu
                    </button>
                </div>
                <div class="pf-nav">
                    <div id="pf-pages-bar" hidden>
                        <button type="button" id="pf-toggle-pages" aria-controls="pf-numbers" aria-expanded="true" aria-label="Masquer les miniatures" title="Masquer les miniatures">
                            <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><rect x="2" y="3" width="20" height="18" rx="2"/><path d="M9 3v18M5 8h1m-1 4h1m-1 4h1"/></svg>
                        </button>
                        <button type="button" id="pf-overview" aria-haspopup="dialog" title="Vue d’ensemble">
                            <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                            <span id="pf-overview-label"></span>
                        </button>
                    </div>
                    <div class="pf-steppers">
                        <button id="pf-prev" aria-label="Page précédente">‹</button>
                        <label class="pf-pages"><select id="pf-page" aria-label="Page"></select> <span id="pf-count"></span></label>
                        <button id="pf-next" aria-label="Page suivante">›</button>
                    </div>
                    <div id="pf-inline" role="group" aria-label="Saisie sur la page">
                        <button type="button" id="pf-inline-bold" aria-label="Gras sur la page" aria-pressed="false" title="Gras (Ctrl + B)" disabled>G</button>
                        <button type="button" id="pf-inline-italic" aria-label="Italique sur la page" aria-pressed="false" title="Italique (Ctrl + I)" disabled>I</button>
                        <button type="button" id="pf-inline-free" aria-pressed="false" title="Écrire sans cases dans le champ sélectionné" disabled>Texte libre</button>
                    </div>
                    <div class="pf-zoom-controls">
                        <button id="pf-out" aria-label="Réduire le zoom">−</button>
                        <button id="pf-zoom" title="Ajuster à la largeur">100 %</button>
                        <button id="pf-in" aria-label="Agrandir">+</button>
                    </div>
                </div>
                <div class="pf-view">
                    <div id="pf-numbers" role="group" aria-label="Miniatures des pages" hidden></div>
                    <div id="pf-scroll" tabindex="0" role="region" aria-label="Pages du document">
                        <div id="pf-stack"></div>
                    </div>
                </div>
            </div>
            <aside class="card pf-side" id="pf-side" aria-label="Options de remplissage">
                <div class="pf-stat"><strong id="pf-total">0 réponse</strong><label><input id="guides" type="checkbox" checked> Repères</label></div>
                <div id="pf-ink" role="group" aria-label="Couleur du texte">
                    <span>Couleur du texte</span>
                    <div class="pf-palette">
                        @foreach(['#131313'=>'Noir', '#172443'=>'Bleu nuit', '#154bcc'=>'Bleu', '#b91c32'=>'Rouge', '#007554'=>'Vert'] as $color => $name)
                            <button type="button" data-ink="{{ $color }}" title="{{ $name }}" aria-label="{{ $name }}" aria-pressed="false" style="--swatch:{{ $color }}"></button>
                        @endforeach
                        <label class="pf-custom" title="Choisir une autre couleur"><input type="color" id="pf-color" value="#172443" aria-label="Autre couleur"></label>
                    </div>
                </div>
                <p id="pf-hint" role="status"></p>
                <small id="pf-warning" hidden></small>
                <button class="secondary" type="button" id="pf-jump">Champ suivant →</button>
                <div id="pf-selection" hidden>
                    <button type="button" id="pf-read" class="secondary">Lire le texte du scan</button>
                    <label for="pf-extract">Texte sélectionné</label>
                    <textarea id="pf-extract" placeholder="Sélectionnez un passage sur la page" rows="3" autocomplete="off" spellcheck="false"></textarea>
                    <div class="pf-row">
                        <button type="button" id="pf-copy" class="secondary">Copier</button>
                        <button type="button" id="pf-insert" class="primary">Insérer</button>
                    </div>
                    <button type="button" id="pf-edit-answer" class="secondary" hidden>Corriger cette réponse</button>
                    <button type="button" id="pf-correct" class="secondary">Corriger le texte imprimé ↗</button>
                    <button type="button" id="pf-back">Revenir au remplissage</button>
                </div>
                <div id="pf-panel" hidden>
                    <label id="pf-label" for="pf-value">Votre réponse</label>
                    <div id="pf-layout" hidden>
                        <div class="pf-switch" role="group" aria-label="Mode de saisie">
                            <button id="pf-original" type="button"></button>
                            <button id="pf-free" type="button">Texte libre</button>
                        </div>
                        <small id="pf-rule"></small>
                    </div>
                    <textarea id="pf-value" rows="2" placeholder="Écrivez ici" autocomplete="off" spellcheck="false"></textarea>
                    <div id="pf-format" class="pf-row" role="group" aria-label="Style de la réponse" hidden>
                        <button id="pf-bold" type="button" aria-pressed="false" title="Gras (Ctrl + B)"><b>G</b> Gras</button>
                        <button id="pf-italic" type="button" aria-pressed="false" title="Italique (Ctrl + I)"><i>I</i> Italique</button>
                    </div>
                    <div id="pf-style">
                        <label>Taille <input id="pf-size" type="number" step="1" min="5" max="72" value="11" aria-label="Taille en points"></label>
                        <div class="pf-nudge">
                            <button id="pf-up" type="button" title="Monter le texte" aria-label="Monter le texte">↑</button>
                            <button id="pf-down" type="button" title="Descendre le texte" aria-label="Descendre le texte">↓</button>
                        </div>
                    </div>
                    <p id="pf-fit" hidden></p>
                    <div id="pf-writing" class="pf-row">
                        <input id="pf-picker" type="date" aria-label="Choisir la date" hidden>
                        <button id="pf-select-all" type="button">Tout sélectionner</button>
                        <button id="pf-copy-value" type="button">Copier</button>
                        <button id="pf-date" type="button">Date du jour</button>
                    </div>
                    <button id="pf-new-photo" type="button" class="secondary" hidden>Changer la photo</button>
                    <div class="pf-edit">
                        <button id="pf-remove" type="button">Retirer</button>
                        <button id="pf-done" type="button" class="primary">Terminé</button>
                    </div>
                </div>
                <p id="pf-feedback" role="status" hidden></p>
                <details id="pf-reuse" hidden open>
                    <summary>Réutiliser une réponse</summary>
                    <div id="pf-values"></div>
                </details>
                <p class="pf-note">Téléchargez la copie pour la conserver durablement. Les ajouts libres seront intégrés à la page.</p>
            </aside>
        </div>
    </section>
    <dialog id="pf-overview-dialog" aria-labelledby="pf-overview-title">
        <div class="pf-stat"><h2 id="pf-overview-title">Toutes les pages</h2><button type="button" class="secondary" id="pf-overview-close">Fermer</button></div>
        <p>Choisissez une page. Le point vert indique la présence de réponses.</p>
        <div id="pf-thumbnails"></div>
    </dialog>
    <input type="file" id="pf-picture" accept="image/jpeg,image/png" hidden>
    <dialog id="pf-sign-dialog" aria-labelledby="pf-sign-title">
        <h2 id="pf-sign-title">Tracer ma signature</h2>
        <p>Utilisez votre doigt ou la souris. Ce dessin ne contient aucun certificat numérique.</p>
        <canvas id="signature-pad" width="1100" height="380" aria-label="Zone de signature"></canvas>
        <div class="pf-dialog-buttons">
            <button type="button" id="pf-erase">Effacer</button>
            <button type="button" id="pf-cancel">Annuler</button>
            <button type="button" class="primary" id="pf-sign-ok" disabled>Placer ma signature</button>
        </div>
    </dialog>
    <dialog id="pf-transfer" aria-labelledby="pf-transfer-title">
        <h2 id="pf-transfer-title">Corriger le texte imprimé</h2>
        <p>Une copie avec vos réponses s’ouvrira dans un nouvel onglet. Cette page restera ouverte. Dans l’éditeur, cliquez sur le texte à corriger.</p>
        <p>La copie exportée par l’éditeur sera figée. Pour garder les champs et les liens actifs, téléchargez le PDF depuis le formulaire.</p>
        <div class="pf-dialog-buttons">
            <button type="button" id="pf-cancel-transfer">Annuler</button>
            <a id="pf-editor" class="primary" href="{{ route('tools.pdf-editor') }}" target="_blank" rel="noopener noreferrer">Ouvrir l’éditeur</a>
        </div>
    </dialog>
    <dialog id="pf-login-dialog" aria-labelledby="pf-login-title">
        <h2 id="pf-login-title">Retrouver mon formulaire sur mes appareils</h2>
        <p id="pf-login-info">Connectez-vous au même compte Prokejem sur vos deux appareils.</p>
        <div class="pf-dialog-buttons">
            <button type="button" id="pf-login-cancel">Fermer</button>
            <a class="secondary" href="{{ route('register', ['continue'=>'pdf-form','from_tool'=>'pdf-form']) }}">Créer un compte</a>
            <a class="primary" href="{{ route('login', ['continue'=>'pdf-form','from_tool'=>'pdf-form']) }}">Se connecter</a>
        </div>
    </dialog>
    <dialog id="pf-storage-dialog" aria-labelledby="pf-storage-title">
        <h2 id="pf-storage-title">Sauvegarde sur cet appareil</h2>
        <p id="pf-storage-description"></p>
        <div class="pf-dialog-buttons">
            <button type="button" id="pf-storage-cancel">Annuler</button>
            <button type="button" class="primary" id="pf-storage-confirm"></button>
        </div>
    </dialog>
    <dialog id="pf-unsaved" aria-labelledby="pf-unsaved-title">
        <h2 id="pf-unsaved-title">Retirer le document ?</h2>
        <p id="pf-unsaved-info"></p>
        <div class="pf-dialog-buttons">
            <button type="button" id="pf-stay">Continuer à remplir</button>
            <button type="button" class="primary" id="pf-discard">Retirer sans enregistrer</button>
        </div>
    </dialog>
</div>
@endsection
