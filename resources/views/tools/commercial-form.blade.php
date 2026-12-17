@extends('tools.layout')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/commercial-documents.css') }}?v={{ filemtime(public_path('css/commercial-documents.css')) }}">
    <script defer src="{{ asset('js/commercial-documents.js') }}?v={{ filemtime(public_path('js/commercial-documents.js')) }}"></script>
@endpush

@section('content')
@php
    $errorsList = $problems ?? new \Illuminate\Support\MessageBag();
    $value = fn ($key, $default = '') => $data[$key] ?? $default;
    $label = $invoice ? 'facture' : 'devis';
@endphp
<div class="commercial">
    <div class="doc-heading">
        <h1>{{ $meta['name'] }}</h1>
        @if($free)
            <span class="doc-tag">{{ $invoice ? 'Première facture offerte' : 'Premier devis offert' }}</span>
        @endif
    </div>
    <p class="doc-intro">
        @if($free)
            Téléchargez le premier PDF gratuitement, sans inscription. Puis {{ $price }} par {{ $invoice ? 'nouvelle facture' : 'nouveau devis' }}.
        @else
            L’aperçu est gratuit. Le téléchargement de ce nouveau PDF coûte {{ $price }}{{ auth()->guest() ? ' après inscription' : '' }}, sans abonnement.
        @endif
    </p>
    @if(isset($recent) && $recent->isNotEmpty())
        <details class="doc-history" @if(request()->has('historique')) open @endif>
            <summary>{{ $invoice ? 'Mes factures' : 'Mes devis' }}</summary>
            @foreach($recent as $entry)
                <a href="{{ route('tool-documents.show', $entry) }}">
                    <span>{{ $entry->payload['number'] }} · {{ $entry->payload['client_name'] }}</span>
                    <span>{{ $entry->canDownload() ? 'Télécharger' : 'Reprendre' }} →</span>
                </a>
            @endforeach
            @if($recent->previousPageUrl())<a href="{{ $recent->previousPageUrl() }}">← Plus récents</a>@endif
            @if($recent->nextPageUrl())<a href="{{ $recent->nextPageUrl() }}">Plus anciens →</a>@endif
        </details>
    @endif
    @if($errorsList->any())
        <div class="doc-problems" role="alert" tabindex="-1">
            <strong>Vérifiez les champs suivants</strong>
            <ul>@foreach($errorsList->unique() as $problem)<li>{{ $problem }}</li>@endforeach</ul>
        </div>
    @endif
    <form id="commercial-form" action="{{ route('tool-documents.store', $kind) }}" method="post" class="card">
        @csrf
        <section>
            <div class="doc-grid doc-dates">
                <label>Numéro
                    <input name="number" value="{{ $value('number') }}" maxlength="48" required>
                </label>
                <label>Date d’émission
                    <input type="date" name="date" value="{{ $value('date') }}" required>
                </label>
                @if($invoice)
                    <label>Date de l’opération
                        <input type="date" name="service_date" value="{{ $value('service_date') }}" required>
                    </label>
                    <label>Échéance
                        <input type="date" name="due_date" value="{{ $value('due_date') }}" required>
                    </label>
                @else
                    <label>Valable jusqu’au
                        <input type="date" name="valid_until" value="{{ $value('valid_until') }}" required>
                    </label>
                @endif
            </div>
            @if($invoice)<small>Adaptez le numéro proposé à la suite de vos factures.</small>@endif
        </section>

        <section class="doc-grid doc-people">
            @foreach(['seller' => 'Vos coordonnées', 'client' => 'Votre client'] as $side => $title)
                @php($seller = $side === 'seller')
                <div>
                    <h2>{{ $title }}</h2>
                    <label>Nom ou raison sociale
                        <input name="{{ $side }}_name" autocomplete="section-{{ $side }} organization" value="{{ $value($side.'_name') }}" maxlength="160" placeholder="{{ $seller ? 'Votre entreprise ou votre nom' : 'Nom du client' }}" required>
                    </label>
                    <label>Adresse complète
                        <textarea name="{{ $side }}_address" autocomplete="section-{{ $side }} street-address" maxlength="400" rows="2" placeholder="Rue, code postal, ville et pays" required>{{ $value($side.'_address') }}</textarea>
                    </label>
                    <details @if($errorsList->any()) open @endif>
                        <summary>{{ $seller ? 'SIRET, TVA et contact' : 'Immatriculation, TVA et e-mail' }}</summary>
                        <label>E-mail
                            <input name="{{ $side }}_email" type="email" autocomplete="section-{{ $side }} email" maxlength="254" value="{{ $value($side.'_email') }}">
                        </label>
                        @if($seller)
                            <label>Téléphone<input type="tel" name="seller_phone" maxlength="30" value="{{ $value('seller_phone') }}"></label>
                            <label>SIRET<input name="siret" inputmode="numeric" pattern="[0-9]{14}" maxlength="14" placeholder="14 chiffres" value="{{ $value('siret') }}"></label>
                            <label>N° de TVA<input name="tva_number" maxlength="40" value="{{ $value('tva_number') }}"></label>
                        @else
                            <label>Immatriculation<input name="client_registration_number" maxlength="64" value="{{ $value('client_registration_number') }}"></label>
                            <label>N° de TVA<input name="client_vat_number" maxlength="40" value="{{ $value('client_vat_number') }}"></label>
                        @endif
                    </details>
                </div>
            @endforeach
        </section>

        <section>
            <h2>Produits et prestations</h2>
            <div class="doc-grid doc-subject">
                <label>Objet du {{ $invoice ? 'document' : 'devis' }}
                    <input name="subject" maxlength="255" value="{{ $value('subject') }}" placeholder="Ex. Peinture du salon" required>
                </label>
                <label>Type d’opération
                    <select name="operation_type">
                        @foreach(['services' => 'Prestations de services', 'goods' => 'Vente de biens', 'mixed' => 'Biens et services'] as $code => $text)
                            <option value="{{ $code }}" @selected($value('operation_type') === $code)>{{ $text }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <div id="doc-lines">
                @foreach($data['items'] as $index => $item)
                    <div class="doc-line doc-grid">
                        <label>Désignation
                            <input name="items[{{ $index }}][description]" maxlength="500" required placeholder="Produit ou prestation" value="{{ $item['description'] ?? '' }}">
                        </label>
                        @foreach(['quantity' => ['Qté', '0.01', '999999'], 'unit_price' => ['Prix HT (€)', '0', '9999999.99'], 'discount_percent' => ['Remise (%)', '0', '100'], 'tax_rate' => ['TVA (%)', '0', '100']] as $field => [$title, $min, $max])
                            <label>{{ $title }}
                                <input name="items[{{ $index }}][{{ $field }}]" type="number" min="{{ $min }}" max="{{ $max }}" step="0.01" inputmode="decimal" @required($field !== 'discount_percent') placeholder="0" value="{{ $item[$field] ?? '' }}">
                            </label>
                        @endforeach
                        <div class="line-total">Total HT<output>—</output></div>
                        <button class="remove-line" type="button" aria-label="Retirer la ligne {{ $index + 1 }}" title="Retirer cette ligne" hidden>×</button>
                    </div>
                @endforeach
            </div>
            <button type="button" class="secondary" id="add-line" hidden>＋ Ajouter une ligne</button>
            @if($invoice)
                <label id="exemption">Mention d’exonération pour la TVA à 0 %
                    <input name="vat_exemption_reason" maxlength="255" value="{{ $value('vat_exemption_reason') }}" placeholder="Indiquez le motif applicable à votre activité">
                </label>
            @endif
        </section>

        <section>
            @if($invoice)
                <h2>Règlement</h2>
                <div class="doc-grid doc-terms">
                    <label>Type de client
                        <select name="client_type">
                            <option value="individual">Particulier</option>
                            <option value="business" @selected($value('client_type') === 'business')>Professionnel</option>
                        </select>
                    </label>
                    <label>Moyen de paiement
                        <select name="payment_method">
                            @foreach(['virement'=>'Virement', 'cheque'=>'Chèque', 'especes'=>'Espèces', 'carte'=>'Carte bancaire', 'other'=>'Autre'] as $code => $text)
                                <option value="{{ $code }}" @selected($value('payment_method') === $code)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Conditions de paiement<input name="payment_terms" maxlength="1000" required value="{{ $value('payment_terms') }}"></label>
                    <label>Escompte<input name="early_payment_discount" maxlength="255" required value="{{ $value('early_payment_discount') }}"></label>
                    <label id="penalty">Pénalités de retard annuelles (%)<input type="number" name="late_penalty_rate" min="0" max="100" step="0.01" value="{{ $value('late_penalty_rate') }}"></label>
                </div>
            @endif
            <details @if($errorsList->any()) open @endif>
                <summary>{{ $invoice ? 'Bon de commande, livraison et notes' : 'Acompte, lieu, conditions et notes' }}</summary>
                <div class="doc-grid doc-terms">
                    @if($invoice)
                        <label>Bon de commande<input name="purchase_order_number" maxlength="100" value="{{ $value('purchase_order_number') }}"></label>
                        <label>Adresse de livraison<input name="delivery_address" maxlength="400" value="{{ $value('delivery_address') }}"></label>
                    @else
                        <label>Acompte (%)<input type="number" name="deposit_percentage" min="0" max="100" step="0.01" value="{{ $value('deposit_percentage') }}"></label>
                        <label>Lieu d’exécution<input name="execution_location" maxlength="255" value="{{ $value('execution_location') }}"></label>
                        <label>Conditions<textarea name="conditions" rows="3" maxlength="2000">{{ $value('conditions') }}</textarea></label>
                    @endif
                    <label>Notes et mentions complémentaires<textarea name="notes" rows="3" maxlength="2000">{{ $value('notes') }}</textarea></label>
                </div>
            </details>
        </section>

        <section class="doc-bottom">
            <div class="doc-totals" aria-live="polite">
                <p>Total HT <output id="subtotal">—</output></p>
                <p>TVA <output id="tax-amount">—</output></p>
                <p>Total TTC <output id="grand-total">—</output></p>
            </div>
            <div>
                <button class="primary" type="submit">{{ $free ? ($invoice ? 'Créer ma facture gratuite' : 'Créer mon devis gratuit') : 'Voir l’aperçu' }}</button>
                <small>{{ $free ? 'Vérifiez vos informations avant de créer le PDF offert.' : 'Vous pourrez corriger le document avant de payer.' }}</small>
            </div>
        </section>
    </form>
    <p class="doc-footnote">Vérifiez la numérotation, la TVA et les mentions propres à votre activité. Les données saisies sont enregistrées sous forme chiffrée sur Prokejem à la validation. Les documents sans compte et les aperçus non réglés sont conservés {{ \App\Models\ToolDocument::DAYS }} jours.</p>
    <a class="doc-switch" href="{{ route($invoice ? 'tools.create-quote' : 'tools.create-invoice') }}">{{ $invoice ? 'Créer un devis' : 'Créer une facture' }} →</a>
</div>
@endsection
