{{-- Trois points à vérifier avant de choisir un prestataire, propres à la catégorie. --}}
@if(! empty($copy['checks']))
    <section class="pk-svc-section" aria-labelledby="pkSvcChecks">
        <h2 id="pkSvcChecks" class="pk-svc-title">Avant de choisir</h2>
        <ul class="pk-svc-checks">
            @foreach($copy['checks'] as $check)
                <li><i class="fas fa-check" aria-hidden="true"></i><span>{{ $check }}</span></li>
            @endforeach
        </ul>
    </section>
@endif
