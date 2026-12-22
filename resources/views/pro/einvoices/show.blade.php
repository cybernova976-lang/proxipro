@extends('pro.einvoices.layout')
@section('workspace')
@php
    $meta = $doc->metadata;
    $member = $doc->scope === 'member';
    $states = \App\Models\ElectronicDocument::STATES;
    $alert = in_array($doc->state, \App\Models\ElectronicDocument::ALERTS, true);
    $refresh = $connected && $doc->circuit !== 'consumer' && ($doc->remote_id || in_array($doc->state, ['pending','uncertain']));
@endphp
<div class="fx-head">
    <div>
        <div class="fx-kicker">{{ $doc->source() }} · {{ $doc->direction === 'in' ? 'Réception' : 'Émission' }}</div>
        <h1>{{ $meta['number'] }}</h1>
        <p>{{ $meta['counterparty'] }} @if(is_numeric($meta['total'])) · {{ number_format($meta['total'], 2, ',', ' ') }} {{ $meta['currency'] === 'EUR' ? '€' : $meta['currency'] }}@endif</p>
    </div>
    <strong @class(['fx-state','alerted' => $alert])>{{ $states[$doc->state] ?? $doc->state }}</strong>
</div>
@if(! $member && ! session('success'))
    <p class="fx-notice">{{ $doc->scope === 'demo' ? 'Simulation locale avec des données fictives. Aucun envoi externe.' : 'Compte de test SUPER PDP. Ces échanges ne produisent aucune déclaration fiscale réelle.' }}</p>
