@extends('admin.layouts.app')

@php
    $title = match (true) {
        !$detail => 'Activité et sécurité',
        $technical => match ($activity) {
            'robots' => 'Passages de robots', 'checks' => 'Vérifications techniques',
            'review' => 'Activité technique à vérifier', default => 'Journal technique',
        },
        $loginBreakdown => 'Connexions réussies',
        ($filters['outcome'] ?? '') === 'failures' => 'Connexions non abouties',
        default => 'Comptes et connexions',
    };
@endphp
@section('title', $title)

@push('page-styles')
<link rel="manifest" href="/manifest.webmanifest">
<link rel="apple-touch-icon" href="/pwa/apple-touch-icon.png">
<link rel="stylesheet" href="{{ asset('css/admin-security.css') }}?v={{ filemtime(public_path('css/admin-security.css')) }}">
@if($incidents)
<link rel="stylesheet" href="{{ asset('css/admin-incidents.css') }}?v={{ filemtime(public_path('css/admin-incidents.css')) }}">
@endif
@endpush

@section('content')
<div class="security-monitor" @if(!$detail || $distribution) data-presence-url="{{ request()->fullUrl() }}" @endif>
    @if($detail || $account)
        <a class="security-home" href="{{ route('admin.security-activity') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> Activité et sécurité</a>
    @endif
    <header class="security-heading">
        <h1 class="h3 fw-bold mb-0">{{ $title }}</h1>
        <a class="btn btn-outline-primary" href="{{ request()->fullUrl() }}"><i class="fas fa-rotate-right me-1" aria-hidden="true"></i> Actualiser</a>
    </header>
    @if($detail)
        @include('admin.security.activity-journal')
    @else
        @if(!$account)
            <nav class="security-summary" aria-label="Bilan des 48 dernières heures">
                @foreach([
                    ['logins', 'Connexions réussies', 'fa-check-circle', ['action' => 'login', 'outcome' => 'success']],
                    ['attempts', 'Connexions non abouties', 'fa-circle-exclamation', ['action' => 'login', 'outcome' => 'failures']],
                    ['robots', 'Passages de robots', 'fa-robot', ['journal' => 'technique', 'activity' => 'robots']],
                ] as [$key, $label, $icon, $query])
                    <a class="security-summary-{{ $key }}" href="{{ route('admin.security-activity.journal', $query) }}">
                        <i class="fas {{ $icon }}" aria-hidden="true"></i>
                        <b data-summary-count="{{ $key }}">{{ $summary[$key] }}</b><span>{{ $label }}</span>
                    </a>
                @endforeach
            </nav>
            <p class="security-window-note">48 dernières heures · Hors connexions réussies du compte principal ·
                <a href="{{ route('admin.security-activity.journal', ['journal' => 'technique', 'activity' => 'checks']) }}">
                    <span data-summary-count="checks">{{ $summary['checks'] }}</span> <span data-check-label>{{ $summary['checks'] > 1 ? 'vérifications techniques' : 'vérification technique' }}</span>
                </a>
            </p>
            @include('admin.security.incidents', $incidents)
        @else
            <div data-security-alerts aria-live="polite">@include('admin.security.alerts')</div>
        @endif
        <h2 class="security-section-title">Activité des comptes</h2>
        @include('admin.security.account-activity')
        @if(!$account)
            <h2 class="security-section-title" id="security-settings">Paramètres de sécurité</h2>
            @include('admin.security.security-settings')
        @endif
    @endif
</div>
<script src="{{ asset('js/admin-security-presence.js') }}?v={{ filemtime(public_path('js/admin-security-presence.js')) }}" defer></script>
<script src="{{ asset('js/admin-security-lookup.js') }}?v={{ filemtime(public_path('js/admin-security-lookup.js')) }}" defer></script>
@endsection
