@extends('pro.layout')
@section('title', $invoice->documentLabel() . ' ' . $invoice->invoice_number . ' - Espace Pro')

@section('content')
@include('pro.partials.attach-client', ['record' => $invoice])
@push('head')
<link rel="stylesheet" href="{{ asset('css/pro-document-sheet.css') }}?v={{ @filemtime(public_path('css/pro-document-sheet.css')) }}">
@endpush
<style>
    .invoice-actions-bar { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 20px; }
    .invoice-actions-bar .btn { border-radius: 10px; font-size: 0.85rem; padding: 8px 18px; }
    .btn-download-pdf { background: linear-gradient(135deg, #10b981, #059669); color: #fff; border: none; }
    .btn-download-pdf:hover { background: linear-gradient(135deg, #059669, #047857); color: #fff; transform: translateY(-1px); box-shadow: 0 4px 12px rgba(16, 185, 129, 0.35); }
    @media (max-width: 576px) {
        .invoice-actions-bar .btn,
        .invoice-actions-bar form,
        .invoice-actions-bar form .btn { width: 100%; }
    }
</style>

<div class="pro-content-header">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1" style="font-size: 0.8rem;">
                <li class="breadcrumb-item"><a href="{{ route('pro.dashboard') }}" style="color: var(--pro-primary);">Espace Pro</a></li>
                <li class="breadcrumb-item"><a href="{{ route('pro.invoices') }}" style="color: var(--pro-primary);">Factures</a></li>
                <li class="breadcrumb-item active">{{ $invoice->invoice_number }}</li>
            </ol>
        </nav>
        <h1>{{ $invoice->documentLabel() }} {{ $invoice->invoice_number }}</h1>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        @if($invoice->isIssued())
            <a class="btn btn-pro-outline" href="{{ route('pro.einvoices.prepare', $invoice) }}">Factur-X et suivi</a>
        @endif
        <span class="pro-status pro-status-{{ $invoice->getStatusColor() }}" style="font-size: 0.88rem; padding: 8px 16px;">{{ $invoice->getStatusLabel() }}</span>
        @if($invoice->status !== 'draft')
            @include('pro.partials.record-payment')
        @endif
    </div>
</div>

@isset($preflight)
    @include('pro.einvoices.preflight')
@endisset
@if($invoice->status === 'draft')
    <section class="pro-card mb-3" id="finaliser" style="scroll-margin-top:6rem">
        <h2 class="pro-card-title">Finaliser la facture</h2>
        <p>Vérifiez les lignes et les coordonnées. Le numéro définitif sera attribué et la facture ne sera plus modifiable. Aucun envoi à cette étape.</p>
        <form method="POST" action="{{ route('pro.invoices.status', $invoice) }}">
            @csrf @method('PUT')
            @include('pro.einvoices.strict')
            <button type="submit" class="btn btn-pro-primary" name="status" value="finalize">Finaliser la facture</button>
        </form>
        @if(($preflight['due'] ?? $invoice->balance()) > 0)
            <details class="mt-3">
                <summary>Le client a déjà payé la totalité</summary>
                @include('pro.partials.record-payment')
            </details>
        @endif
    </section>
@else
    <section class="pro-card mb-3" aria-label="Suivi des envois">
        <h2 class="pro-card-title">Suivi des envois</h2>
        <p><strong>E-mail</strong> · @if($invoice->sent_to_email && $invoice->sent_at)PDF envoyé à {{ $invoice->sent_to_email }} le {{ $invoice->sent_at->timezone('Europe/Paris')->format('d/m/Y à H\hi') }} (Paris)@else Aucun envoi confirmé dans Prokejem @endif</p>
        <p><strong>Facturation électronique</strong> · @if(!empty($dispatch))<a href="{{ route('pro.einvoices.show', $dispatch) }}">{{ \App\Models\ElectronicDocument::STATES[$dispatch->state] ?? 'Consulter le journal' }} →</a>@else Aucun dépôt enregistré @endif</p>
    </section>
@endif
@include('pro.partials.receipts')
<div class="pk-sheet-frame">
    <article class="pk-sheet" aria-label="Aperçu du document">
        @include('pro.partials.invoice-sheet')
    </article>
</div>

{{-- Action Buttons --}}
<div class="invoice-actions-bar">
    <a href="{{ route('pro.invoices.download', $invoice->id) }}" class="btn btn-download-pdf">
        <i class="fas fa-file-pdf me-1"></i> Télécharger PDF
    </a>
    @if($invoice->isEditable())
    <a href="{{ route('pro.invoices.edit', $invoice->id) }}" class="btn btn-pro-primary">
        <i class="fas fa-edit me-1"></i> Modifier
    </a>
    @endif
    <button onclick="window.print()" class="btn btn-pro-outline">
        <i class="fas fa-print me-1"></i> Imprimer
    </button>
    <a href="{{ route('pro.invoices') }}" class="btn btn-light" style="border-radius: 10px;">
        <i class="fas fa-arrow-left me-1"></i> Retour
    </a>
</div>

@include('pro.partials.free-watermark-notice', ['documentLabel' => $invoice->isCreditNote() ? 'le PDF de cet avoir' : 'le PDF de cette facture', 'pkDocument' => $invoice, 'pkLine' => true])

@include('pro.partials.invoice-reminder')
@include('pro.partials.invoice-adjustments')

@if(in_array($invoice->status, ['draft', 'sent', 'overdue', \App\Models\ProInvoice::STATUS_ISSUED]))
<div class="pro-card mt-3" style="max-width: 720px;">
    <div class="pro-card-title"><i class="fas fa-envelope text-primary"></i> Envoyer {{ $invoice->isCreditNote() ? 'l’avoir' : 'la facture' }} par email</div>
    <p>Le PDF est envoyé par e-mail uniquement. Pour un dépôt électronique, utilisez « Factur-X et suivi ».@if($invoice->status === 'draft') L’envoi par e-mail finalise aussi la facture.@endif</p>
    <form method="POST" action="{{ route('pro.invoices.sendEmail', $invoice->id) }}" class="row g-3">
        @csrf
        @include('pro.einvoices.strict')
        <div class="col-md-5">
            <label class="form-label fw-semibold">Destinataire</label>
            <input type="email" name="email" value="{{ $invoice->client_email }}" class="form-control" required>
        </div>
        <div class="col-md-7">
            <label class="form-label fw-semibold">Message (facultatif)</label>
            <input type="text" name="message" class="form-control" placeholder="{{ $invoice->isCreditNote() ? 'Veuillez trouver votre avoir en pièce jointe.' : 'Veuillez trouver votre facture en pièce jointe.' }}">
        </div>
        @if(! $invoice->isCreditNote() && $user->hasActiveProSubscription() && $invoice->due_date && ! $invoice->reminder_sent_at)
        <div class="col-12">
            <div class="form-check">
                <input type="hidden" name="auto_reminder" value="0">
                <input class="form-check-input" type="checkbox" name="auto_reminder" value="1" id="pkInvoiceAutoReminder">
                <label class="form-check-label" for="pkInvoiceAutoReminder">Relancer ce destinataire une seule fois si la facture reste impayée (Premium)</label>
                @include('pro.partials.client-delay')
                @if($invoice->reminder_enabled)<small>Un nouvel envoi remplace la relance précédente. Laissez la case vide pour l’annuler.</small>@endif
            </div>
        </div>
        @endif
        <div class="col-12"><button class="btn btn-pro-primary"><i class="fas fa-paper-plane me-1"></i> Envoyer le PDF par e-mail</button></div>
    </form>
</div>
@endif
@endsection
