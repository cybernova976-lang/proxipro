@extends('tools.layout')
@push('head')
    @vite('resources/js/file-tools.js')
@endpush
@section('content')
    @php
        $compress = $tool === 'compress' || $meta['group'] === 'compress';
        $multiple = $tool === 'image-pdf';
        $pdf = in_array($tool, ['pdf-compressor', 'pdf-image'], true);
        $mixed = $tool === 'compress';
        $images = '.jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp';
        $accept = $pdf ? '.pdf,application/pdf' : ($mixed ? '.pdf,application/pdf,'.$images : $images);
        $button = match ($tool) {
            'image-pdf' => 'Créer le PDF',
            'pdf-image' => 'Extraire la page',
            'image-converter' => 'Convertir l’image',
            default => 'Compresser',
        };
    @endphp
    <div class="intro">
        <h1>@if($mixed)Compresser un fichier <span>gratuitement</span>@else{{ $meta['name'] }}@endif</h1>
        <p>{{ $meta['description'] }}</p>
        @include('tools.download-note')
    </div>
    <section class="card converter file-tool" data-tool="{{ $tool }}" aria-label="{{ $meta['name'] }}">
        <noscript>Activez JavaScript dans votre navigateur pour traiter vos fichiers sur cet appareil.</noscript>
        <div id="notice" role="alert" hidden></div>
        <input id="document-file" type="file" accept="{{ $accept }}" @if($multiple) multiple @endif hidden>
        <div class="drop" id="drop">
            @include('tools.icon', ['icon' => $tool, 'color' => $meta['color'] ?? 'purple'])
            <button type="button" class="primary" id="browse" disabled>{{ $multiple ? 'Choisir des images' : ($mixed ? 'Choisir un fichier' : ($pdf ? 'Choisir un PDF' : 'Choisir une image')) }}</button>
            <span class="drag-help">{{ $multiple ? 'ou déposez vos images ici' : 'ou déposez votre fichier ici' }}</span>
            <small>{{ $pdf ? 'PDF' : ($mixed ? 'PDF, JPG, PNG ou WebP' : 'JPG, PNG ou WebP') }} · 20 Mo au total @if($multiple) · 1 à 40 images @elseif($pdf || $mixed) · {{ $compress ? 20 : 40 }} pages maximum par PDF @endif</small>
        </div>
        <div id="file-panel" hidden>
            <div class="file-bar">
                <div><strong id="file-title" tabindex="-1"></strong><small id="file-details"></small></div>
                <button type="button" id="file-reset" class="text-button">Changer de fichier</button>
            </div>
            <div class="sheet">
                @if($multiple)
                    <div>
                        <h2>Ordre des pages</h2>
                        <ol id="image-list"></ol>
                    </div>
                @elseif($compress)
                    <div id="preview-host">
                        <div id="comparison-viewer">
                            <div class="preview-actions">
                                <div id="preview-switch" role="group" aria-label="Comparer les versions">
                                    <button type="button" id="view-original" aria-pressed="true">Original</button>
                                    <button type="button" id="view-copy" aria-pressed="false" hidden>Copie</button>
                                </div>
                                <button type="button" id="expand-preview" aria-haspopup="dialog">Agrandir</button>
                            </div>
                            <div id="file-preview"></div>
                            <select id="preview-page" aria-label="Page à comparer" hidden></select>
                        </div>
                    </div>
                @else
                    <div id="file-preview"></div>
                @endif
                <div class="file-settings">
                    @if($tool === 'pdf-image')
                        <label for="page-number">Page à extraire</label>
                        <select id="page-number"></select>
                    @endif
                    @if($compress)
                        <label for="size-limit">Taille maximale</label>
                        <select id="size-limit" aria-describedby="size-hint">
                            <option value="0">Sans limite · réglage manuel</option>
                            <option value="200">200 Ko</option>
                            <option value="500">500 Ko</option>
                            <option value="1000">1 Mo</option>
                            <option value="2000">2 Mo</option>
                            <option value="5000">5 Mo</option>
                            <option value="10000">10 Mo</option>
                            <option value="custom">Autre taille…</option>
                        </select>
                        <div id="size-custom" hidden>
                            <label for="size-kb">Limite en Ko</label>
                            <input id="size-kb" type="number" inputmode="numeric" min="1" max="20000" step="1" required placeholder="Ex. 750" aria-describedby="size-hint">
                        </div>
                        <small id="size-hint" hidden></small>
                        <div id="manual-settings">
                            <div class="compression-heading">
                                <strong id="level-label">Niveau de compression</strong>
                                <small id="custom-level" hidden>Sur mesure</small>
                            </div>
                            <div id="compression-level" role="group" aria-labelledby="level-label">
                                <button type="button" data-level="original" aria-pressed="false" hidden>Qualité d’origine<small>Gain limité</small></button>
                                <button type="button" data-level="light" aria-pressed="false">Légère<small>Détails fins</small></button>
                                <button type="button" data-level="balanced" aria-pressed="true">Équilibrée<small>Usage courant</small></button>
                                <button type="button" data-level="strong" aria-pressed="false">Forte<small>Poids réduit</small></button>
                            </div>
                            <div id="quality-control">
                                <div class="compression-heading">
                                    <label for="image-quality">Qualité des images</label>
                                    <output id="quality-value" for="image-quality"></output>
                                </div>
                                <input id="image-quality" type="range" min="40" max="95" step="1" value="80" aria-describedby="level-details">
                                <div class="quality-ends" aria-hidden="true"><span>Plus léger</span><span>Plus net</span></div>
                            </div>
                            <small id="level-details"></small>
                        </div>
                        <details id="pdf-options" hidden>
                            <summary><span id="pdf-summary">Texte et liens conservés</span></summary>
                            <label id="image-mode"><input type="checkbox" id="rasterize"> Créer une copie en images</label>
                            <small id="pdf-advice">Cette option peut alléger davantage un scan. Le texte de la copie ne sera plus sélectionnable et les liens et champs ne seront plus actifs.</small>
                            <small>Pour un PDF signé, conservez l’original. La copie ne conserve pas la signature numérique.</small>
                        </details>
                    @endif
                    @if($multiple)
                        <p>Les images apparaîtront dans l’ordre indiqué, sur des pages adaptées à leurs proportions. Les zones transparentes deviendront blanches.</p>
                    @else
                        <div id="format-control">
                            <label for="target-format">Format de sortie</label>
                            <select id="target-format">
                                <option value="jpg">JPG</option>
                                @unless($compress)<option value="png">PNG</option>@endunless
                                @unless($pdf)<option value="webp">WebP</option>@endunless
                            </select>
                            <small id="format-note"></small>
                        </div>
                    @endif
                    <button type="button" class="primary" id="process-file">{{ $button }}</button>
                    @if($compress)
                        <button type="button" class="text-button" id="cancel-size" hidden>Arrêter la compression</button>
                    @endif
                </div>
            </div>
            @if($compress)
                <p id="size-outcome" role="status" hidden></p>
            @endif
            <div id="file-result" hidden>
                <p id="file-comparison"></p>
                @if($compress)
                    <a class="primary" id="file-save" download>Télécharger</a>
                @else
                    <button type="button" class="primary" id="file-save">Télécharger</button>
                @endif
            </div>
        </div>
        <p id="file-progress" role="status" aria-live="polite"></p>
        @if($compress)
            <dialog id="preview-dialog" aria-label="Comparaison en grand format"></dialog>
        @endif
        <p class="privacy">{{ $compress ? 'Votre original reste intact. Tout se passe sur votre appareil.' : 'Vos fichiers sont convertis sur votre appareil et ne sont pas envoyés au serveur.' }}</p>
    </section>
    <section class="faq">
        @switch($tool)
            @case('compress')
                <h2>Comment compresser un fichier pour l’envoyer en ligne ?</h2>
                <p>Ouvrez votre document ou votre photo. Si le site de dépôt indique une limite, choisissez-la dans « Taille maximale ». Sinon, gardez le réglage manuel pour choisir la qualité. Cliquez sur « Compresser », vérifiez la lisibilité de la copie et téléchargez-la.</p>
                <details open><summary>Comment passer sous la limite de 2 Mo ou de 500 Ko ?</summary>
                    <p>Sélectionnez 2 Mo ou 500 Ko. Pour une limite différente, choisissez « Autre taille » et indiquez le nombre de Ko. Prokejem essaie plusieurs réglages à partir de l’original. Si le résultat dépasse encore la limite, le poids réel reste affiché.</p>
                </details>
                <details><summary>Puis-je compresser un fichier gratuitement sans créer de compte ?</summary>
                    <p>Oui. Vous pouvez faire plusieurs essais et télécharger la copie sans inscription. La compression se fait dans votre navigateur, y compris sur téléphone.</p>
                </details>
                <details><summary>Comment corriger une erreur sur un scan avant de l’alléger ?</summary>
                    <p>Travaillez à partir de l’original pour que les caractères soient faciles à lire. Vous pouvez <a href="{{ route('tools.pdf-editor') }}">modifier un PDF scanné</a> ou <a href="{{ route('tools.photo-editor') }}">corriger le texte d’une photo</a>. Téléchargez la copie corrigée, puis ouvrez-la ici.</p>
                </details>
                <details open><summary>Quels fichiers peut-on alléger ?</summary>
                    <p>Vous pouvez <a href="{{ route('tools.pdf-compressor') }}">compresser un PDF</a> tout en gardant le texte et les liens ou <a href="{{ route('tools.image-compressor') }}">compresser une image</a> en JPG ou WebP. Ajustez la qualité avec le curseur. Après la compression, choisissez « Agrandir » pour comparer l’original et la copie.</p>
                </details>
                @break
            @case('pdf-compressor')
                <h2>Comment compresser un PDF scanné ?</h2>
                <p>Si vous devez <a href="{{ route('tools.pdf-editor') }}">modifier le texte du PDF scanné</a>, faites-le avant de le compresser. Pour un dépôt en ligne, choisissez une taille maximale. Pour préserver les petits caractères, essayez « Légère » en mode manuel, puis comparez les deux versions en grand.</p>
                <details><summary>Comment garder la qualité d’origine ?</summary>
                    <p>Avec « Qualité d’origine », seule la structure du PDF est optimisée. Les images gardent leurs pixels et le texte reste sélectionnable s’il l’était déjà. Le gain peut être faible, surtout sur un scan déjà compressé.</p>
                </details>
                <details><summary>À quoi sert la copie en images ?</summary>
                    <p>Par défaut, Prokejem optimise le PDF et allège les images compatibles. Si le résultat reste trop lourd, vous pouvez choisir de convertir les pages en images. Cette copie est destinée à la lecture. Les textes, liens et champs ne sont plus interactifs. Pour extraire le texte d’un scan, utilisez <a href="{{ route('tools.pdf-converter') }}">PDF en Word</a>.</p>
                </details>
                @break
            @case('image-compressor')
                <h2>Comment alléger une photo avant de l’envoyer ?</h2>
                <p>Indiquez le poids maximal autorisé ou ajustez la qualité avec le curseur. Les petites images gardent leurs proportions sans être agrandies. Comparez les deux versions avant de télécharger la copie.</p>
                <details open><summary>JPG ou WebP pour une image transparente ?</summary>
                    <p>Le JPG remplace les zones transparentes par du blanc. Choisissez WebP pour garder la transparence ou <a href="{{ route('tools.image-converter') }}">convertissez l’image en PNG</a> pour conserver les contours sans compression avec perte.</p>
                </details>
                @break
            @case('pdf-image')
                <h2>Comment enregistrer une seule page de PDF en image ?</h2>
                <p>Ouvrez votre document et choisissez la page à extraire. Vérifiez l’aperçu, sélectionnez JPG pour une photo ou PNG pour du texte, puis téléchargez l’image. Vous pouvez changer de page sans rouvrir le PDF.</p>
                <details open><summary>Puis-je réutiliser le texte de la page ?</summary>
                    <p>Une capture en JPG ou PNG conserve l’aspect de la page. Pour réutiliser les phrases dans un document modifiable, <a href="{{ route('tools.pdf-converter') }}">convertissez le PDF en Word</a>.</p>
                </details>
                @break
            @case('image-pdf')
                <h2>Comment réunir plusieurs photos en PDF ?</h2>
                <p>Sélectionnez vos images en une fois. Utilisez les flèches pour les déplacer, puis créez le PDF. Chaque page reprend les proportions de sa photo, en portrait ou en paysage. Le plus grand côté ne dépasse pas 29,7 cm.</p>
                <details open><summary>Comment préparer mes photos de documents ?</summary>
                    <p>Posez les documents à plat et photographiez-les de face. Si vous devez ajouter une légende, <a href="{{ route('tools.photo-editor') }}">modifiez la photo</a> avant de la convertir. Les images du PDF sont enregistrées au format JPEG sur fond blanc.</p>
                </details>
                @break
            @case('image-converter')
                <h2>Comment convertir une image en JPG, PNG ou WebP ?</h2>
                <p>Sélectionnez la photo, puis un format différent de celui du fichier d’origine. Choisissez JPG pour une photo à partager, PNG pour un logo ou un graphique, et WebP pour une image destinée au web.</p>
                <details open><summary>Que devient le fond transparent ?</summary>
                    <p>Les formats PNG et WebP conservent les zones transparentes. Le JPG les remplace par un fond blanc. Pour réduire le poids d’un fichier, utilisez aussi <a href="{{ route('tools.image-compressor') }}">Compresser une image</a>.</p>
                </details>
                @break
        @endswitch
        @if($compress)
            <details><summary>Pourquoi le fichier ne devient-il pas toujours plus léger ?</summary>
                <p>Un document déjà optimisé peut prendre plus de place après traitement. Si le poids ne diminue pas, essayez un autre réglage ou gardez l’original.</p>
            </details>
        @endif
        <details><summary>Quelles sont les limites de traitement ?</summary>
            <p>La sélection est limitée à 20 Mo. @if($pdf || $mixed)Les PDF non protégés peuvent contenir jusqu’à {{ $compress ? 20 : 40 }} pages. @endif @unless($pdf)Les photos sont limitées à 40 mégapixels. Seule la première image d’un fichier animé est utilisée. @endunless Les images réencodées sont limitées à 10 mégapixels et 5 400 pixels de côté. Le traitement a lieu dans votre navigateur.</p>
        </details>
    </section>
    <div class="related"><a href="{{ route('tools.index') }}">Tous les outils</a><a href="{{ route('tools.convert') }}">Convertir un fichier →</a></div>
@endsection
