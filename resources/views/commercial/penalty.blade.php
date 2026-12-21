@php($floor = \App\Support\CommercialIdentity::penaltyFloor())
@if($floor === null)
    <input type="hidden" name="late_penalty_rate" value="">
    <small>Application automatique de trois fois le taux d’intérêt légal en vigueur pour les clients professionnels.</small>
@else
    <input type="number" name="late_penalty_rate" id="latePenalty" class="form-control pk-doc-input" min="0" max="100" step="0.01" value="{{ $percent }}">
    <small>Minimum pour ce semestre · {{ number_format($floor, 2, ',', ' ') }} %</small>
@endif
