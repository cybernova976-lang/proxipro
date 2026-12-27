<section id="pf-account" class="card" data-tool="{{ $editing ? 'pdf-editor' : 'pdf-form' }}" data-api="{{ route($editing ? 'editor-drafts.index' : 'form-drafts.index', [], false) }}" data-member="{{ auth()->check() ? '1' : '0' }}" data-owner="{{ auth()->id() }}">
    <div class="pf-account-head">
        <svg width="26" height="26" viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="4" width="15" height="12" rx="2"/><path d="M6 20h6m-3-4v4"/><rect x="14" y="9" width="8" height="12" rx="1.5" fill="white"/><path d="M18 18h.1"/></svg>
        <div><h2>{{ $editing ? 'Mes PDF synchronisés' : 'Mes formulaires synchronisés' }}</h2>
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
