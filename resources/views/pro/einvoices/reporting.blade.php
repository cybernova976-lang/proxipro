@foreach(\App\Services\EInvoicing\PartnerReporting::items($doc,$reporting) as $key=>$row)
    <div class="fx-stack fx-report-row">
        <strong>{{ $row['label'] }} · {{ \App\Support\Money::eur($row['amount']) }}</strong>
        <small>{{ \Illuminate\Support\Carbon::parse($row['date'])->format('d/m/Y') }} · {{ $states[$row['status']] ?? 'Préparé dans Prokejem' }}</small>
        @if($row['status']==='uncertain')
            <small>Vérifiez la remise chez SUPER PDP. Aucun renvoi automatique.</small>
        @endif
        @if($sending && !$readonly)
            @if($row['status'] && $doc->circuit==='consumer')
                <form method="post" action="{{ route('pro.einvoices.partner.checkReport',$doc) }}">@csrf
                    <button class="fx-btn alt" name="entry" value="{{ $key }}">Vérifier la remise</button>
                </form>
            @elseif($key==='submit' && $row['status']==='uncertain')
                <form method="post" action="{{ route('pro.einvoices.partner.reconcile',$doc) }}">@csrf
                    <button class="fx-btn alt">Rechercher le dépôt sans renvoyer</button>
                </form>
            @elseif($row['available'] && config('einvoicing.partner.report')===true && ($key!=='submit'||config('einvoicing.partner.send')===true))
                <details>
                    <summary>Vérifier avant transmission</summary>
                    <form class="fx-stack" method="post" action="{{ route('pro.einvoices.partner.report',$doc) }}">@csrf
                        <input type="hidden" name="entry" value="{{ $key }}">
                        <input type="hidden" name="fingerprint" value="{{ $row['fingerprint'] }}">
                        @foreach($row['data']['tax_subtotals'] ?? $row['data']['subtotals'] ?? $row['data'][0]['reported_data'] ?? [] as $part)
                            <small>TVA {{ str_replace('.', ',', $part['tax_percent'] ?? $part['value_percent']) }} % ·
                                @if(isset($part['amount'])){{ \App\Support\Money::eur($part['amount']) }} encaissés
                                @else{{ \App\Support\Money::eur($part['taxable_amount']) }} HT + {{ \App\Support\Money::eur($part['tax_total']) }} de TVA @endif
                            </small>
                        @endforeach
                        <label class="fx-check"><input name="confirm" type="checkbox" required> Je confirme les montants, le régime de TVA et l’absence de déclaration antérieure pour cette opération.</label>
                        <button class="fx-btn">{{ $key==='submit' ? 'Déposer le Factur-X international' : 'Transmettre à SUPER PDP' }}</button>
                    </form>
                </details>
            @elseif(!$row['available'] && !$row['status'])
                <small>Vérifiez d’abord le dépôt de la vente et son statut.</small>
            @endif
        @endif
    </div>
@endforeach
@if(!$sending || config('einvoicing.partner.report')!==true || $readonly)
    <small>Transmission désactivée. Le téléchargement des données ne vaut pas déclaration.</small>
@endif
