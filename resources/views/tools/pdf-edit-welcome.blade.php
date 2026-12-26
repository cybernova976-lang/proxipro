<noscript>Activez JavaScript pour ouvrir le fichier sur votre appareil.</noscript>
<div id="notice" role="alert" hidden></div>
@include('tools.pdf-drafts-list', ['editing' => true])
<section class="pf-hero card">
    <div class="pf-pitch">
        <h1>Éditeur PDF <span>efficace</span></h1>
        <p>Corrigez un nom, une date ou une phrase directement sur votre PDF, même scanné. Gardez la mise en page de l’original.</p>
        @include('tools.pdf-drafts-preference', ['editing' => true])
        @include('tools.download-note')
        <div id="drop" class="pf-drop">
            <input id="document-file" type="file" accept=".pdf,application/pdf" hidden>
            <button class="primary" type="button" id="browse" disabled>
                <svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V3m-6 6 6-6 6 6M4 15v4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4"/></svg>
                <span id="browse-label">Ouvrir mon PDF</span>
            </button>
            <small>Ou déposez un PDF ici</small>
            <small>20 Mo maximum · 20 pages par PDF</small>
        </div>
        <button class="text-button" type="button" id="sample" data-url="{{ asset('exemples/exemple-scan.pdf') }}" disabled>Essayer avec un exemple <span aria-hidden="true">→</span></button>
    </div>
    <div class="pf-visual" aria-hidden="true">
        <div class="pf-paper pe-paper">
            <div class="pf-emblem"><i></i><i></i><i></i></div>
            <strong>Compte rendu de visite</strong>
            <span>Lieu de l’intervention</span>
            <b>Atelier du jardin</b>
            <span>Prochain rendez-vous</span>
            <b class="pf-writing">Lundi à 14 h 30</b>
            <div class="pe-lines"><i></i><i></i><i></i></div>
        </div>
        <svg class="pf-pointer" viewBox="0 0 40 48" width="38" height="46"><path d="M4 3l32 19-14 4 8 15-7 4-9-16-10 9Z" stroke="white" fill="#5147ef"/></svg>
    </div>
</section>
<p class="pf-private"><svg width="19" height="21" viewBox="0 0 24 24" aria-hidden="true"><path d="m12 2 9 4v5c0 6-5 10-9 11-4-1-9-5-9-11V6Z M8 12l3 3 5-6"/></svg>
    Votre PDF reste sur cet appareil, sauf si vous choisissez de le synchroniser avec votre compte.</p>
<section class="pf-steps" aria-label="Modifier un PDF en trois étapes">
    <div><b>01</b><h2>Ouvrez votre PDF</h2><p>Parcourez les pages et repérez la ligne à corriger.</p></div>
    <div><b>02</b><h2>Modifiez le texte</h2><p>Cliquez sur une ligne, vérifiez le texte reconnu et écrivez directement sur la page.</p></div>
    <div><b>03</b><h2>Vérifiez la copie</h2><p>Relisez vos corrections dans l’aperçu, puis téléchargez le PDF. L’original reste intact.</p></div>
</section>
