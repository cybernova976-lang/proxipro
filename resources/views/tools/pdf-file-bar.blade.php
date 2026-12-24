<div class="pf-top">
    <div class="pf-file">
        <strong id="{{ $editing ? 'filename' : 'pf-name' }}" tabindex="-1"></strong>
        <button type="button" id="pf-replace" title="Remplacer le document">
            <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h17l-4-4m5 14H4l4 4"/></svg>Remplacer
        </button>
        <button type="button" id="{{ $editing ? 'close' : 'pf-close' }}" title="Retirer le document de cette page">
            <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3m-10 0 1 15h12l1-15M10 10v7m4-7v7"/></svg>Retirer
        </button>
    </div>
    <div class="pf-actions">
        <button type="button" class="secondary" id="pf-toggle-side" aria-controls="pf-side" aria-expanded="true" aria-label="Masquer le panneau" title="Masquer le panneau">
            <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><rect x="2.5" y="4" width="19" height="16" rx="2.5"/><path d="M15 4v16m-8-11 3 3-3 3"/></svg>
            <span>Masquer le panneau</span>
        </button>
        <button type="button" class="secondary" id="{{ $editing ? 'undo' : 'pf-undo' }}" title="Annuler (Ctrl + Z)" aria-label="Annuler" disabled>↶</button>
        <button type="button" class="secondary" id="{{ $editing ? 'redo' : 'pf-redo' }}" title="Rétablir (Ctrl + Y)" aria-label="Rétablir" disabled>↷</button>
        <button type="button" class="primary" id="download" disabled>
            <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v13m-5-5 5 5 5-5M4 15v4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4"/></svg>Télécharger le PDF
        </button>
    </div>
</div>
