@extends('pro.einvoices.layout')
@section('workspace')
@php($territories = \App\Support\CommercialIdentity::TERRITORIES)
<div class="fx-head">
    <div><h1>Préparer le Factur-X</h1><p>{{ $invoice->invoice_number }} · {{ $invoice->client_company ?: $invoice->client_name }} · {{ \App\Support\Money::eur($invoice->total) }}</p></div>
    <a class="fx-btn alt" href="{{ route('pro.invoices.show', $invoice) }}">Voir la facture</a>
</div>
<div class="fx-grid">
    <section class="fx-card">
        <div class="fx-kicker">01 · Diagnostic</div>
        <h2>Vérifiez les territoires</h2>
        <a href="{{ route('pro.einvoices.orientation') }}" target="_blank" rel="noopener">Comprendre les circuits selon le territoire ↗</a>
        <p>Émetteur · {{ $territories[$route['origin']] ?? 'Territoire à préciser' }}<br>{{ $invoice->client_type === 'business' ? 'Client professionnel' : 'Particulier' }}</p>
        <form class="fx-stack" method="get" action="{{ route('pro.einvoices.prepare', $invoice) }}">
            <label>Territoire du client
            <select name="destination" required>
                <option value="">Sélectionnez le territoire</option>
                @foreach($territories as $key => $label)<option value="{{ $key }}" @selected($key === $destination)>{{ $label }}</option>@endforeach
            </select></label>
            <label>Lieu d’imposition de l’opération
            <select name="operation" required>
                @foreach($territories as $key => $label)<option value="{{ $key }}" @selected($key === $route['operation'])>{{ $label }}</option>@endforeach
            </select></label>
            @if($invoice->client_type === 'business')
                <label class="fx-check"><input type="checkbox" name="public" value="1" @checked($public)> Il s’agit d’un acheteur public</label>
            @endif
            <button class="fx-btn">Vérifier le circuit</button>
        </form>
    </section>
    <section class="fx-card fx-tint">
        <div class="fx-kicker">02 · Préparation</div>
        @if(! $destination)
            <h2>Un PDF lisible avec ses données intégrées</h2>
            <p>Indiquez le territoire pour connaître le circuit proposé. La facture d’origine conserve son numéro et ses montants.</p>
        @else
            <h2>{{ \App\Services\EInvoicing\Routing::LABELS[$route['route']] }}</h2>
            <p>Client · {{ $territories[$destination] }}<br>Opération · {{ $territories[$route['operation']] ?? 'À préciser' }}</p>
            <p>{{ $route['advice'] }}</p>
            @if($route['collection'])<p>Le règlement de cette prestation peut aussi nécessiter une déclaration d’encaissement.</p>@endif
        @endif
        @foreach(\App\Services\EInvoicing\Routing::pointsToCheck($invoice) as $note)
            <p class="fx-notice">{{ $note }}</p>
        @endforeach
        @if(count($rates)>1)
            <h2 class="mt-3">Répartition par taux de TVA</h2>
            @foreach($rates as $rate)
                <p><b>{{ str_replace('.',',',$rate['rate']) }} %</b> · {{ \App\Support\Money::eur($rate['base']) }} HT · {{ \App\Support\Money::eur($rate['tax']) }} de TVA</p>
            @endforeach
        @endif
        @if($problem)
            <p class="fx-notice">{{ $problem }}</p>
        @elseif($destination && ! $readonly && (in_array($route['route'], ['invoice', 'consumer', 'outside']) || \App\Services\EInvoicing\Routing::foreignSale($invoice,$route)))
            @if($route['route'] === 'invoice' && ! $sending)
                <p class="fx-notice">Vous pouvez créer le fichier sans l’envoyer. Le dépôt électronique reste fermé pour votre compte.
                    <a href="{{ route('pro.einvoices.partner.index') }}">Voir ma prochaine étape →</a></p>
            @endif
            @if($route['route'] === 'invoice' && $sending)
                <form class="fx-stack" method="post" action="{{ route('pro.einvoices.partner.directory', $invoice) }}">@csrf
                    <input type="hidden" name="destination" value="{{ $destination }}">
                    <input type="hidden" name="operation" value="{{ $route['operation'] }}">
                    <button class="fx-btn">{{ $entries === null ? 'Rechercher dans l’annuaire' : 'Actualiser l’annuaire' }}</button>
                </form>
                <small>Recherche avec le SIREN du client, sans transmettre le fichier.</small>
                @if($entries === [])<p class="fx-notice">Aucune adresse active trouvée. Vérifiez le SIREN avec votre client. Vous pouvez conserver une copie locale.</p>@endif
            @endif
            <form class="fx-stack" method="post" action="{{ route('pro.einvoices.generate', $invoice) }}">@csrf
                @if($destination === 'other')
                    <label>Pays d’établissement du client<select name="country" required>
                        <option value="">Choisir le pays</option>
                        @foreach(\App\Services\EInvoicing\Routing::FOREIGN as $code=>$name)<option value="{{ $code }}">{{ $name }}</option>@endforeach
                    </select></label>
                    <label class="fx-check"><input type="checkbox" name="tax_confirm" required> J’ai vérifié que cette vente est imposable en France avec TVA française et relève du e-reporting.</label>
                    <small>Si le pays manque ou en cas d’autoliquidation, faites valider le traitement avant toute déclaration.</small>
                @endif
                <input type="hidden" name="destination" value="{{ $destination }}">
                <input type="hidden" name="operation" value="{{ $route['operation'] }}">
                @if($route['route'] === 'invoice')
                    @if($sending && $entries)
                        @include('pro.einvoices.addresses', ['options' => $entries])
                    @else
                        <label>Adresse de facturation électronique
                            <input name="address" maxlength="94" required value="0225:{{ \App\Services\EInvoicing\Cii::siren($invoice->client_registration_number) }}" aria-describedby="fx-address-help">
                        </label>
                        <small id="fx-address-help">Proposition d’après le SIREN, à confirmer avec votre client. Cette saisie seule ne permet aucun envoi.</small>
                    @endif
                @endif
                <p>Vérifiez ces informations avant de figer la copie. Aucun envoi externe.</p>
                <button class="fx-btn">Créer le Factur-X</button>
            </form>
        @endif
    </section>
</div>
@endsection
