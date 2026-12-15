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
        <h1>{{ $meta['name'] }}</h1>
        <p>{{ $meta['description'] }}</p>
    </div>
    <section class="card converter file-tool" data-tool="{{ $tool }}" aria-label="{{ $meta['name'] }}">
        <noscript>Activez JavaScript dans votre navigateur pour traiter vos fichiers sur cet appareil.</noscript>
        <div id="notice" role="alert" hidden></div>
        <input id="document-file" type="file" accept="{{ $accept }}" @if($multiple) multiple @endif hidden>
        <div class="drop" id="drop">
            @include('tools.icon', ['icon' => $tool, 'color' => $meta['color'] ?? 'purple'])
            <button type="button" class="primary" id="browse" disabled>{{ $multiple ? 'Choisir des images' : ($mixed ? 'Choisir un fichier' : ($pdf ? 'Choisir un PDF' : 'Choisir une image')) }}</button>
            <span class="drag-help">{{ $multiple ? 'ou déposez vos images ici' : 'ou déposez votre fichier ici' }}</span>
            <small>{{ $pdf ? 'PDF' : ($mixed ? 'PDF, JPG, PNG ou WebP' : 'JPG, PNG ou WebP') }} · 20 Mo au total @if($multiple) · 1 à 20 images @elseif($pdf || $mixed) · 20 pages maximum par PDF @endif</small>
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
                </div>
            </div>
            <div id="file-result" hidden>
                <p id="file-comparison"></p>
                <a class="primary" id="file-save" download>Télécharger</a>
            </div>
        </div>
        <p id="file-progress" role="status" aria-live="polite"></p>
        @if($compress)
            <dialog id="preview-dialog" aria-label="Comparaison en grand format"></dialog>
        @endif
        <p class="privacy">{{ $compress ? 'Votre original reste intact. Tout se passe sur votre appareil.' : 'Vos fichiers restent sur votre appareil. Aucun envoi au serveur.' }}</p>
    </section>
    <section class="faq">
        @switch($tool)
            @case('compress')
                <h2>Comment réduire la taille d’un fichier ?</h2>
                <p>Choisissez un document ou une photo. Prokejem détecte son format et propose les réglages adaptés. Commencez par la compression équilibrée, comparez les tailles et vérifiez la lisibilité de la copie avant de la partager.</p>
                <details open><summary>Quels fichiers peut-on alléger ?</summary>
                    <p>Vous pouvez <a href="{{ route('tools.pdf-compressor') }}">compresser un PDF</a> tout en gardant le texte et les liens ou <a href="{{ route('tools.image-compressor') }}">compresser une image</a> en JPG ou WebP. Ajustez la qualité avec le curseur. Après la compression, choisissez « Agrandir » pour comparer l’original et la copie.</p>
                </details>
                @break
            @case('pdf-compressor')
                <h2>Comment compresser un PDF scanné ?</h2>
                <p>Pour un manuel ou un document en petits caractères, choisissez « Légère ». Pour un envoi par e-mail, essayez « Équilibrée ». Ajustez le curseur si nécessaire, puis comparez l’original et la copie en grand sur la page de votre choix.</p>
                <details><summary>Comment garder la qualité d’origine ?</summary>
                    <p>Avec « Qualité d’origine », seule la structure du PDF est optimisée. Les images gardent leurs pixels et le texte reste sélectionnable s’il l’était déjà. Le gain peut être faible, surtout sur un scan déjà compressé.</p>
                </details>
                <details><summary>À quoi sert la copie en images ?</summary>
                    <p>Par défaut, Prokejem optimise le PDF et allège les images compatibles. Si le résultat reste trop lourd, vous pouvez choisir de convertir les pages en images. Cette copie est destinée à la lecture. Les textes, liens et champs ne sont plus interactifs. Pour extraire le texte d’un scan, utilisez <a href="{{ route('tools.pdf-converter') }}">PDF en Word</a>.</p>
                </details>
                @break
            @case('image-compressor')
                <h2>Comment alléger une photo avant de l’envoyer ?</h2>
                <p>Choisissez un niveau de compression et ajustez la qualité avec le curseur. La taille maximale s’adapte à votre choix. Les petites images gardent leurs proportions sans être agrandies. Comparez les deux versions avant de télécharger la copie.</p>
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
            <p>La sélection est limitée à 20 Mo. @if($pdf || $mixed)Les PDF non protégés peuvent contenir jusqu’à 20 pages. @endif @unless($pdf)Les photos sont limitées à 40 mégapixels. Seule la première image d’un fichier animé est utilisée. @endunless Les images réencodées sont limitées à 10 mégapixels et 5 400 pixels de côté. Le traitement a lieu dans votre navigateur.</p>
        </details>
    </section>
    <div class="related"><a href="{{ route('tools.index') }}">Tous les outils</a><a href="{{ route('tools.convert') }}">Convertir un fichier →</a></div>
@endsection
