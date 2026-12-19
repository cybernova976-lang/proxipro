<section class="social-templates" aria-labelledby="social-title">
    <h2 id="social-title">Modèles pour les réseaux sociaux</h2>
    <p>Choisissez un format puis personnalisez le texte, les couleurs et les images.</p>
    <div id="template-grid" data-example="{{ asset('images/home/artisan-maison-640.webp') }}">
        @foreach([
            'square'=>['Services','Carré','1080 × 1080'],
            'portrait'=>['Jardinage','Portrait','1080 × 1350'],
            'story'=>['Évasion','Story','1080 × 1920'],
            'wide'=>['Recrutement','Bannière','1200 × 630'],
        ] as $key=>[$name,$format,$size])
            <button type="button" class="card" data-social="{{ $key }}" disabled>
                <span class="social-preview"><canvas aria-hidden="true"></canvas></span>
                <strong>{{ $name }} <span aria-hidden="true">↗</span></strong>
                <small>{{ $format }} · {{ $size }} px</small>
            </button>
        @endforeach
    </div>
</section>
