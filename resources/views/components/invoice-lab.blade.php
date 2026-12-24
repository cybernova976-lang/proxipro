@push('head')
<link rel="stylesheet" href="{{ asset('css/invoice-lab.css') }}?v={{ filemtime(public_path('css/invoice-lab.css')) }}">
<script type="module" src="{{ asset('js/invoice-lab.js') }}?v={{ filemtime(public_path('js/invoice-lab.js')) }}"></script>
@endpush
<div class="il" data-lab id="simulateur"
    @isset($savedTrial)
        data-play="{{ route('pro.trial.play') }}" data-csrf="{{ csrf_token() }}"
        data-history="{{ $savedTrial->exercise ?? '[]' }}" data-revision="{{ $savedTrial->revision }}" data-sequence="{{ $savedTrial->sequence }}"
    @endisset
>
    <div class="il-head">
        <div>
            <div class="fx-kicker">{{ isset($savedTrial) ? 'Exercice privé' : 'Simulation locale' }} · Sans valeur commerciale</div>
            @if($public || isset($savedTrial))<h2>Essayez le parcours d’une facture</h2>@else<h1>De la facture au paiement</h1>@endif
            <p>Vous vendez une prestation à une entreprise en France. Jouez les deux rôles, sans envoi ni paiement réel. {{ isset($savedTrial) ? 'Chaque étape validée est enregistrée sur votre compte.' : 'L’exercice s’efface en quittant la page.' }}</p>
        </div>
        @unless($public || isset($savedTrial))<a class="fx-btn alt" href="{{ route('pro.einvoices.index',['tab'=>'demo']) }}">Tous les essais</a>@endunless
    </div>
    <noscript>Activez JavaScript pour jouer les deux rôles.</noscript>
    <div class="il-work" hidden>
        <section class="il-route" aria-label="Parcours de la facture">
            <div class="il-position" role="status" aria-live="polite" aria-atomic="true">
                <strong data-position></strong><span data-next-step></span>
            </div>
            <ol class="il-track" aria-label="Étapes de la simulation">
                @foreach(\App\Services\EInvoicing\InvoiceProgress::STEPS as $label)
                    <li><span>{{ $loop->iteration }}</span><b>{{ $label }}</b></li>
                @endforeach
            </ol>
        </section>
        <div class="il-roles" role="group" aria-label="Choisir le rôle à jouer">
            <button type="button" data-role="seller"><span aria-hidden="true">A</span><strong>Atelier Indigo</strong><small>Fournisseur</small></button>
            <button type="button" data-role="buyer"><span aria-hidden="true">S</span><strong>Studio Horizon</strong><small>Client</small></button>
        </div>
        <div class="il-columns">
            <section class="fx-card il-controls">
                <div class="il-caption">
                    @include('components.invoice-scene')
                    <div><div class="fx-kicker" data-perspective></div>
                        <h2 tabindex="-1" data-title></h2>
                    </div>
                </div>
                <p data-guide></p>
                <div class="il-tip" data-tip></div>
                <form data-edit>
                    <label>Prestation fictive<select name="service"></select></label>
                    <div class="il-pair">
                        <label>Quantité<input name="quantity" type="number" min="1" max="99" required value="2"></label>
                        <label>Prix unitaire HT (€)<input name="price" type="text" inputmode="decimal" maxlength="8" required value="125,00"></label>
                    </div>
                    <button class="fx-btn" type="submit" data-save>Créer la facture fictive</button>
                </form>
                <div data-actions></div>
                @isset($savedTrial)<p data-sync role="status">Progression à jour</p>@endisset
                <p data-feedback role="status" aria-live="polite"></p>
                <div class="il-reset"><button type="button" data-reset>Recommencer</button></div>
            </section>
            <section class="il-sheet" aria-label="Document fictif">
                <div class="il-sheet-head"><strong data-number></strong><span data-state></span></div>
                <div class="il-pair"><div><small>Émetteur</small><b>Atelier Indigo</b></div><div><small>Client</small><b>Studio Horizon</b></div></div>
                <div data-item></div>
                <div class="il-data" data-structured hidden>
                    <strong>Lecture par le logiciel · extrait simplifié</strong>
                    <code data-fields></code>
                </div>
                <dl>
                    <div><dt>Total HT</dt><dd data-ht></dd></div>
                    <div><dt>TVA fictive · 20 %</dt><dd data-vat></dd></div>
                    <div><dt>Total TTC</dt><dd data-ttc></dd></div>
                    <div><dt data-balance-title>Reste à payer</dt><dd data-balance></dd></div>
                </dl>
                <p data-receipt></p>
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
