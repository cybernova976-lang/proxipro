@if(auth()->check() && !auth()->user()->isAdmin())
    <style>
        .pk-assist { scroll-margin-top:96px; margin:0 0 16px; max-width:76ch; color:#152f4c; background:white; border:1px solid #d3deef; border-radius:14px; font-size:15px; line-height:1.45 }
        .pk-assist:not([open]) { max-width:380px }
        .pk-assist:target, .pk-assist[open] { border-color:#8194e7 }
        .pk-assist summary { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:6px; padding:6px 8px 6px 12px; font-weight:650; list-style:none; cursor:pointer }
        .pk-assist summary::-webkit-details-marker { display:none }
        .pk-assist summary span { display:inline-flex; align-items:center; gap:7px }
        .pk-assist svg { color:#4338ca }
        .pk-assist summary .pk-assist-action, .pk-assist button { min-height:44px; padding:8px 12px; border:0; border-radius:10px; font:inherit; font-weight:650; cursor:pointer }
        .pk-assist .pk-assist-action { margin-left:auto; background:#eeefff; color:#3730a3 }
        .pk-assist summary:hover .pk-assist-action { background:#dedfff }
        .pk-assist[open] .pk-assist-open, .pk-assist:not([open]) .pk-assist-close { display:none }
        .pk-assist-body { padding:12px 14px 14px; border-top:1px solid #e4e9f2 }
        .pk-assist-body p { margin:0 0 10px }
        .pk-assist button { background:#4338ca; color:white }
        .pk-assist button:hover { background:#3730a3 }
        .pk-assist [role="status"]:not(:empty) { margin-top:10px }
        @media(max-width:380px) {
            .pk-assist summary { font-size:14px; padding-left:8px }
            .pk-assist summary .pk-assist-action { padding-inline:9px }
        }
    </style>
    <details class="pk-assist" id="partage-rubrique" data-assist-panel>
        <summary>
            <span>
                <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3 14v-3a9 9 0 0 1 18 0v6a4 4 0 0 1-4 4h-5M3 12h4v6H5a2 2 0 0 1-2-2zm18 0h-4v6h4"/>
                </svg>
                Assistance
            </span>
            <span class="pk-assist-action pk-assist-open">Activer le partage</span>
            <span class="pk-assist-action pk-assist-close">Annuler</span>
        </summary>
        <div class="pk-assist-body">
            <p>Pendant <strong>10 minutes</strong>, l’équipe d’assistance verra uniquement le nom des rubriques que vous ouvrez dans cet onglet. Vos fichiers, messages et recherches restent privés.</p>
            <p>Vous pouvez arrêter à tout moment. Ce partage fonctionne même si la mesure d’audience est désactivée et ne change pas vos préférences.</p>
            <button type="button" data-assist-start data-tools="{{ route('tools.index') }}">Partager pendant 10 minutes</button>
            <div data-assist-feedback role="status"></div>
        </div>
    </details>
@endif
