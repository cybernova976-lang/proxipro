@php
    // Identité de l'émetteur dans l'en-tête d'un PDF : logo (Premium), nom, puis
    // les coordonnées telles qu'elles ont été figées à l'émission. Rien n'est
    // ajouté : une information absente n'est pas affichée.
    // Paramètres : $pkSeller (identité), $pkLogoOwner (membre dont on lit le logo).
    $pkSellerName = $pkSeller['company_name'] ?? $pkSeller['name'] ?? '';
    $pkSellerLines = [];
    if (! empty($pkSeller['name']) && $pkSeller['name'] !== $pkSellerName) {
        $pkSellerLines[] = $pkSeller['name'];
    }
    $identity = $pkSeller['commercial'] ?? [];
    if ($identity) {
        $form = $identity['legal_form'];
        if (in_array($form, ['micro', 'EI'], true)) {
            $pkSellerName .= ' EI';
        } else {
            $legal = match ($form) {
                'other' => $identity['legal_detail'],
                'association' => 'Association',
                default => $form,
            };
            if (in_array($form, \App\Support\CommercialIdentity::COMPANIES, true)) {
                $legal .= ' au capital de '.\App\Support\Money::eur($identity['capital']);
            }
            $pkSellerLines[] = $legal;
        }
        $pkSellerLines[] = 'SIREN : '.substr($pkSeller['siret'], 0, 9)
            .(! empty($identity['register_city']) ? ' · RCS '.$identity['register_city'] : '');
        if (! empty($identity['seller_billing_address'])) {
            $pkSellerLines[] = 'Facturation : '.$identity['seller_billing_address'];
        }
        if (! empty($identity['reference'])) {
            $pkSellerLines[] = 'Réf. : '.$identity['reference'];
        }
    }
    if (! empty($pkSeller['address'])) {
        $pkSellerLines[] = $pkSeller['address'];
    }
    if (! empty($pkSeller['postal_code']) || ! empty($pkSeller['city'])) {
        $pkSellerLines[] = trim(($pkSeller['postal_code'] ?? '').' '.($pkSeller['city'] ?? ''))
            .(! empty($pkSeller['country']) ? ', '.$pkSeller['country'] : '');
    }
    // Téléphone et e-mail sur une ligne, immatriculation et TVA sur une autre.
    $pkContact = array_filter([
        ! empty($pkSeller['phone']) ? 'Tél : '.$pkSeller['phone'] : null,
        ! empty($pkSeller['email']) ? $pkSeller['email'] : null,
    ]);
    if ($pkContact !== []) {
        $pkSellerLines[] = implode(' · ', $pkContact);
    }
    $pkRegistration = array_filter([
        ! empty($pkSeller['siret']) ? 'SIRET : '.$pkSeller['siret'] : null,
        ! empty($pkSeller['tva_number']) ? 'TVA : '.$pkSeller['tva_number'] : null,
    ]);
    if ($pkRegistration !== []) {
        $pkSellerLines[] = implode(' · ', $pkRegistration);
    }
    if (!empty($identity['vat_debits'])) {
        $pkSellerLines[] = 'Option pour le paiement de la taxe d’après les débits';
    }
    if (isset($quote) && !isset($invoice) && !empty($identity['vat_exemption_reason'])
        && \App\Support\DocumentTotals::hasZeroRate($quote->items, (float) $quote->tax_rate)) {
        $pkSellerLines[] = $identity['vat_exemption_reason'];
    }
    $pkDocumentLogo = \App\Support\DocumentLogo::dataUri($pkLogoOwner);
@endphp
@if($pkDocumentLogo)
<img class="pk-logo" src="{{ $pkDocumentLogo }}" alt=""><br>
@endif
<div class="pk-seller-name {{ $pkDocumentLogo ? 'pk-seller-name-with-logo' : '' }}">{{ $pkSellerName }}</div>
<div class="pk-seller-info">
    @foreach($pkSellerLines as $pkSellerLine)
    {{ $pkSellerLine }} @if(! $loop->last)<br>@endif
    @endforeach
</div>
