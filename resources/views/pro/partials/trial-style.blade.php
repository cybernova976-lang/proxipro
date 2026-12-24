@once
    @push('head')
        <link rel="stylesheet" href="{{ asset('css/invoice-trial.css') }}?v={{ filemtime(public_path('css/invoice-trial.css')) }}">
    @endpush
@endonce
