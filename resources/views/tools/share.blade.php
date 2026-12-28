<button type="button" class="tool-share-open" aria-haspopup="dialog" aria-controls="tool-share" hidden>
    <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/>
        <path d="m8.6 10.5 6.8-4m-6.8 7 6.8 4"/>
    </svg>
    {{ in_array($tool, ['index','scanner'], true) ? 'Partager le lien' : 'Partager' }}
</button>

@push('shareDialog')
<dialog id="tool-share" aria-labelledby="share-title">
    <div>
        <div class="ts-heading">
            <h2 id="share-title">Partager Prokejem Outils</h2>
            <button type="button" data-close aria-label="Fermer" autofocus>
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m4 4 12 12M4 16 16 4"/></svg>
            </button>
        </div>
        <label for="share-page">Page à partager</label>
        <select id="share-page">
            @php
                $pages = \App\Support\ToolCatalog::SHARE_PAGES;
                $groups = ['edit' => 'Modifier et signer', 'create' => 'Devis et factures', 'guide' => 'Guides',
                    'business' => 'Modèles et calculs pro', 'convert' => 'Convertir', 'compress' => 'Compresser'];
            @endphp
            <option value="{{ \App\Support\ToolCatalog::shareUrl('index') }}" data-message="{{ $pages['index']['share'] }}" data-share-title="{{ $pages['index']['share_title'] }}" data-preview="{{ $pages['index']['share_preview'] }}" data-image="{{ \App\Support\ToolCatalog::shareImage('index') }}" @selected($tool === 'index')>Tous les outils Prokejem</option>
            @foreach($groups as $group => $label)
                <optgroup label="{{ $label }}">
                    @foreach($pages as $key => $entry)
                        @if((($entry['regional'] ?? false) ? 'guide' : ($entry['group'] ?? $key)) === $group)
                            <option value="{{ \App\Support\ToolCatalog::shareUrl($key) }}" data-message="{{ $entry['share'] }}" data-share-title="{{ $entry['share_title'] }}" data-preview="{{ $entry['share_preview'] }}" data-image="{{ \App\Support\ToolCatalog::shareImage($key) }}" @selected($tool === $key)>{{ $entry['card_title'] }}</option>
                        @endif
                    @endforeach
                </optgroup>
            @endforeach
        </select>
        <div class="ts-preview" aria-live="polite">
            <div class="ts-card">
                <img data-cover alt="" width="1200" height="630">
                <div><strong data-title></strong><p data-preview></p></div>
            </div>
            <p data-message></p>
            <span data-url></span>
        </div>
        <div class="ts-actions">
            <button type="button" data-copy="message">
                <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="8" y="8" width="13" height="13" rx="3"/><path d="M15 5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2"/></svg>
                Copier le message
            </button>
            <button type="button" data-copy="link">Copier le lien</button>
        </div>
        <p role="status"></p>
        <textarea readonly hidden rows="4" aria-label="Texte à copier"></textarea>
        <div class="ts-channels">
            <a data-channel="whatsapp" target="_blank" rel="noopener noreferrer">
                <svg viewBox="0 0 32 32" aria-hidden="true">
                    <path fill="none" stroke="currentColor" stroke-width="2.5" d="M4 28 6 22A12 12 0 1 1 11 27Z"/>
                    <path fill="currentColor" d="M11 9q-5 3 2 10t10 1l-5-3-2 2-4-4 2-2-2-4Z"/>
                </svg>WhatsApp
            </a>
            <a data-channel="facebook" target="_blank" rel="noopener noreferrer">
                <svg viewBox="0 0 32 32" aria-hidden="true"><path fill="currentColor" d="M18 29V17h4l1-5h-5V9q0-2 3-2h2V3h-4q-6 0-6 6v3H9v5h4v12z"/></svg>Facebook
            </a>
            <a data-channel="linkedin" target="_blank" rel="noopener noreferrer">
                <svg viewBox="0 0 32 32" fill="currentColor" aria-hidden="true"><circle cx="7" cy="7" r="2.8"/><path d="M4.5 12h5v15h-5zm8 0h5v2q1.5-2.6 5-2.6 5 0 5 6V27h-5v-8q0-3-2.4-3-2.6 0-2.6 3v8h-5z"/></svg>LinkedIn
            </a>
            <a data-channel="email">
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.3" aria-hidden="true"><rect x="4" y="7" width="24" height="18" rx="4"/><path d="m5 9 11 9 11-9"/></svg>E-mail
            </a>
            <button type="button" data-native hidden>
                <svg viewBox="0 0 32 32" fill="currentColor" aria-hidden="true"><circle cx="6" cy="16" r="2.6"/><circle cx="16" cy="16" r="2.6"/><circle cx="26" cy="16" r="2.6"/></svg>Autres
            </button>
        </div>
        <div class="ts-image-actions">
            <button type="button" data-share-image hidden>
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="9" cy="9" r="2"/><path d="m3 17 5-4 3 3 5-6 5 5"/>
                </svg>Partager avec l’image
            </button>
            <a data-download-image download>Télécharger l’image</a>
        </div>
        <p class="ts-privacy">Seuls le lien, le message et le visuel public peuvent être partagés. Vos documents et vos réponses restent privés.</p>
    </div>
</dialog>
@endpush
