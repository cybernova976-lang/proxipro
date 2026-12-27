{{-- Conserver le contexte de la recherche et repartir de la première page à chaque changement. --}}
@foreach(request()->only(['q', 'location', 'category', 'type', 'service_type', 'user', 'urgent', 'sort', 'lat', 'lng', 'radius', 'min_price', 'max_price']) as $field => $value)
    @if($field !== $except && is_scalar($value) && (string) $value !== '')
        <input type="hidden" name="{{ $field }}" value="{{ $value }}">
    @endif
@endforeach
