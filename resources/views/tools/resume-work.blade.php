<section class="work-resume" id="work-resume" aria-labelledby="work-title" hidden
         data-owner="{{ auth()->id() }}"
         data-form-url="{{ route('tools.pdf-form') }}" data-form-api="{{ route('form-drafts.index', [], false) }}"
         data-editor-url="{{ route('tools.pdf-editor') }}" data-editor-api="{{ route('editor-drafts.index', [], false) }}">
    <div class="work-heading">
        <h2 id="work-title">Reprendre mon travail</h2>
        <button id="work-toggle" type="button" aria-controls="work-content" aria-expanded="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path d="M2 12Q12 -3 22 12Q12 27 2 12Z"/><circle cx="12" cy="12" r="3"/>
                <path class="work-slash" d="M3 3L21 21" stroke-linecap="round"/>
            </svg>
            <span>Masquer</span>
        </button>
    </div>
    <div id="work-content">
        <ul id="work-list" role="list"></ul>
        <button id="work-more" type="button" aria-expanded="false" aria-controls="work-list" hidden></button>
    </div>
    <template id="work-template">
        <li>
            <button type="button" class="work-card">
                <span class="work-paper" aria-hidden="true">
                    <svg width="36" height="42" viewBox="0 0 36 42" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round">
                        <path d="M4 3H23L32 12V39H4Z" fill="white"/><path d="M22 3V13H32M10 19H26M10 25H26M10 31H18"/>
                    </svg>
                    <img alt="" hidden>
                </span>
                <span class="work-details">
                    <span class="work-kind"></span>
                    <strong dir="auto"></strong>
                    <span class="work-position"></span>
                    <span class="work-actions">
                        <span class="work-where"></span>
                        <span class="work-open">Reprendre <span aria-hidden="true">→</span></span>
                    </span>
                </span>
            </button>
        </li>
    </template>
</section>
