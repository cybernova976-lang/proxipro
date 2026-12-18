@push('styles')
    <link rel="stylesheet" href="{{ asset('css/provider-setup.css') }}?v={{ filemtime(public_path('css/provider-setup.css')) }}">
@endpush

<header class="pk-setup" data-provider-step="{{ $step }}">
    <div class="pk-setup__top">
        <span><i class="fas fa-briefcase" aria-hidden="true"></i> Devenir pro</span>
        <a href="{{ route('feed') }}">Plus tard <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
    </div>
    <ol class="pk-setup__steps" aria-label="Activation du profil prestataire">
        @foreach([1 => 'Profil', 2 => 'Identité', 3 => 'Services'] as $number => $label)
            <li @if($step === $number) aria-current="step" @endif @class(['is-done' => $number < $step])>
                <span aria-hidden="true">@if($number < $step)<i class="fas fa-check"></i>@else{{ $number }}@endif</span>
                {{ $label }}
            </li>
        @endforeach
    </ol>
    @if($step === 1)
        <h1>Complétez votre profil</h1>
        @php($remaining = $user->verificationProfileMissingFields())
        @if($remaining)
            <p>Pour activer votre profil prestataire, renseignez les éléments suivants.</p>
            <ul class="pk-setup__missing">
                @foreach($remaining as $field)
                    <li><a href="#{{ $field['field'] === 'avatar' ? 'profile-photo-section' : $field['field'] }}">{{ $field['label'] }}</a></li>
                @endforeach
            </ul>
        @else
            <p>Vérifiez vos informations et enregistrez pour continuer.</p>
        @endif
    @else
        <h1>Vérification d’identité</h1>
        @if($user->hasVerifiedProfileBadge())
            <a class="btn btn-primary" href="{{ route('service-provider.start') }}">Choisir mes services</a>
        @else
            <p>Une fois votre identité validée, cliquez sur « Devenir pro » pour choisir vos services.</p>
        @endif
    @endif
</header>
