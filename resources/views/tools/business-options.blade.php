<section class="biz-intro">
    @switch($tool)
        @case('micro-invoice')
            <h2>Quelle TVA appliquez-vous ?</h2>
            <p>Le statut micro-entrepreneur est présélectionné. Choisissez le régime de votre opération ou ajustez-le dans « TVA et numérotation ».</p>
            @break
        @case('work-quote')
            <h2>Votre chantier</h2>
            <p>Précisez le lieu et la durée, puis ajoutez vos postes de main-d’œuvre et de fournitures. Les conditions complétées apparaîtront sur le devis.</p>
            @break
        @case('no-vat-invoice')
            <h2>Pourquoi cette opération est-elle sans TVA ?</h2>
            <p>Vérifiez le motif proposé avant d’émettre la facture. Pour une vente taxée, utilisez le <a href="{{ route('tools.create-invoice') }}">générateur avec TVA</a>.</p>
            @break
        @case('deposit-invoice')
            <h2>Quelle part du contrat facturer ?</h2>
            <p>Saisissez les lignes du contrat complet. Seul l’acompte calculé par taux de TVA apparaîtra sur cette facture.</p>
            <div class="biz-deposit">
                <label>Acompte (%)
                    <input type="number" name="deposit_percentage" min="0.01" max="99.99" step="0.01" required value="{{ $value('deposit_percentage') }}">
                </label>
                <span>Contrat TTC<output id="contract-total">—</output></span>
                <span>Acompte TTC<output id="deposit-total">—</output></span>
                <span>Solde indicatif<output id="contract-balance">—</output></span>
            </div>
            <p>Pour déduire automatiquement l’acompte de la facture finale, créez-le depuis un devis accepté dans <a href="{{ route('pro.quotes') }}">votre espace pro</a>.</p>
            @break
        @case('service-quote')
            <h2>Quelle est votre mission ?</h2>
            <p>Décrivez le résultat attendu et le calendrier. Ajoutez vos tarifs à l’heure, à la journée ou au forfait dans les lignes du devis.</p>
            @break
        @case('quote-to-invoice')
            <h2>Quel devis facturer ?</h2>
            @if($privateDocument)
                <p>Vérifiez la référence, les prestations et la date réelle de l’opération. Le numéro de facture sera attribué à l’émission.</p>
                <a href="{{ route('tools.quote-to-invoice') }}">Choisir un autre devis</a>
            @else
                <p>Reprenez un devis Prokejem ou saisissez les données d’un devis externe ci-dessous. Le devis d’origine est conservé.</p>
                <div class="biz-sources">
                    @foreach($accepted as $quote)
                        <a href="{{ route('pro.invoices.create', $quote->id) }}">{{ $quote->quote_number }} · {{ $quote->client_name }} <span>Facturer dans l’espace pro →</span></a>
                    @endforeach
                    @foreach($sources as $source)
                        <a rel="nofollow" href="{{ route('tools.quote-to-invoice', ['devis' => $source->id]) }}">{{ $source->payload['number'] ?? 'Devis' }} · {{ $source->payload['client_name'] ?? '' }} <span>Reprendre ce devis →</span></a>
                    @endforeach
                </div>
                @if($accepted->isEmpty() && $sources->isEmpty())
                    <p>Aucun devis disponible ici. <a href="{{ route('tools.create-quote') }}">Créer un devis</a> ou @auth<a href="{{ route('pro.quotes') }}">ouvrir mes devis pro</a>@else<a href="{{ route('login', ['continue' => 'documents', 'from_tool' => $tool]) }}">retrouver mes devis dans mon espace pro</a>@endauth.</p>
                @endif
            @endif
            <p>Si un acompte a déjà été facturé, utilisez le devis lié dans votre espace pro pour en tenir compte dans le solde.</p>
            @break
    @endswitch
    @if(in_array($tool, ['micro-invoice','no-vat-invoice'], true))
        <div class="biz-presets" data-tax-choices hidden>
            @foreach(($tool === 'micro-invoice' ? ['franchise' => 'Franchise en base', 'standard' => 'Je facture la TVA'] : ['franchise' => 'Franchise en base', 'reverse' => 'Autoliquidation', 'exempt' => 'Autre exonération']) as $code => $name)
                <button class="secondary" type="button" data-vat="{{ $code }}" aria-pressed="false">{{ $name }}</button>
            @endforeach
        </div>
        <p data-current-vat role="status"></p>
    @endif
    @if($terms)
        <div class="doc-grid biz-terms">
            <label>{{ $tool === 'work-quote' ? 'Adresse du chantier' : 'Lieu ou mode d’intervention' }}
                <input name="execution_location" maxlength="255" value="{{ $value('execution_location') }}" placeholder="{{ $tool === 'work-quote' ? 'Adresse des travaux' : 'Sur site ou à distance' }}">
            </label>
            @foreach($terms as $field => [$title, $example])
                <label>{{ $title }}<textarea rows="2" maxlength="500" name="{{ $field }}" placeholder="{{ $example }}">{{ $value($field) }}</textarea></label>
            @endforeach
        </div>
    @endif
</section>
