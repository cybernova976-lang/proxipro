@extends('pro.einvoices.layout')
@section('topbar_title', 'Dépenses fournisseurs')
@push('head')
<link rel="stylesheet" href="{{ asset('css/pro-purchases.css') }}?v={{ filemtime(public_path('css/pro-purchases.css')) }}">
@unless($readonly)
    @vite('resources/js/purchase-reader.js')
@endunless
@endpush
@section('workspace')
@php
    $categories = \App\Services\EInvoicing\PurchaseLedger::CATEGORIES;
    $states = \App\Services\EInvoicing\PurchaseLedger::STATES;
    $date = fn($value) => $value ? implode('/', array_reverse(explode('-', $value))) : 'À préciser';
    $money = fn($value) => \App\Support\Money::eur($value / 100);
@endphp
@include('pro.finance.tabs')
<div class="fx-head">
    <div><h1>Dépenses fournisseurs</h1><p>Classez vos achats et retrouvez les prochaines échéances.</p></div>
    <div class="fx-actions">
        <a class="fx-btn alt" href="{{ route('pro.einvoices.archives') }}">Originaux et journaux</a>
        <a class="fx-btn" download href="{{ route('pro.einvoices.csv', $filters) }}">Exporter en CSV ↓</a>
    </div>
</div>
<section class="purchases-summary" aria-label="Échéances en euros pour la sélection">
    @foreach(['open'=>'Reste à payer','late'=>'En retard','soon'=>'D’ici 7 jours'] as $key=>$name)
        <div class="purchases-{{ $key }}"><span>{{ $name }}</span><strong>{{ $money($totals[$key]) }}</strong></div>
    @endforeach
</section>
<small>Totaux de la sélection en euros. Avoirs et pièces hors suivi exclus.
    @if($totals['foreign']) {{ $totals['foreign'] }} en devises à suivre séparément. @endif
    @if($totals['review']) {{ $totals['review'] }} à vérifier avant prise en compte. @endif
</small>
@if(!$readonly)
<details class="fx-card purchases-import" @if($errors->any() && old('kind')) open @endif>
    <summary>＋ Ajouter une facture ou un avoir PDF</summary>
    <p>Choisissez un PDF. Prokejem lit le texte ou le scan sur votre appareil. Vérifiez les champs avant l’enregistrement dans votre espace privé.</p>
    @if($access['state'] === 'available')<p>Le premier enregistrement démarre vos 7 jours d’essai sans carte.</p>@endif
    <form method="post" id="purchase-import" class="purchases-fields" enctype="multipart/form-data" action="{{ route('pro.einvoices.purchase') }}">
        @csrf
        <label class="purchases-wide">Original PDF · 5 Mo maximum<input type="file" name="pdf" accept="application/pdf" required></label>
        <label>Type de pièce<select name="kind"><option value="380">Facture</option><option value="381" @selected(old('kind')==='381')>Avoir</option></select></label>
        <div class="purchase-read" hidden>
            <div class="fx-actions">
                <span role="status" aria-live="polite"></span>
                <button type="button" class="fx-btn alt" data-scan hidden>Relire comme un scan</button>
                <button type="button" class="fx-btn alt" data-stop>Passer à la saisie manuelle</button>
            </div>
            <details hidden>
                <summary>Comparer avec l’original</summary>
                <div class="fx-actions"><button type="button" class="fx-btn alt" data-prev>← Précédente</button>
                    <span data-page></span><button type="button" class="fx-btn alt" data-next>Suivante →</button></div>
                <label class="purchase-zoom"><input type="checkbox">Agrandir pour lire les détails</label>
                <div data-preview></div>
            </details>
        </div>
        <label>Fournisseur<input name="supplier" required maxlength="160" value="{{ old('supplier') }}"></label>
        <label>Numéro de pièce<input name="number" required maxlength="80" value="{{ old('number') }}"></label>
        <label>Catégorie<select name="group">@foreach($categories as $key=>$name)<option value="{{ $key }}" @selected(old('group')===$key)>{{ $name }}</option>@endforeach</select></label>
        <label>Émission<input name="issued" type="date" required value="{{ old('issued') }}"></label>
        <label>Échéance éventuelle<input name="due" type="date" value="{{ old('due') }}"></label>
        @include('pro.partials.alert-days',['value'=>old('alert_days',0)])
        <label>Total TTC en €<input inputmode="decimal" name="total" placeholder="120,00" required value="{{ old('total') }}"></label>
        <label>HT en € (facultatif)<input inputmode="decimal" name="net" placeholder="100,00" value="{{ old('net') }}"></label>
        <label>Net à payer en € (après acompte)<input inputmode="decimal" name="balance" placeholder="Par défaut, le TTC" value="{{ old('balance') }}"></label>
        <small><strong data-vat></strong>Indiquez les montants positifs, même pour un avoir. La TVA correspond à la différence entre TTC et HT.</small>
        <button class="fx-btn">Enregistrer la dépense</button>
    </form>
