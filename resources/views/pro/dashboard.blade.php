@extends('pro.layout')
@section('title', 'Tableau de bord - Espace Pro')
@section('topbar_title', 'Tableau de bord')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/pro-dashboard.css') }}?v={{ filemtime(public_path('css/pro-dashboard.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/commercial-documents.css') }}?v={{ filemtime(public_path('css/commercial-documents.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/commercial-dashboard.css') }}?v={{ filemtime(public_path('css/commercial-dashboard.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/pro-invoice-overview.css') }}?v={{ filemtime(public_path('css/pro-invoice-overview.css')) }}">
    <script defer src="{{ asset('js/commercial-dashboard.js') }}?v={{ filemtime(public_path('js/commercial-dashboard.js')) }}"></script>
@endpush

@section('content')
@include('pro.partials.trial-link')
@include('pro.dashboard.commercial')
@if($isPro)
    <div class="pk-dash">
        <div class="pk-dash__grid">
            <div class="pk-dash__main">
                @include('pro.dashboard.next-steps')
            </div>

            <aside class="pk-dash__aside" aria-label="Vos chiffres">
                @include('pro.dashboard.figures')

                @if(! $subscription && \App\Support\PlatformFeatures::proSubscriptionsEnabled())
                    <p class="pk-dash-premium">
                        <i class="fas fa-crown" aria-hidden="true"></i>
                        <span><strong>Premium</strong> : vos offres mises en avant, le rapport d’activité mensuel et la relance automatique de vos devis.</span>
                        <a href="{{ route('pro.subscription') }}">Découvrir Premium</a>
                    </p>
                @endif
            </aside>
        </div>
    </div>
@else
    @include('pro.dashboard.join')
@endif
@endsection
