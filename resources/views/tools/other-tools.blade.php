@php
    $pages = \App\Support\ToolCatalog::SHARE_PAGES;
    $picks = \App\Support\ToolCatalog::shortcuts($tool);
    $pdfAction = match ($tool) {
        'pdf-form' => 'pdf-editor',
        'pdf-editor' => 'pdf-form',
        default => null,
    };
    $links = [
        'pdf-editor' => 'Éditeur PDF', 'pdf-form' => 'Signer un PDF', 'photo-editor' => 'Éditeur photo',
        'image-pdf' => 'Photo en PDF', 'pdf-compressor' => 'Alléger un PDF', 'image-compressor' => 'Alléger une photo',
        'image-converter' => 'Convertir une photo', 'vat-calculator' => 'Calcul de TVA', 'quote-to-invoice' => 'Devis en facture',
        'create-quote' => 'Créer un devis', 'create-invoice' => 'Facturer',
    ];
@endphp
<nav class="other-tools" aria-label="Changer d’outil">
    <div class="other-tools__quick">
        @foreach($picks as $key)
            <a href="{{ \App\Support\ToolCatalog::shareUrl($key) }}" @if($key === $pdfAction) class="other-tools__pdf" @endif>
                @include('tools.icon', ['icon' => $key, 'color' => $pages[$key]['color'] ?? 'indigo'])
                @if($key === $pdfAction)
                    <span>{{ $key === 'pdf-editor' ? 'Modifier un PDF scanné' : 'Remplir un formulaire PDF' }}</span>
                @else
                    <span>{{ $links[$key] ?? $pages[$key]['card_title'] }}</span>
                @endif
            </a>
        @endforeach
    </div>
    <details>
        <summary>
            <svg width="19" height="19" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                <rect x="2" y="2" width="6" height="6" rx="1.4"/><rect x="12" y="2" width="6" height="6" rx="1.4"/>
                <rect x="2" y="12" width="6" height="6" rx="1.4"/><rect x="12" y="12" width="6" height="6" rx="1.4"/>
            </svg>
            <span>Autres outils<svg width="13" height="13" viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m2 5 5 5 5-5"/></svg></span>
        </summary>
        <div class="other-tools__groups">
            @foreach(\App\Support\ToolCatalog::DIRECTORY as $section => $keys)
                <div>
                    <strong>{{ $section }}</strong>
                    @foreach($keys as $key)
                        @continue($key === $tool)
                        <a href="{{ \App\Support\ToolCatalog::shareUrl($key) }}">{{ $pages[$key]['label'] ?? $pages[$key]['name'] }}</a>
                    @endforeach
                </div>
            @endforeach
        </div>
    </details>
</nav>
