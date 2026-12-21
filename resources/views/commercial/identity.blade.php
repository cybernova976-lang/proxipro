@php
    $identity = \App\Support\CommercialIdentity::class;
    $values = $proEditor ? (($source?->seller_snapshot['commercial'] ?? []) + $editorDefaults) : $data;
    if ($proEditor && $isInvoice && $source instanceof \App\Models\ProQuote) {
        unset($values['previous_number']);
    }
    $get = fn ($key, $fallback = '') => $proEditor ? old($key, $values[$key] ?? $fallback) : ($values[$key] ?? $fallback);
    $lastIssued = auth()->check() ? \App\Support\ProDocumentNumber::last(auth()->id(), $isInvoice ? 'invoice' : 'quote') : 0;
@endphp
<div class="ce-identity" data-commercial-identity data-invoice="{{ (int) $isInvoice }}"
    data-penalty="{{ $identity::penaltyFloor() }}" data-today="{{ today()->toDateString() }}" data-companies="{{ implode(',', $identity::COMPANIES) }}">
    @if($proEditor && !$source && \App\Services\DocumentAccess::for(auth()->user())['state'] === 'available')
        <p class="alert alert-info">En enregistrant ce document, vous démarrez vos 7 jours gratuits sans carte bancaire. Sans abonnement, vos documents passeront ensuite en lecture seule.</p>
    @endif
    @if($isInvoice && $proEditor)
        @include('commercial.electronic-preparation')
    @endif
    <div class="ce-title">
        <span>01</span> Votre entreprise
        @auth
            @php($suggestion = $identity::lastSeller(auth()->user()))
            @if($suggestion)
                <button type="button" class="ce-reuse" data-seller="{{ json_encode($suggestion, JSON_THROW_ON_ERROR) }}" hidden>Reprendre mes coordonnées</button>
            @endif
        @endauth
    </div>
    <div class="ce-grid">
        <label>SIRET
            <span class="ce-lookup"><input name="siret" inputmode="numeric" pattern="[0-9]{14}" maxlength="14" placeholder="14 chiffres" value="{{ $get('siret') }}" required>
                <button type="button" data-lookup="{{ url('/outils/documents/entreprise') }}" title="Consulter l’annuaire public des entreprises avec ce SIRET" hidden>Rechercher</button>
            </span>
            <small data-siren>Le SIREN sera déduit du SIRET.</small>
        </label>
        <label>Forme juridique
            <select name="legal_form" required>
                <option value="">Choisir mon statut</option>
                @foreach($identity::FORMS as $code => $name)
                    <option value="{{ $code }}" @selected($get('legal_form') === $code)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <div class="ce-found ce-wide" data-found role="status" hidden></div>
        <label data-for="capital">Capital social (€)<input type="number" step="0.01" min="0.01" max="999999999999" name="capital" value="{{ $get('capital') }}"></label>
        <label>Ville du RCS <small data-rcs>si immatriculé</small><input name="register_city" maxlength="100" value="{{ $get('register_city') }}" placeholder="Ville du greffe"></label>
        <label data-for="legal_detail">Forme à préciser<input name="legal_detail" maxlength="70" value="{{ $get('legal_detail') }}"></label>
        <label>Nom complet ou raison sociale
            <input name="seller_name" autocomplete="section-seller organization" value="{{ $get('seller_name') }}" maxlength="160" placeholder="Votre entreprise ou votre nom" required>
        </label>
        <label>Adresse complète du siège ou de l’entreprise
            <input name="seller_address" autocomplete="section-seller street-address" value="{{ $get('seller_address') }}" maxlength="400" placeholder="Rue, code postal, ville et pays" required>
        </label>
    </div>
    <details>
        <summary>Coordonnées et adresses de facturation distinctes</summary>
        <div class="ce-grid">
            <label>E-mail<input type="email" name="seller_email" autocomplete="section-seller email" maxlength="254" value="{{ $get('seller_email') }}"></label>
            <label>Téléphone<input type="tel" name="seller_phone" maxlength="30" value="{{ $get('seller_phone') }}"></label>
            <label>Votre adresse de facturation<input name="seller_billing_address" maxlength="400" value="{{ $get('seller_billing_address') }}" placeholder="Si différente"></label>
            <label>Adresse de facturation du client<input name="client_billing_address" maxlength="400" value="{{ $get('client_billing_address') }}" placeholder="Si différente"></label>
        </div>
    </details>
    <div class="ce-title"><span>02</span> TVA et numérotation</div>
    <div class="ce-grid">
        <label>Territoire de l’opération
            <select name="territory" required>
                @foreach($identity::TERRITORIES as $key => $name)
                    <option value="{{ $key }}" data-rate="{{ $identity::RATES[$key] }}" @selected($get('territory') === $key)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <label>Régime applicable
            <select name="vat_regime" required>
                <option value="" @selected(!$get('vat_regime'))>Choisir mon régime</option>
                @foreach($identity::REGIMES as $key => $name)
                    @continue(($tool ?? null) === 'no-vat-invoice' && $key === 'standard')
                    <option value="{{ $key }}" data-reason="{{ $identity::REASONS[$key] ?? '' }}" @selected($get('vat_regime') === $key)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <label>N° de TVA de l’émetteur<input name="tva_number" maxlength="40" value="{{ $get('tva_number') }}" placeholder="Selon le régime"></label>
        @if(!$proEditor || !$isInvoice)
            <label>Type de client
                <select name="client_type">
                    <option value="individual">Particulier</option>
                    <option value="business" @selected($get('client_type') === 'business')>Professionnel</option>
                </select>
            </label>
        @endif
        <label class="ce-check" data-for="foreign_register"><input type="checkbox" name="foreign_register" value="1" @checked($get('foreign_register'))> Registre étranger pour le client professionnel</label>
        <div class="ce-wide" data-client-search hidden>
            <button type="button" class="ce-reuse" data-client-lookup>Rechercher le client dans l’annuaire</button>
            <small>À partir du SIREN, du SIRET ou du nom d’entreprise saisi dans la partie client.</small>
            <div class="ce-found" data-client-results role="status" hidden></div>
        </div>
        <label class="ce-check" data-for="vat_debits"><input type="checkbox" name="vat_debits" value="1" @checked($get('vat_debits'))> Option pour le paiement de la taxe d’après les débits</label>
        <small class="ce-wide" data-tax-hint></small>
        @unless($isInvoice)
            <label id="exemption" class="ce-wide">Mention d’exonération pour les lignes à 0 %<input name="vat_exemption_reason" maxlength="255" value="{{ $get('vat_exemption_reason') }}"></label>
        @endunless
    </div>
    <details>
        <summary>Numérotation automatique @if(!$lastIssued) · Reprendre ma série @endif</summary>
        @if($lastIssued)
            <small>Dernier compteur de l’année au moment de l’ouverture du formulaire : {{ $lastIssued }}. Le prochain numéro sera attribué à l’émission.</small>
        @else
            <label>Dernier numéro déjà émis cette année
                <input type="number" name="previous_number" min="0" max="99999999" placeholder="0" value="{{ $get('previous_number') }}">
            </label>
            <small>Exemple avec 42, la première émission portera le numéro 0043. Ce réglage initialise uniquement une nouvelle série.</small>
        @endif
        @guest<small>Sans compte, le PDF gratuit a une série invité distincte. Connectez-vous avant la création pour utiliser la série de votre espace pro.</small>@endguest
    </details>
</div>
