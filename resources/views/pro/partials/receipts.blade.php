@if($invoice->isIssued() && !$invoice->isCreditNote())
    @php
        $receipts = $invoice->receipts()->orderBy('id')->get();
        $available = $invoice->canRecordPayment() ? \App\Services\InvoiceReceipts::remainingByRate($invoice) : [];
        $methods = ['virement'=>'Virement','carte'=>'Carte','especes'=>'Espèces','cheque'=>'Chèque','other'=>'Autre'];
    @endphp
    @if($receipts->count() || $invoice->canRecordPayment())
    <section class="card rounded-4 p-3 mb-4 d-print-none" id="versements" aria-label="Versements reçus">
        <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center">
            <h2 class="h6 fw-bold m-0">Versements reçus · {{ \App\Support\Money::eur($receipts->sum('amount')) }}</h2>
            <strong class="text-primary">Reste à encaisser · {{ \App\Support\Money::eur($invoice->balance()) }}</strong>
        </div>
        @foreach($receipts as $receipt)
            <div class="d-flex justify-content-between gap-2 flex-wrap border-top pt-2 mt-2">
                <span>{{ $receipt->received_on->format('d/m/Y') }} · {{ $methods[$receipt->method] ?? $receipt->method }}</span>
                <strong>{{ \App\Support\Money::eur($receipt->amount) }}</strong>
            </div>
        @endforeach
        @if($receipts->sum('amount') > $invoice->netTotal())
            <p class="mt-2 mb-0">Un avoir a réduit le total. Vérifiez le remboursement éventuel de {{ \App\Support\Money::eur($receipts->sum('amount') - $invoice->netTotal()) }}.</p>
        @endif
        @if($invoice->canRecordPayment())
            <details class="mt-3" @if($errors->hasAny(['amount','received_on','parts','payment_method']) || request()->boolean('versement')) open @endif>
                <summary class="text-primary fw-bold">Ajouter un versement ou préciser sa date</summary>
                <form method="post" class="row g-3 mt-1" action="{{ route('pro.invoices.status',$invoice) }}">
                    @csrf @method('PUT')
                    <input type="hidden" name="status" value="paid">
                    <input type="hidden" name="receipt_key" value="{{ Str::uuid() }}">
                    <input type="hidden" name="expected_balance" value="{{ $invoice->balance() }}">
                    <label class="col-md-4">Montant reçu TTC (€)
                        <input type="number" step="0.01" min="0.01" max="{{ $invoice->balance() }}" inputmode="decimal" name="amount" class="form-control" required>
                    </label>
                    <label class="col-md-4">Date du versement
                        <input type="date" name="received_on" class="form-control" min="{{ ($receipts->last()?->received_on ?? $invoice->finalized_at)->toDateString() }}" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required>
                    </label>
                    <label class="col-md-4">Moyen de paiement
                        <select name="payment_method" class="form-select" required>
                            @foreach($methods as $code=>$method)<option value="{{ $code }}">{{ $method }}</option>@endforeach
                        </select>
                    </label>
                    @if(count($available)>1)
                        <div>Pour un versement partiel, répartissez le montant TTC entre les taux de TVA.</div>
                        @foreach($available as $rate=>$cents)
                            <label class="col-md-4">TVA {{ str_replace('.', ',', $rate) }} % · maximum {{ \App\Support\Money::eur($cents/100) }}
                                <input name="parts[{{ $loop->index }}]" type="number" step="0.01" min="0" max="{{ $cents/100 }}" class="form-control" inputmode="decimal">
                            </label>
                        @endforeach
                    @endif
                    <div class="col-12 d-flex align-items-center gap-2 flex-wrap">
                        <button class="btn btn-pro-primary">Enregistrer le versement</button>
                        <small class="text-muted">Cette saisie ne débite aucun compte et ne transmet rien à SUPER PDP.</small>
                    </div>
                </form>
            </details>
        @endif
    </section>
    @endif
@endif
