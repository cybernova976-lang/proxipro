{{-- Données structurées schema.org. Le tableau est construit par App\Support\SeoStructuredData. --}}
{{-- L'encodage neutralise les chevrons : un texte saisi par un membre ne peut pas fermer la balise. --}}
@if(! empty($pkStructuredData))
    <script type="application/ld+json">{!! Illuminate\Support\Js::encode($pkStructuredData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
@endif
