<aside class="ce-panel" aria-label="Aperçu et vérifications" data-panel hidden>
    <div class="ce-preview">
        <div class="ce-top"><strong>{{ ($tool ?? '') === 'deposit-invoice' ? 'Facture d’acompte' : ($isInvoice ? 'Facture' : 'Devis') }}</strong><small>Aperçu en direct</small></div>
        <b data-output="seller_name">Votre entreprise</b>
        <p data-output="client_name"></p>
        <p data-output="subject"></p>
        <div class="ce-preview-lines" data-rows></div>
        <div class="ce-preview-lines" data-vat-lines></div>
        <div class="ce-top"><small>Montant TTC</small><strong data-output="amount"></strong></div>
        @unless($isInvoice)
            <p data-deposit-preview hidden></p>
        @endunless
    </div>
    <details class="ce-audit" open>
        <summary><span data-progress aria-live="polite">Vérifications</span></summary>
        <div data-issues></div>
        <small>Contrôle de saisie. Vérifiez le régime fiscal et les mentions propres à votre métier.</small>
    </details>
    @if(!$proEditor)
        @guest
            <div class="ce-account">
                <strong>Retrouver ma saisie plus tard</strong>
                <small>Le brouillon reste privé dans votre espace pro.</small>
                <button type="submit" form="commercial-form" formnovalidate formaction="{{ route('tool-documents.draft', [$kind, 'register']) }}">Créer mon compte</button>
                <button type="submit" form="commercial-form" formnovalidate formaction="{{ route('tool-documents.draft', [$kind, 'login']) }}">Déjà inscrit ? Me connecter</button>
            </div>
        @else
            <a class="ce-board" href="{{ route('pro.dashboard') }}">Mon tableau de bord →</a>
        @endguest
    @endif
</aside>
