@extends('pro.layout')
@section('title', 'Document en lecture seule')
@push('head')
<link rel="stylesheet" href="{{ asset('css/pro-document-sheet.css') }}?v={{ filemtime(public_path('css/pro-document-sheet.css')) }}">
@endpush
@section('content')
@php($type = isset($invoice) ? 'invoices' : 'quotes')
<div class="pro-content-header">
    <h1>Lecture seule</h1>
    <a class="btn btn-pro-outline" href="{{ route('pro.'.$type) }}">Retour à la liste</a>
    @if(($invoice ?? $quote)->status !== 'draft')
        <a class="btn btn-pro-outline" href="{{ route('pro.'.$type.'.download', $invoice ?? $quote) }}">Télécharger le PDF</a>
    @endif
</div>
<p>Votre essai de 7 jours est terminé. Vos documents sont conservés.</p>
@if(isset($invoice) && $invoice->finalized_at)
    <a class="btn btn-pro-outline mb-2" href="{{ route('pro.einvoices.prepare', $invoice) }}">Factur-X et suivi</a>
    @if($invoice->canRecordPayment() || $invoice->canBeCredited())
        <p>Vous pouvez encore enregistrer un règlement ou émettre un avoir sur cette facture.</p>
    @endif
    @include('pro.partials.record-payment')
    @include('pro.partials.receipts')
    @include('pro.partials.invoice-adjustments')
@endif
@if($proSubscriptionsEnabled ?? false)
    <a class="btn btn-pro-primary mb-3" href="{{ route('pro.subscription') }}">Choisir mon abonnement</a>
@else
    <p>{{ \App\Services\CommercialDocumentAllowance::SUBSCRIPTIONS_CLOSED }}</p>
@endif
<div class="pk-sheet-frame">
    <article class="pk-sheet" aria-label="Aperçu du document">
        @include(isset($invoice) ? 'pro.partials.invoice-sheet' : 'pro.partials.quote-sheet')
    </article>
</div>
@endsection
