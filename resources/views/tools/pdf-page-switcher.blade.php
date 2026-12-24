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
    <button id="{{ $editing ? 'previous' : 'pf-prev' }}" aria-label="Page précédente">‹</button>
    <label class="pf-pages">@if($editing)<span class="pe-page-label">Page</span>@endif<select id="pf-page" aria-label="Page"></select> <span id="{{ $editing ? 'counter' : 'pf-count' }}"></span></label>
    <button id="{{ $editing ? 'next' : 'pf-next' }}" aria-label="Page suivante">›</button>
</div>
