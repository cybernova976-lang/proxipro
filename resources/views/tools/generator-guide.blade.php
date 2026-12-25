<section class="generator-guide card template-{{ $meta['model'] }}" aria-labelledby="generator-help">
    @include('tools.model-preview', ['model' => $meta['model']])
    <div>
        @if($invoice)
            <h2 id="generator-help">Comment créer une facture en ligne ?</h2>
            <ol>
                <li>Renseignez votre entreprise et votre client. Vérifiez le numéro de facture dans la continuité de votre série, la date de la prestation et l’échéance.</li>
                <li>Détaillez les quantités, le prix unitaire hors taxes et la TVA applicable à chaque ligne. Contrôlez les totaux et les conditions de règlement.</li>
                <li>Relisez l’aperçu avant de créer le PDF. Pour les opérations concernées par la réforme, consultez le <a href="{{ route('tools.e-invoicing') }}">guide de la facturation électronique</a> pour préparer un Factur-X dans l’espace Pro.@if(config('einvoicing.controlled')) Après activation, suivez sa transmission via SUPER PDP.@endif</li>
            </ol>
            <p><strong>Exemple de facture de prestations.</strong> Dans le modèle, 1 000 € HT avec une TVA de 20 % donnent 200 € de TVA et un total de 1 200 € TTC.</p>
        @else
            <h2 id="generator-help">Comment créer un devis en ligne ?</h2>
            <ol>
                <li>Indiquez les coordonnées des deux parties, l’objet de votre offre et sa date de fin de validité.</li>
                <li>Détaillez chaque prestation avec sa quantité, son unité et son prix. Précisez les délais, la TVA applicable et l’acompte éventuel.</li>
                <li>Vérifiez le montant proposé dans l’aperçu et générez le PDF à transmettre au client. Conservez un exemplaire du devis accepté.</li>
            </ol>
            <p><strong>Exemple de devis avec acompte.</strong> Dans le modèle, un acompte de 30 % sur 1 200 € TTC représente 360 €. Il restera 840 € à régler après le versement.</p>
        @endif
    </div>
</section>
@include('tools.model-dialog')
