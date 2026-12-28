@if(auth()->check() && !auth()->user()->isAdmin())
    <section id="partage-rubrique" aria-labelledby="share-section-title"
             style="scroll-margin-top:96px;background:#eef5ff;color:#152f4c;padding:18px;border:1px solid #b7d2f3;border-radius:16px;margin-block:16px">
        <h2 id="share-section-title" style="font-size:1.15rem;font-weight:700;margin:0 0 8px">Partager ma rubrique avec l’assistance</h2>
        <p style="font-size:.95rem;line-height:1.5;margin:0 0 12px">Pendant 10 minutes, les administrateurs habilités verront le nom de la rubrique ouverte dans cet onglet, même si la mesure d’audience est désactivée. Vos fichiers, vos messages et vos recherches restent privés.</p>
        <p style="font-size:.9rem;margin:0 0 14px">Vous pouvez arrêter le partage à tout moment. Vos préférences de confidentialité restent inchangées.</p>
        <button type="button" data-assist-start data-tools="{{ route('tools.index') }}"
                style="background:#204ba4;color:#fff;font:inherit;font-weight:700;border:0;border-radius:11px;padding:12px 16px;cursor:pointer;min-height:44px">Partager pendant 10 minutes</button>
        <div data-assist-feedback role="status"></div>
    </section>
@endif
