@extends('tools.layout')

@push('head')
    <script defer src="{{ asset('js/vat-calculator.js') }}?v={{ filemtime(public_path('js/vat-calculator.js')) }}"></script>
@endpush

@section('content')
<div class="vat-page">
    <h1>Calculateur de TVA HT et TTC</h1>
    <p>Partez d’un prix hors taxes ou toutes taxes comprises. Le calcul se fait sur votre appareil.</p>
    <noscript><p>Activez JavaScript pour le calcul instantané ou utilisez les formules ci-dessous.</p></noscript>
    <section class="vat-panel card" aria-label="Calcul de TVA" data-calculator hidden>
        <div class="vat-controls">
            <fieldset>
                <legend>Je connais le prix</legend>
                <div class="vat-switch">
                    <label><input name="direction" type="radio" value="net" checked><span>HT</span></label>
                    <label><input name="direction" type="radio" value="gross"><span>TTC</span></label>
                </div>
            </fieldset>
            <label for="vat-amount" id="amount-label">Montant HT en euros</label>
            <input id="vat-amount" type="text" inputmode="decimal" maxlength="24" value="100" autocomplete="off" aria-describedby="vat-error">
            <label for="vat-rate">Taux de TVA en %</label>
            <input id="vat-rate" type="text" inputmode="decimal" maxlength="7" value="20" autocomplete="off" aria-describedby="vat-error">
            <div class="biz-presets">
                @foreach(['20','10','8,5','5,5','2,1','0'] as $rate)
                    <button class="secondary" type="button" data-rate="{{ $rate }}">{{ $rate }} %</button>
                @endforeach
            </div>
            <p id="vat-error" role="alert" hidden></p>
            <button type="button" id="vat-reset" class="text-button">Réinitialiser</button>
        </div>
        <div class="vat-results" aria-live="polite" aria-atomic="true">
            <h2>Votre calcul</h2>
            <p>Prix hors taxes <output id="vat-net" for="vat-amount vat-rate">—</output></p>
            <p>Montant de la TVA <output id="vat-tax" for="vat-amount vat-rate">—</output></p>
            <p>Prix TTC <output id="vat-gross" for="vat-amount vat-rate">—</output></p>
            <div class="guide-actions">
                <a class="primary" href="{{ route('tools.create-invoice') }}">Créer une facture →</a>
                <a href="{{ route('tools.create-quote') }}">Créer un devis</a>
            </div>
        </div>
    </section>
    <section class="biz-help card">
        <h2>Comment calculer la TVA à partir du HT ou du TTC ?</h2>
        <p>Pour passer du HT au TTC, multipliez le prix HT par 1 + le taux divisé par 100. À 20 %, un prix de 100 € HT donne 120 € TTC.</p>
        <p>Dans l’autre sens, divisez le prix TTC par ce même coefficient. Avec 110 € TTC à 10 %, vous obtenez 100 € HT et 10 € de TVA. L’outil arrondit au centime et conserve le montant saisi.</p>
        <h3>Quel taux choisir ?</h3>
        <p>Le taux normal est de 20 % en métropole et de 8,5 % en Guadeloupe, en Martinique et à La Réunion. Des taux particuliers existent. Vérifiez <a href="https://www.economie.gouv.fr/particuliers/impots-et-fiscalite/gerer-mes-autres-impots-et-taxes/tva-quels-sont-les-taux-de-votre-quotidien">les taux de TVA selon l’opération</a>. Pour <a href="{{ route('tools.mayotte-invoicing') }}">Mayotte</a>, vérifiez les règles locales avant de facturer.</p>
    </section>
</div>
@include('tools.business-links')
@endsection
