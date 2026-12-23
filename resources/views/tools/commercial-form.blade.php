@extends('tools.layout')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/document-trial.css') }}?v={{ filemtime(public_path('css/document-trial.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/commercial-documents.css') }}?v={{ filemtime(public_path('css/commercial-documents.css')) }}">
    <script defer src="{{ asset('js/commercial-documents.js') }}?v={{ filemtime(public_path('js/commercial-documents.js')) }}"></script>
    @include('commercial.assets')
@endpush

@section('content')
@php
    $errorsList = $problems ?? new \Illuminate\Support\MessageBag();
    $value = fn ($key, $default = '') => $data[$key] ?? $default;
    $special = $meta['group'] === 'business';
    $terms = \App\Support\BusinessDocument::TERMS[$tool] ?? [];
    $label = $invoice ? 'facture' : 'devis';
@endphp
<div @class(['commercial', 'biz-form' => $special])>
    <div class="doc-heading">
        <h1>{{ $meta['name'] }}</h1>
        @if(!$access && $free)
            <span class="doc-tag">{{ $invoice ? 'Première facture offerte' : 'Premier devis offert' }}</span>
        @endif
    </div>
    <p class="doc-intro">
        @if(!$access)
            @if($free)Remplissez le formulaire et téléchargez votre premier PDF sans inscription.@else
                Préparez votre aperçu puis retrouvez-le dans votre espace pro.
            @endif
            Profitez ensuite de 7 jours gratuits sans carte bancaire.
        @elseif($access['state'] === 'available')
            La création du PDF démarre vos 7 jours gratuits sans carte. Sans abonnement, vos documents passeront ensuite en lecture seule.
        @elseif(!$access['readonly'])
            Remplissez le formulaire et vérifiez votre document avant émission.
        @endif
    </p>
    @if($access && $access['state'] !== 'available')
        @include('pro.partials.document-trial')
    @endif
    @if($invoice && !$special)
        @if(!$privateDocument)
            <a class="ij-jump" href="#parcours-facture">Comment envoyer une facture électronique ? ↓</a>
        @endif
        @include('commercial.electronic-preparation')
    @endif
    @if(isset($recent) && $recent->isNotEmpty())
        <details class="doc-history" @if(request()->has('historique') || ($access['readonly'] ?? false)) open @endif>
            <summary>{{ $invoice ? 'Mes factures' : 'Mes devis' }}</summary>
            @foreach($recent as $entry)
                <a href="{{ $entry->dashboardUrl() }}">
                    <span>{{ $entry->payload['number'] ?? $entry->payload['reference'] ?? 'Brouillon' }} · {{ $entry->payload['client_name'] ?? 'À compléter' }}</span>
                    <span>{{ $entry->canDownload() ? 'Télécharger' : (($access['readonly'] ?? false) ? 'Consulter' : 'Reprendre') }} →</span>
                </a>
            @endforeach
            @if($recent->previousPageUrl())<a href="{{ $recent->previousPageUrl() }}">← Plus récents</a>@endif
            @if($recent->nextPageUrl())<a href="{{ $recent->nextPageUrl() }}">Plus anciens →</a>@endif
        </details>
    @endif
    @unless($access['readonly'] ?? false)
    @if($errorsList->any())
        <div class="doc-problems" role="alert" tabindex="-1">
            <strong>Vérifiez les champs suivants</strong>
            <ul>@foreach($errorsList->unique() as $problem)<li>{{ $problem }}</li>@endforeach</ul>
        </div>
    @endif
    @if(session('warning'))<p class="doc-problems" role="alert">{{ session('warning') }}</p>@endif
    <div class="ce-layout">
    <form id="commercial-form" action="{{ route('tool-documents.store', $kind) }}" method="post" class="card">
        @csrf
        @if($special)
            <input type="hidden" name="tool_page" value="{{ $tool }}">
            @include('tools.business-options')
        @endif
        @if($value('draft_id'))<input type="hidden" name="draft_id" value="{{ $value('draft_id') }}">@endif
        <section>
            <div class="doc-grid doc-dates">
                <label>{{ in_array($tool, ['quote-to-invoice', 'deposit-invoice'], true) ? 'Référence du devis ou contrat' : 'Votre référence' }}
                    <input name="reference" value="{{ $value('reference') }}" maxlength="48" @required(in_array($tool, ['quote-to-invoice', 'deposit-invoice'], true)) placeholder="{{ in_array($tool, ['quote-to-invoice', 'deposit-invoice'], true) ? 'Ex. DEV-2026-012' : 'Facultatif' }}">
                </label>
                <label>Date d’émission
                    <input type="date" name="date" readonly value="{{ $value('date') }}" required>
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
        </section>

        <section>
            @if($special && $invoice)
                @include('commercial.electronic-preparation')
            @endif
            @include('commercial.identity', ['isInvoice' => $invoice, 'proEditor' => false])
        </section>
        <section>
            <h2>Votre client</h2>
            <div class="doc-grid doc-people">
                <label>Nom ou raison sociale
                    <input name="client_name" autocomplete="section-client organization" value="{{ $value('client_name') }}" maxlength="160" placeholder="Nom du client" required>
                </label>
                <label>Adresse complète
                    <input name="client_address" autocomplete="section-client street-address" value="{{ $value('client_address') }}" maxlength="255" placeholder="Rue, code postal, ville et pays" required>
                </label>
                <label data-business>SIREN ou SIRET du client<input name="client_registration_number" maxlength="64" placeholder="SIREN ou registre étranger" value="{{ $value('client_registration_number') }}"></label>
                <label data-business>N° de TVA du client<input name="client_vat_number" maxlength="64" value="{{ $value('client_vat_number') }}"></label>
                <label>E-mail du client (facultatif)<input name="client_email" type="email" autocomplete="section-client email" maxlength="254" value="{{ $value('client_email') }}"></label>
            </div>
        </section>
        <section>
            <h2>{{ match ($tool) {
                'work-quote' => 'Postes du chantier',
                'service-quote' => 'Prestations et tarifs',
                'deposit-invoice' => 'Détail du contrat avant acompte',
                default => 'Produits et prestations',
            } }}</h2>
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
            @if($terms)
                <div class="biz-presets" data-presets hidden>
                    @foreach($tool === 'work-quote' ? ['Main-d’œuvre (h)', 'Fournitures', 'Pose (m²)', 'Déplacement', 'Gestion des déchets'] : ['Forfait', 'Heure', 'Journée', 'Demi-journée'] as $preset)
                        <button type="button" class="secondary" data-line="{{ $preset }}">+ {{ $preset }}</button>
                    @endforeach
                </div>
            @endif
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
                    <label>Moyen de paiement
                        <select name="payment_method">
                            @foreach(['virement'=>'Virement', 'cheque'=>'Chèque', 'especes'=>'Espèces', 'carte'=>'Carte bancaire', 'other'=>'Autre'] as $code => $text)
                                <option value="{{ $code }}" @selected($value('payment_method') === $code)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Conditions de paiement<input name="payment_terms" maxlength="1000" required value="{{ $value('payment_terms') }}"></label>
                    <label>Escompte<input name="early_payment_discount" maxlength="255" required value="{{ $value('early_payment_discount') }}"></label>
                    <label id="penalty">Pénalités de retard annuelles
                        @include('commercial.penalty', ['percent' => $value('late_penalty_rate', 12)])
                    </label>
                </div>
            @endif
            <details @if($errorsList->any() || $terms) open @endif>
                <summary>{{ $invoice ? 'Bon de commande, livraison et notes' : 'Acompte, lieu, conditions et notes' }}</summary>
                <div class="doc-grid doc-terms">
                    @if($invoice)
                        <label>Bon de commande<input name="purchase_order_number" maxlength="100" value="{{ $value('purchase_order_number') }}"></label>
                        <label>Adresse de livraison si différente<input name="delivery_address" maxlength="255" value="{{ $value('delivery_address') }}"></label>
                    @else
                        <label>Acompte (%)<input type="number" name="deposit_percentage" min="0" max="100" step="0.01" value="{{ $value('deposit_percentage') }}"></label>
                        @unless($terms)<label>Lieu d’exécution<input name="execution_location" maxlength="255" value="{{ $value('execution_location') }}"></label>@endunless
                        <label>Conditions<textarea name="conditions" rows="3" maxlength="2000">{{ $value('conditions') }}</textarea></label>
                    @endif
                    <label>Notes et mentions complémentaires<textarea name="notes" rows="3" maxlength="2000">{{ $value('notes') }}</textarea></label>
                </div>
            </details>
        </section>

        @if($tool === 'quote-to-invoice')
            <section>
                <label class="biz-confirm">
                    <input type="checkbox" name="quote_confirmed" value="1" required @checked($value('quote_confirmed'))>
                    <span>Le client a accepté le devis. J’ai vérifié que cette facture ne reprend aucun montant déjà facturé.</span>
                </label>
            </section>
        @endif
        <section class="doc-bottom">
            <div class="doc-totals" aria-live="polite">
                <p>{{ $tool === 'deposit-invoice' ? 'Acompte HT' : 'Total HT' }} <output id="subtotal">—</output></p>
                <p>TVA <output id="tax-amount">—</output></p>
                <p>{{ $tool === 'deposit-invoice' ? 'Acompte TTC' : 'Total TTC' }} <output id="grand-total">—</output></p>
            </div>
            <div>
                <button class="primary" type="submit">{{ $tool === 'deposit-invoice' && ($free || $access) ? 'Créer ma facture d’acompte' : ($access ? ($invoice ? 'Créer ma facture' : 'Créer mon devis') : ($free ? ($invoice ? 'Créer ma facture gratuite' : 'Créer mon devis gratuit') : 'Voir l’aperçu')) }}</button>
                <small>{{ $free ? 'Vérifiez vos informations avant de créer le PDF.' : 'Vous pourrez corriger le document avant de le valider.' }}</small>
            </div>
        </section>
    </form>
    @include('commercial.live', ['isInvoice' => $invoice, 'proEditor' => false])
    </div>
    @unless($special)
        @include('tools.document-protection')
    @endunless
    <p class="doc-footnote">Vérifiez la numérotation, la TVA et les mentions propres à votre activité. Les données saisies sont enregistrées sous forme chiffrée sur Prokejem à la validation ou à la demande de connexion. Les documents sans compte sont conservés {{ \App\Models\ToolDocument::DAYS }} jours.</p>
    <a class="doc-switch" href="{{ route($invoice ? 'tools.create-quote' : 'tools.create-invoice') }}">{{ $invoice ? 'Créer un devis' : 'Créer une facture' }} →</a>
    @endunless
</div>
@if($tool === 'create-invoice' && !$privateDocument)
    <x-invoice-journey context="generator" />
@endif
@unless($privateDocument || ($access['readonly'] ?? false))
    @if($special)
        @include('tools.business-help')
    @else
        @include('tools.generator-guide')
    @endif
    @include('tools.business-links')
@endunless
@endsection
