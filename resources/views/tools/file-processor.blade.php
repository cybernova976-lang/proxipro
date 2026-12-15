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
                @else
                    <div id="file-preview"></div>
                @endif
                <div class="file-settings">
                    @if($tool === 'pdf-image')
                        <label for="page-number">Page à extraire</label>
                        <select id="page-number"></select>
                    @endif
                    @if($compress)
                        <label for="compression-level">Niveau de compression</label>
                        <select id="compression-level">
                            <option value="light">Légère · priorité aux détails</option>
                            <option value="balanced" selected>Équilibrée · usage courant</option>
                            <option value="strong">Forte · priorité au poids</option>
                        </select>
                        <small id="level-details"></small>
                        <p id="flatten-warning" hidden>Les pages deviennent des images fixes. Le texte ne sera plus sélectionnable. Les liens, champs interactifs et signatures numériques seront perdus dans la copie.</p>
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
        <p class="privacy">Vos fichiers restent sur votre appareil. Aucun envoi au serveur.</p>
    </section>
    <section class="faq">
        @switch($tool)
            @case('compress')
                <h2>Comment réduire la taille d’un fichier ?</h2>
                <p>Choisissez un document ou une photo. Prokejem détecte son format et propose les réglages adaptés. Commencez par la compression équilibrée, comparez les tailles et vérifiez la lisibilité de la copie avant de la partager.</p>
                <details open><summary>Quels fichiers peut-on alléger ?</summary>
                    <p>Pour un dossier numérisé, vous pouvez <a href="{{ route('tools.pdf-compressor') }}">compresser un PDF</a> en gardant les dimensions des pages. La copie contient des images fixes et perd les éléments interactifs. Pour une photo, vous pouvez <a href="{{ route('tools.image-compressor') }}">compresser une image</a> en JPG ou en WebP.</p>
                </details>
                @break
            @case('pdf-compressor')
                <h2>Comment compresser un PDF scanné ?</h2>
                <p>Choisissez le PDF et vérifiez l’aperçu de la première page. La compression réduit la résolution des scans et réencode chaque page en JPEG. Si vous devez encore lire des caractères fins ou un tampon, privilégiez la compression légère.</p>
                <details open><summary>Qu’est-ce qui change dans le document ?</summary>
                    <p>L’ordre et les dimensions des pages sont conservés. Le texte sélectionnable, les champs, les liens, les pièces jointes et les signatures numériques ne sont pas conservés. Gardez le fichier original, notamment pour un document signé. Pour récupérer le texte, utilisez <a href="{{ route('tools.pdf-converter') }}">PDF en Word</a> avant la compression.</p>
                </details>
                @break
            @case('image-compressor')
                <h2>Comment alléger une photo avant de l’envoyer ?</h2>
                <p>Choisissez une image et un niveau de compression. Le plus grand côté est limité à 3 200, 2 000 ou 1 280 pixels selon le réglage. La copie respecte les proportions et les petites images ne sont pas agrandies.</p>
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
                <p>Un PDF composé de texte ou une image déjà optimisée peut prendre plus de place après traitement. Si le poids ne diminue pas, essayez un autre réglage ou gardez l’original.</p>
            </details>
        @endif
        <details><summary>Quelles sont les limites de traitement ?</summary>
            <p>La sélection est limitée à 20 Mo. @if($pdf || $mixed)Les PDF non protégés peuvent contenir jusqu’à 20 pages. @endif @unless($pdf)Les photos sont limitées à 40 mégapixels. Seule la première image d’un fichier animé est utilisée. @endunless Les images produites sont limitées à 10 mégapixels et 5 400 pixels de côté. Le traitement a lieu dans votre navigateur.</p>
        </details>
    </section>
    <div class="related"><a href="{{ route('tools.index') }}">Tous les outils</a><a href="{{ route('tools.convert') }}">Convertir un fichier →</a></div>
@endsection
