@extends('pro.einvoices.layout')
@section('workspace')
<div class="fx-head">
    <div><h1>Quel circuit choisir ?</h1><p>Comparez les situations sans créer de facture ni modifier votre profil.</p></div>
    <a class="fx-btn alt" href="{{ route('pro.einvoices.simulator') }}">Essayer une facture fictive</a>
</div>
@php
    $base = ['origin'=>'france', 'client'=>'business', 'destination'=>'france', 'type'=>'services', 'operation'=>'france', 'regime'=>'standard'];
    $examples = [
        'Conseil entre entreprises à Lyon' => [],
        'Vente à un particulier à La Réunion' => ['origin'=>'reunion', 'destination'=>'reunion', 'client'=>'individual', 'type'=>'goods', 'operation'=>'reunion'],
        'Livraison de matériel en Belgique' => ['destination'=>'BE', 'type'=>'goods', 'regime'=>'eu'],
        'Service local à Mayotte' => ['origin'=>'mayotte', 'destination'=>'mayotte', 'operation'=>'mayotte', 'regime'=>'local'],
    ];
@endphp
<div class="fx-grid">
    <section class="fx-card">
        <div class="fx-kicker">01 · Votre situation</div>
        <h2>Décrivez la vente</h2>
        <form class="fx-stack" method="get" action="{{ route('pro.einvoices.orientation') }}#orientation">
            @foreach($fields as $key => [$title, $options])
                <label>{{ $title }}
                    <select name="{{ $key }}" required>
                        @if(!in_array($key,['operation','regime']))<option value="">Choisir</option>@endif
                        @foreach($options as $value => $label)
                            <option value="{{ $value }}" @selected(($choices[$key] ?? null) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            @endforeach
            <button type="submit" class="fx-btn">Voir mon orientation</button>
        </form>
    </section>
    <div class="fx-stack">
        @if($result)
            <section id="orientation" class="fx-card fx-tint" tabindex="-1">
                <div class="fx-kicker">02 · Orientation indicative</div>
                <h2>{{ $result['title'] }}</h2>
                <p><strong>{{ $fields['origin'][1][$choices['origin']] }} → {{ $fields['destination'][1][$choices['destination']] }}</strong></p>
                <p>{{ $result['explanation'] }}</p>
                <ul class="mt-3 ps-3">
                    @foreach($result['notes'] as $point)<li class="mb-2">{{ $point }}</li>@endforeach
                </ul>
                @if($result['europe'] && $choices['client']==='business')
                    <a href="https://europa.eu/youreurope/business/finance-and-tax/vat/check-vat-number-vies/index_fr.htm" target="_blank" rel="noopener noreferrer">Contrôler la TVA dans VIES ↗</a>
                @endif
                <p>Aucun taux ni envoi automatique. Confirmez les cas particuliers avec votre comptable.</p>
            </section>
        @endif
        <section class="fx-card">
            <h2>Partir d’un exemple</h2>
            <p>Choisissez un exemple pour remplir les six réponses. Modifiez ensuite un critère pour comparer.</p>
            <div class="fx-stack mt-3">
                @foreach($examples as $label => $scenario)
                    <a class="fx-btn alt" href="{{ route('pro.einvoices.orientation', $scenario + $base) }}#orientation">{{ $label }}</a>
                @endforeach
            </div>
        </section>
        <section class="fx-card">
            <h2>Sources officielles</h2>
            <a href="https://www.impots.gouv.fr/professionnel/je-decouvre-la-facturation-electronique" target="_blank" rel="noopener noreferrer">Le guide de la DGFiP ↗</a><br>
            <a href="https://www.impots.gouv.fr/sites/default/files/media/1_metier/2_professionnel/EV/2_gestion/290_facturation_electronique/faq_drom.pdf" target="_blank" rel="noopener noreferrer">Cas de l’outre-mer · PDF ↗</a>
        </section>
    </div>
</div>
@endsection
