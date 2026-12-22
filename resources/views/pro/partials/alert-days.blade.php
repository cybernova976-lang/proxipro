<label>Me prévenir dans la cloche
    <select name="alert_days">
        <option value="0">Sans rappel</option>
        @foreach(\App\Services\InvoiceFollowUpService::DAYS as $delay)
            <option value="{{ $delay }}" @selected((int)$value===$delay)>{{ $delay }} jour{{ $delay>1?'s':'' }} avant l’échéance</option>
        @endforeach
    </select>
</label>
