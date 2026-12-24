@extends('pro.einvoices.layout')
@push('head')
<link rel="stylesheet" href="{{ asset('css/invoice-lab.css') }}?v={{ filemtime(public_path('css/invoice-lab.css')) }}">
<script type="module" src="{{ asset('js/invoice-lab.js') }}?v={{ filemtime(public_path('js/invoice-lab.js')) }}"></script>
@endpush
@section('workspace')
<div class="il" data-lab>
    <div class="il-head">
        <div>
            <div class="fx-kicker">Simulation locale · Sans valeur commerciale</div>
            <h1>De la facture au paiement</h1>
            <p>Deux entreprises fictives. Aucun envoi réel. L’exercice s’efface en quittant la page.</p>
        </div>
        <a class="fx-btn alt" href="{{ route('pro.einvoices.index',['tab'=>'demo']) }}">Tous les essais</a>
    </div>
    <noscript>Activez JavaScript pour jouer les deux rôles.</noscript>
    <div class="il-work" hidden>
        <div class="il-roles" role="group" aria-label="Choisir le rôle à jouer">
            <button type="button" data-role="seller"><span aria-hidden="true">A</span><strong>Atelier Indigo</strong><small>Fournisseur</small></button>
            <button type="button" data-role="buyer"><span aria-hidden="true">S</span><strong>Studio Horizon</strong><small>Client</small></button>
        </div>
        <ol class="il-track" aria-label="Étapes de la simulation">
            @foreach(['Création','Envoi','Réception','Décision','Solde'] as $label)
                <li><span>{{ $loop->iteration }}</span>{{ $label }}</li>
            @endforeach
        </ol>
        <div class="il-columns">
            <section class="fx-card il-controls">
                <div class="fx-kicker" data-perspective></div>
                <h2 tabindex="-1" data-title></h2>
                <p data-guide></p>
                <form data-edit>
                    <label>Prestation fictive<select name="service"></select></label>
                    <div class="il-pair">
                        <label>Quantité<input name="quantity" type="number" min="1" max="99" required value="2"></label>
                        <label>Prix unitaire HT (€)<input name="price" type="text" inputmode="decimal" maxlength="8" required value="125,00"></label>
                    </div>
                    <button class="fx-btn" type="submit" data-save>Créer la facture fictive</button>
                </form>
                <div data-actions></div>
                <p data-feedback role="status" aria-live="polite"></p>
                <div class="il-reset"><button type="button" data-reset>Recommencer</button></div>
            </section>
            <section class="il-sheet" aria-label="Document fictif">
                <div class="il-sheet-head"><strong data-number></strong><span data-state></span></div>
                <div class="il-pair"><div><small>Émetteur</small><b>Atelier Indigo</b></div><div><small>Client</small><b>Studio Horizon</b></div></div>
                <div data-item></div>
                <dl>
                    <div><dt>Total HT</dt><dd data-ht></dd></div>
                    <div><dt>TVA fictive · 20 %</dt><dd data-vat></dd></div>
                    <div><dt>Total TTC</dt><dd data-ttc></dd></div>
                    <div><dt data-balance-title>Reste à payer</dt><dd data-balance></dd></div>
                </dl>
                <p data-reference></p>
                <strong class="il-stamp">Exemple · Sans valeur commerciale</strong>
            </section>
        </div>
        <section class="fx-card">
            <h2>Historique de l’exercice</h2>
            <ol class="il-log" data-log></ol>
        </section>
    </div>
</div>
@endsection
