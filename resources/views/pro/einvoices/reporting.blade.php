@php
    $rows = \App\Services\EInvoicing\PartnerReporting::items($doc,$reporting);
    $task = \App\Services\EInvoicing\ReportSchedule::current(auth()->user(), $doc);
    $scheduled = $task?->state === 'active';
@endphp
@if($task?->state === 'done')
    <small>Programmation terminée. Consultez le détail des remises ci-dessous.</small>
@endif
@if($scheduled || $task?->state === 'review')
    <form class="fx-stack" method="post" action="{{ route('pro.einvoices.partner.scheduleReport', $doc) }}">@csrf
        <input type="hidden" name="grant" value="{{ $task->grant_id }}">
        <strong>{{ $scheduled ? 'Déclarations programmées pour ce dossier' : 'Programmation suspendue · vérifiez le journal avant toute reprise' }}</strong>
        <small>Arrêter empêche les prochaines transmissions. Les remises déjà effectuées sont conservées.</small>
        <button class="fx-btn alt" name="active" value="0">Arrêter la programmation</button>
    </form>
@endif
@foreach($rows as $key=>$row)
    <div class="fx-stack fx-report-row">
        <strong>{{ $row['label'] }} · {{ \App\Support\Money::eur($row['amount']) }}</strong>
        <small>{{ \Illuminate\Support\Carbon::parse($row['date'])->format('d/m/Y') }} · {{ $states[$row['status']] ?? 'Préparé dans Prokejem' }}</small>
        @if($row['status']==='uncertain')
            <small>Vérifiez la remise chez SUPER PDP. Aucun renvoi automatique.</small>
        @endif
        @if($sending && !$readonly && !$scheduled)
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
@if(!$scheduled && $task?->state !== 'done' && $sending && !$readonly && $rows && !isset($rows['submit']) && in_array($doc->circuit, ['invoice','consumer'], true)
    && !in_array($doc->state, [...\App\Models\ElectronicDocument::ALERTS,'pending','replaced'],true)
    && \App\Services\EInvoicing\RecurringExchange::reporting(auth()->user(), $partner))
    <details class="fx-stack">
        <summary>Programmer les déclarations de ce dossier</summary>
        <form class="fx-stack" method="post" action="{{ route('pro.einvoices.partner.scheduleReport', $doc) }}">@csrf
            <input type="hidden" name="grant" value="{{ \App\Services\EInvoicing\PartnerGrants::latest($partner)->id }}">
            <input type="hidden" name="review" value="{{ \App\Services\EInvoicing\ReportSchedule::review($rows) }}">
            <p>Prokejem transmettra à SUPER PDP {{ $doc->circuit === 'consumer' ? 'la vente au particulier et les encaissements éligibles' : 'les encaissements éligibles' }} de ce dossier, y compris les prochains paiements enregistrés. Une opération à la fois, toutes les cinq minutes, dans la limite autorisée.</p>
            <label class="fx-check"><input name="confirm" type="checkbox" value="1" required> Je confirme les montants, la TVA et l’absence de déclaration en double. J’autorise ces transmissions réelles sans nouvelle demande.</label>
            <button class="fx-btn" name="active" value="1">Activer pour ce dossier</button>
        </form>
    </details>
@endif
@if(!$sending || config('einvoicing.partner.report')!==true || $readonly)
    <small>Transmission désactivée. Le téléchargement des données ne vaut pas déclaration.</small>
@endif