</details>
@endif
<section class="fx-card purchases-list">
    <h2>Mes achats · {{ $items->total() }}</h2>
    <form class="purchases-filters" action="{{ route('pro.einvoices.purchases') }}">
        <label>Émission<input type="month" name="month" value="{{ $filters['month'] ?? '' }}"></label>
        <label>Catégorie<select name="category"><option value="">Toutes</option>@foreach($categories as $key=>$name)<option value="{{ $key }}" @selected(($filters['category'] ?? '')===$key)>{{ $name }}</option>@endforeach</select></label>
        <label>Suivi<select name="state"><option value="">Tous</option>@foreach($states as $key=>$name)<option value="{{ $key }}" @selected(($filters['state'] ?? '')===$key)>{{ $name }}</option>@endforeach</select></label>
        <button class="fx-btn alt">Filtrer</button>
    </form>
    @if(array_filter($filters))<a href="{{ route('pro.einvoices.purchases') }}">Réinitialiser les filtres</a>@endif
    @forelse($items as $row)
        @php($meta = $row['meta'])
        <article class="purchase" id="achat-{{ $row['id'] }}">
            <div class="purchase-main">
                <div><a href="{{ route('pro.einvoices.show', $row['id']) }}">{{ $meta['counterparty'] }}</a>
                    <small>{{ $meta['number'] }} · {{ $row['source'] }}</small>
                </div>
                <div>{{ $categories[$row['category']] }}<small>{{ $row['paid'] ? 'Réglée le '.$date($row['paid']) : 'Échéance · '.$date($row['due']) }}</small></div>
                <span class="purchase-status is-{{ $row['state'] }}">{{ $states[$row['state']] }}</span>
                <strong>{{ $row['state']==='credit' ? 'Avoir · ' : '' }}{{ str_replace('.', ',', (string)$meta['total']) }} {{ $meta['currency']==='EUR' ? '€' : $meta['currency'] }}
                    @if($row['balance'] !== $row['total'] && $row['balance'] !== null && $row['state']!=='paid')<small>Net initial · {{ $meta['currency']==='EUR' ? $money($row['balance']) : str_replace('.',',',(string)$meta['balance']).' '.$meta['currency'] }}</small>@endif
                </strong>
            </div>
            @unless($readonly)
            <details>
                <summary>Modifier le suivi<span class="visually-hidden"> de {{ $meta['number'] }}</span></summary>
                <form method="post" action="{{ route('pro.einvoices.classify',$row['id']) }}" class="purchases-fields">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="version" value="{{ $row['entry']['version'] ?? 0 }}">
                    <label>Catégorie<select name="group">@foreach($categories as $key=>$name)<option value="{{ $key }}" @selected($row['category']===$key)>{{ $name }}</option>@endforeach</select></label>
                    <label>Échéance de suivi<input name="due" type="date" value="{{ $row['due'] }}"></label>
                    @include('pro.partials.alert-days',['value'=>$row['entry']['alert_days']??0])
                    <label>Réglée le<input name="paid" type="date" max="{{ now('Europe/Paris')->toDateString() }}" value="{{ $row['paid'] }}"></label>
                    <label class="fx-check"><input type="checkbox" name="excluded" value="1" @checked($row['entry']['excluded'] ?? false)> Hors suivi des paiements</label>
                    <small>Effacez la date de règlement pour annuler le pointage. Le suivi ne modifie ni l’original ni les réponses SUPER PDP. @if($access['state'] === 'available')Le premier enregistrement démarre l’essai de 7 jours sans carte.@endif</small>
                    <button class="fx-btn">Enregistrer le suivi</button>
                </form>
            </details>
            @endunless
        </article>
    @empty
        <div class="fx-empty"><strong>{{ array_filter($filters) ? 'Aucun achat pour cette sélection' : 'Votre première dépense apparaîtra ici' }}</strong>
        <span>Importez une facture PDF ou consultez les originaux reçus dans votre boîte fournisseurs.</span>
        <a href="{{ route('pro.einvoices.index',['tab'=>'inbox']) }}">Ouvrir la boîte fournisseurs →</a></div>
    @endforelse
    {{ $items->links() }}
    <small>Le CSV reprend les filtres et toutes les pages. Les montants HT ou de TVA inconnus restent vides. Vérifiez la TVA déductible et les imputations comptables avec votre comptable.</small>
</section>
@endsection
