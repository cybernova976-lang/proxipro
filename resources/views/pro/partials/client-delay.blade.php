<select name="reminder_days" aria-label="Délai de relance" class="form-select w-auto mw-100">
    @foreach(\App\Services\InvoiceFollowUpService::DAYS as $delay)
    <option value="{{ $delay }}" @selected($delay===(int)($invoice->reminder_days??3))>{{ $delay }} jour{{ $delay>1?'s':'' }} après l’échéance</option>
    @endforeach
</select>
