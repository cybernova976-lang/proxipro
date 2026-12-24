@if(!empty($preflight['draft']))
    <label class="d-block mb-3">
        <input type="checkbox" class="form-check-input" name="require_facturx" value="1" @checked($preflight['route']['route'] === 'invoice')>
        Exiger le contrôle Factur-X entre entreprises avant de finaliser
        <a href="#controle-facture">Vérifier le circuit</a>
    </label>
    <input type="hidden" name="destination" value="{{ $preflight['route']['destination'] }}">
    <input type="hidden" name="operation" value="{{ $preflight['operation'] }}">
    <input type="hidden" name="public" value="{{ (int) $preflight['route']['public'] }}">
    <input type="hidden" name="country" value="{{ $preflight['country'] }}">
@endif
