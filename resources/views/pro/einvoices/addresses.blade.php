<fieldset class="fx-addresses">
    <legend>{{ count($options) === 1 ? 'Adresse active du client' : 'Choisissez l’adresse du client' }}</legend>
    @foreach($options as $address => $name)
        <label>
            <input type="radio" name="address" required value="{{ $address }}" @checked(count($options) === 1)>
            <span>{{ $name }}<code>{{ $address }}</code></span>
        </label>
    @endforeach
</fieldset>
