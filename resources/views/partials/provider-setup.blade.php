@push('styles')
    <link rel="stylesheet" href="{{ asset('css/provider-setup.css') }}?v={{ filemtime(public_path('css/provider-setup.css')) }}">
@endpush

<header class="pk-setup" data-provider-step="1">
    <div class="pk-setup__top">
        <span><i class="fas fa-briefcase" aria-hidden="true"></i> Devenir pro</span>
        <a href="{{ route('feed') }}">Plus tard <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
    </div>
    <ol class="pk-setup__steps" aria-label="Activation du profil prestataire">
        @foreach([1 => 'Profil', 2 => 'Activité et services'] as $number => $label)
            <li @if($number === 1) aria-current="step" @endif>
                <span aria-hidden="true">{{ $number }}</span>
                {{ $label }}
            </li>
        @endforeach
    </ol>
    <h1>Complétez votre profil</h1>
    <p>Pour activer votre profil prestataire, complétez les informations manquantes. La vérification d’identité reste facultative.</p>
    @if($remaining = $user->profileMissingFields())
        <ul class="pk-setup__missing">
            @foreach($remaining as $field)
                <li><a href="#{{ $field['field'] === 'avatar' ? 'profile-photo-section' : $field['field'] }}">{{ $field['label'] }}</a></li>
            @endforeach
        </ul>
    @endif
</header>
