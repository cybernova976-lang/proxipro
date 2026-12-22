<div class="fe-sample" role="group" aria-label="Comparer les deux lectures de la même facture">
    <input type="radio" name="lecture" id="vue-client" checked>
    <label for="vue-client">Vue du client</label>
    <input type="radio" name="lecture" id="vue-logiciel">
    <label for="vue-logiciel">Vue du logiciel</label>

    <div class="fe-sheet fe-paper">
        <div class="fe-sheet-head">
            <span class="fe-monogram" aria-hidden="true">JE</span>
            <strong>Julien Électricité</strong>
            <span>F-027</span>
        </div>
        <p>Facture pour <strong>Restaurant du Parc</strong></p>
        <dl>
            <div><dt>Dépannage électrique</dt><dd>100,00 €</dd></div>
            <div><dt>TVA (20 %)</dt><dd>20,00 €</dd></div>
            <div><dt>Total à payer</dt><dd>120,00 €</dd></div>
        </dl>
    </div>

    <div class="fe-sheet fe-data">
        <div class="fe-sheet-head">
            <span class="fe-monogram" aria-hidden="true">&lt;/&gt;</span>
            <strong>Données lues</strong>
            <span>F-027</span>
        </div>
        <p>Le logiciel peut remplir ces champs tout seul.</p>
        <dl>
            <div><dt>Montant hors taxe</dt><dd>100.00</dd></div>
            <div><dt>Montant de TVA</dt><dd>20.00</dd></div>
            <div><dt>Total en euros</dt><dd>120.00</dd></div>
        </dl>
    </div>
    <small>Extrait fictif · Même facture, deux façons de la lire</small>
</div>
