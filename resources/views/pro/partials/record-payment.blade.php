@if(($invoice->status === 'draft' && $invoice->netTotal() > 0) || $invoice->canRecordPayment())
    <form method="POST" action="{{ route('pro.invoices.status', $invoice->id) }}" class="d-flex flex-wrap align-items-center gap-2 my-2">
        @csrf @method('PUT')
        <input type="hidden" name="status" value="paid">
        @include('pro.einvoices.strict')
        <label for="pkPayment">Règlement de {{ number_format($preflight['due'] ?? $invoice->balance(), 2, ',', ' ') }} €</label>
        @if($invoice->isIssued() || !empty($preflight['draft']))
            <input type="hidden" name="expected_balance" value="{{ $preflight['due'] ?? $invoice->balance() }}">
        @endif
        <select class="form-select form-select-sm w-auto" name="payment_method" id="pkPayment" required>
            @foreach(['virement' => 'Virement', 'carte' => 'Carte', 'especes' => 'Espèces', 'cheque' => 'Chèque', 'other' => 'Autre'] as $code => $method)
                <option value="{{ $code }}" @selected($invoice->payment_method === $code)>{{ $method }}</option>
            @endforeach
        </select>
        <button class="btn btn-pro-primary btn-sm" type="submit">{{ $invoice->status === 'draft' ? 'Émettre et marquer payée' : ($invoice->partial_received > 0 ? 'Encaisser le solde' : 'Marquer payée') }}</button>
    </form>
@endif