@endif
<div class="fx-grid">
    <div class="fx-stack">
        <section class="fx-card">
            <h2>{{ $doc->direction === 'in' ? 'Facture fournisseur' : 'Factur-X' }}</h2>
            <p>{{ $doc->direction === 'in' ? 'Vérifiez le document et son origine avant de répondre.' : 'Le PDF contient le fichier XML structuré au profil EN 16931.' }}</p>
            <div class="fx-actions">
                <a class="fx-btn" href="{{ route('pro.einvoices.download', [$doc,'original']) }}">Télécharger le {{ strtoupper($doc->format) }}</a>
                @if($doc->xml)<a class="fx-btn alt" href="{{ route('pro.einvoices.download', [$doc,'xml']) }}">Extraire le XML</a>@endif
            </div>
            <details>
                <summary>Vérifier l’original</summary>
                <small>Empreinte SHA-256</small><code>{{ $doc->digest }}</code>
                <small>Référence du dossier</small><code>{{ $doc->reference }}</code>
                @if($doc->remote_id)<small>Identifiant SUPER PDP · {{ $doc->remote_id }}</small>@endif
            </details>
        </section>
        <section class="fx-card fx-tint">
            <h2>{{ \App\Services\EInvoicing\Routing::LABELS[$doc->circuit] ?? 'Traitement fournisseur' }}</h2>
            @if($member)
                @if($doc->state === 'prepared')<p>{{ $meta['route']['advice'] }}</p>@endif
                <small>Client · {{ \App\Support\CommercialIdentity::TERRITORIES[$meta['route']['destination']] }}<br>Opération · {{ \App\Support\CommercialIdentity::TERRITORIES[$meta['route']['operation']] }}</small>
                @if($doc->pro_invoice_id)<a href="{{ route('pro.invoices.show', $doc->pro_invoice_id) }}">Consulter la facture et ses règlements →</a>@endif
            @elseif($alert)
                <p>{{ $doc->state === 'uncertain' ? 'Vérifiez la référence sur le compte de test. Le renvoi automatique est bloqué.' : 'Examinez le motif dans le journal. Conservez l’original et corrigez la situation avant un nouvel envoi.' }}</p>
            @elseif($actions)
                <p>{{ $doc->direction === 'in' ? 'La réponse sera consignée dans le journal de test.' : 'Choisissez une étape pour suivre son résultat dans le journal.' }}</p>
            @else
                <p>Consultez le détail des étapes dans le journal.</p>
            @endif
            @if(!empty($meta['address']))
                <small>{{ $member ? 'Adresse sur le document' : 'Adresse de test' }}</small>
                <code>{{ $meta['address'] }}</code>
            @endif
            @if($member && $doc->circuit === 'invoice')
                @include('pro.einvoices.delivery')
            @endif
            @unless($readonly)
                <div class="fx-actions">
                    @foreach($actions as $action => $label)
                        <form method="post" action="{{ route('pro.einvoices.act', $doc) }}">@csrf
                            <input type="hidden" name="action" value="{{ $action }}">
                            @if($action === 'refuse')
                                <label>Motif de refus
                                    <select name="reason" required><option value="">Choisir un motif</option>
                                        @foreach(\App\Services\EInvoicing\Exchange::REASONS as $key => $reason)<option value="{{ $key }}">{{ $reason }}</option>@endforeach
                                    </select>
                                </label>
                            @endif
                            <button @class(['fx-btn','alt' => ! $loop->first])>{{ $label }}</button>
                        </form>
                    @endforeach
                    @if($refresh)
                        <form method="post" action="{{ route('pro.einvoices.act', $doc) }}">@csrf
                            <button class="fx-btn alt" name="action" value="refresh">Actualiser depuis SUPER PDP</button>
                        </form>
                    @endif
                </div>
            @endunless
        </section>
        @if($reporting)
            <section class="fx-card">
                <h2>Préparation du e-reporting</h2>
                <p>{{ $doc->circuit === 'consumer' ? 'La vente est ventilée par taux de TVA sans les coordonnées du client.' : 'Les données du règlement reprennent les montants encaissés par taux de TVA.' }}
                @if(! $member) Les données de règlement sont fictives. @endif</p>
                <a href="{{ route('pro.einvoices.download', [$doc,'reporting']) }}">Télécharger les données JSON →</a>
            </section>
        @elseif($member && ($meta['route']['collection'] || $doc->circuit === 'consumer'))
            <p>Les données d’encaissement sont disponibles après règlement pour les prestations simples avec TVA. Vérifiez séparément les avoirs, acomptes, franchises et opérations mixtes.</p>
        @endif
    </div>
    <section class="fx-card">
        <h2>Journal du dossier</h2>
        <p>Du plus récent au plus ancien</p>
        <ol class="fx-history">
            @foreach($events as $event)
                @php($proof = $event->proof)
                <li>
                    <strong>{{ $states[$event->code] ?? $event->code }}</strong>
                    <small>{{ $event->created_at->timezone('Europe/Paris')->format('d/m/Y · H:i:s') }} (Paris)</small>
                    @if(isset($proof['number']))<small>{{ $proof['number'] }} · {{ \App\Support\Money::eur($proof['amount']) }}</small>@endif
                    @if(isset($proof['file']))<small>{{ ['journal'=>'Journal', 'xml'=>'Fichier XML', 'reporting'=>'Données de déclaration', 'original'=>'Original'][$proof['file']] ?? '' }}</small>@endif
                    @if(isset($proof['status_text']) && is_string($proof['status_text']))<small>{{ $proof['status_text'] }}</small>@endif
                    @if($reason = data_get($proof, 'payload.0.reason') ?? data_get($proof, 'details.0.reason'))
                        <small>{{ \App\Services\EInvoicing\Exchange::REASONS[$reason] ?? $reason }}</small>
                    @endif
                    @if(isset($proof['validation']))<small>Contrôle SUPER PDP réussi</small>@endif
                </li>
            @endforeach
        </ol>
        {{ $events->links() }}
        <a href="{{ route('pro.einvoices.download', [$doc,'journal']) }}">Exporter le journal JSON →</a>
    </section>
</div>
<a href="{{ route('pro.einvoices.index', ['tab' => $member ? 'archive' : ($doc->direction === 'in' ? 'inbox' : 'demo')]) }}">← Retour aux dossiers</a>
@endsection
