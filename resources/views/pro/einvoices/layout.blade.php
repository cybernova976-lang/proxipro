@extends('pro.layout')
@section('title', 'Facturation électronique · Prokejem')
@section('topbar_title', 'Facturation électronique')
@push('head')
<link rel="stylesheet" href="{{ asset('css/pro-einvoices.css') }}?v={{ filemtime(public_path('css/pro-einvoices.css')) }}">
@endpush
@section('content')
<div class="fx">
    <nav class="fx-crumb" aria-label="Fil d’Ariane">
        <a href="{{ route('pro.invoices') }}">Mes factures</a><span aria-hidden="true">/</span>
        @if(request()->routeIs('pro.einvoices.index'))
            <span>Facturation électronique</span>
        @else
            <a href="{{ route('pro.einvoices.index') }}">Facturation électronique</a>
        @endif
    </nav>
    @unless(request()->routeIs('pro.trial.*'))
        @include('pro.partials.trial-link')
    @endunless
    @if($readonly && ! request()->routeIs('pro.trial.*'))
        <p class="fx-notice">Votre essai est terminé. Vous pouvez consulter vos dossiers et télécharger vos copies.
            @if(\App\Support\PlatformFeatures::proSubscriptionsEnabled())<a href="{{ route('pro.subscription') }}">Choisir un abonnement Prokejem</a>@endif
        </p>
    @endif
    @if(\App\Services\EInvoicing\OperationApproval::enforced() && !request()->routeIs('pro.trial.*'))
        @include('pro.einvoices.approvals')
    @endif
    @yield('workspace')
    <footer>@if(empty($sending) || $readonly)Le dépôt réel est désactivé pour ce compte. @endif
        Pensez à conserver vos originaux. Ce service ne fournit pas d’archivage légal.
        <a href="https://www.impots.gouv.fr/professionnel/je-decouvre-la-facturation-electronique" target="_blank" rel="noopener noreferrer">Guide de la DGFiP ↗</a>
    </footer>
</div>
@endsection
