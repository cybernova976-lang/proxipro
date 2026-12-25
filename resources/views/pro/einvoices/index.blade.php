@extends('pro.einvoices.layout')
@section('workspace')
@php
    $tabs = ['prepare' => 'À préparer', 'archive' => 'Mes Factur-X', 'inbox' => 'Fournisseurs', 'demo' => 'Essais', 'alerts' => 'À vérifier'];
    if ($tab !== 'demo' && ! $sandbox && ! $counts['demo']) {
        unset($tabs['demo']);
    }
    $canCollect = $receiving && in_array('active', $partner->addresses ?? [], true);
    $hints = [
        'prepare' => 'Choisissez une facture émise pour vérifier son circuit et préparer son PDF avec les données XML intégrées.',
        'archive' => 'Retrouvez chaque original généré, son fichier XML et le journal des opérations.',
        'inbox' => 'Retrouvez ici les originaux reçus pour votre entreprise.',
        'demo' => 'Essayez le dépôt et la déclaration d’une vente sans toucher à votre comptabilité.',
        'alerts' => 'Ouvrez le dossier concerné pour examiner le retour et la prochaine action.',
    ];
@endphp
<div class="fx-head">
    <div><h1>Facturation électronique</h1><p>Préparez vos Factur-X et suivez chaque dossier.</p></div>
    <div class="fx-actions">
        <a class="fx-btn alt" href="{{ route('pro.einvoices.orientation') }}">Quel circuit choisir ?</a>
        @if($tab !== 'demo' && ! $readonly)<a class="fx-btn" href="{{ route('pro.invoices.create') }}">Créer une facture <span aria-hidden="true">→</span></a>@endif
    </div>
</div>
@if($tab !== 'demo')
    <div class="fx-company">
        <span class="fx-company-icon" aria-hidden="true"><svg width="25" height="25" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21V4a1 1 0 0 1 1-1h11v18M15 9h6v12M1 21h22M7 7h1m3 0h.5M7 11h1m3 0h.5M7 21v-6h4v6"/></svg></span>
        <div>
            <strong>{{ $checkedOnly ? $partner->company_name : 'Mon entreprise et SUPER PDP' }}</strong>
            <small>
                @if($readonly)Consultez vos documents et leur historique.
                @elseif($ready)
                    Envoi {{ $sending ? 'disponible' : 'fermé' }} · Réception {{ $canCollect ? 'disponible' : ($receiving ? 'à vérifier · adresse inactive ou inconnue' : 'fermée') }}
                @elseif($checkedOnly)Entreprise vérifiée · vérification seule
                @elseif($partner)Vérifications à compléter
                @else Renseignez votre SIRET puis vérifiez votre identité pour demander l’activation.
                @endif
            </small>
            @if($ready && ! $readonly)
                <small>
                    @if($partner->failures)La relève s’est interrompue. Vérifiez la connexion avant de reprendre.
                    @elseif($counts['alerts'])<a href="{{ route('pro.einvoices.index', ['tab'=>'alerts']) }}">Consulter les retours à vérifier →</a>
                    @elseif($sending && $counts['prepare'])<a href="{{ route('pro.einvoices.index') }}#dossiers">Choisir une facture à préparer →</a>
                    @elseif($canCollect)<a href="{{ route('pro.einvoices.index', ['tab'=>'inbox']) }}#reception">Relever mes factures fournisseurs →</a>
                    @elseif($sending)Créez une facture ou reprenez un dossier dans « Mes Factur-X ».
                    @else Vérifiez votre adresse de réception chez SUPER PDP.
                    @endif
                </small>
            @endif
        </div>
        <a class="fx-btn alt" href="{{ route('pro.einvoices.partner.index') }}">{{ $checkedOnly && ! $ready ? 'Voir mes autorisations' : ($partner ? 'Gérer ma connexion' : 'Préparer mon entreprise') }} →</a>
    </div>
@endif
@if($tab !== 'demo')
    @include('pro.einvoices.volume')
@endif
<nav id="dossiers" aria-label="Dossiers de facturation" class="fx-tabs">
    @foreach($tabs as $name => $label)
        <a href="{{ route('pro.einvoices.index', ['tab' => $name]) }}" @if($tab === $name) aria-current="page" @endif>
            <span>{{ $label }}</span><strong>{{ $counts[$name] }}</strong>
        </a>
    @endforeach
</nav>
@if(in_array($tab, ['prepare','inbox','archive'], true))
    <div class="fx-actions mb-3">
        <a class="fx-btn {{ $tab==='inbox' ? '' : 'alt' }}" href="{{ route('pro.einvoices.purchases') }}">Dépenses et échéances →</a>
        <a class="fx-btn alt" href="{{ route('pro.einvoices.archives') }}">Mes archives professionnelles</a>
    </div>
@endif
@if($tab === 'inbox')
    @include('pro.einvoices.sync')
@endif
@if($tab === 'demo')
    <section class="fx-card">
        <div class="fx-kicker">Exercice guidé · Deux entreprises fictives</div>
        <h2>De la première facture au règlement</h2>
        <p>Jouez le fournisseur puis le client. Essayez un refus, préparez un avoir et suivez le paiement sans créer de pièce comptable.</p>
        <a class="fx-btn" href="{{ route('pro.einvoices.simulator') }}">Ouvrir le simulateur →</a>
    </section>
    <section class="fx-card fx-tint">
        <div class="fx-kicker">{{ $sandbox ? 'Bac à sable SUPER PDP' : 'Simulation locale' }}</div>
        <h2>Tester le parcours</h2>
        @if($sandbox && config('einvoicing.sandbox.buyer_company_id'))
            <p>Les deux entreprises sont fictives. Vos factures et vos clients restent dans Prokejem.</p>
        @else
            <p>{{ $sandbox ? 'Seuls les exemples fictifs peuvent être transmis au compte de test configuré.' : 'Aucune donnée ne quitte Prokejem. Les documents fictifs sont séparés de votre chiffre d’affaires.' }}</p>
        @endif
        @unless($readonly)
            <div class="fx-actions">
            @if($tab === 'demo')
                @if($sandbox)
                    <form method="post" action="{{ route('pro.einvoices.directory') }}">@csrf
                        <button class="fx-btn alt">{{ config('einvoicing.sandbox.buyer_company_id') ? 'Vérifier le destinataire de test' : 'Consulter l’annuaire de test' }}</button>
                    </form>
                @endif
                @if(! $sandbox || $addresses)
                    <form method="post" action="{{ route('pro.einvoices.sample') }}">@csrf
                        @if($sandbox)
                            <label>Adresse de test<select required name="address">
                                @if(count($addresses) > 1)<option value="">Choisir une adresse</option>@endif
                                @foreach($addresses as $address)<option>{{ $address }}</option>@endforeach
                            </select></label>
                        @endif
                        <button class="fx-btn" name="scenario" value="sale">Facture entre entreprises</button>
                    </form>
                @endif
                <form method="post" action="{{ route('pro.einvoices.sample') }}">@csrf
                    <button class="fx-btn alt" name="scenario" value="consumer">Vente à un particulier</button>
                </form>
            @endif
            @if($sandbox)
                <form method="post" action="{{ route('pro.einvoices.receive') }}">@csrf
                    <button class="fx-btn alt">Relever les factures de test</button>
                </form>
            @else
                <form method="post" action="{{ route('pro.einvoices.sample') }}">@csrf
                    <button class="fx-btn alt" name="scenario" value="supplier">Recevoir une facture fictive</button>
                </form>
            @endif
            </div>
        @endunless
    </section>
@endif
<section class="fx-card">
    <h2>{{ $tabs[$tab] }}</h2>
    <p>{{ $hints[$tab] }}</p>
    @if($tab === 'inbox')
        @php $hasReception = !$readonly && $checkedOnly && in_array('active', $partner->addresses ?? [], true) && \App\Services\EInvoicing\PartnerGrants::allows(auth()->user(), $partner, 'receive'); @endphp
        <p><strong>{{ $hasReception ? (\App\Services\EInvoicing\RecurringExchange::polling(auth()->user(), $partner) ? 'Relève automatique activée' : 'Réception manuelle') : 'Réception automatique fermée' }}</strong>
            · {{ $checkedOnly && in_array('active', $partner->addresses ?? [], true) ? 'Adresse active chez SUPER PDP' : 'Adresse de réception à vérifier' }}
            <a href="{{ route('pro.einvoices.partner.index') }}">Vérifier ma connexion →</a>
        </p>
        <form class="fx-actions mb-3" method="get" action="{{ route('pro.einvoices.index') }}">
            <input type="hidden" name="tab" value="inbox">
            <input type="hidden" name="folder" value="{{ $box['folder'] }}">
            <input class="form-control w-auto mw-100" type="search" aria-label="Fournisseur ou numéro de facture" placeholder="Fournisseur ou numéro" name="q" maxlength="80" value="{{ $box['q'] }}">
            <button class="fx-btn alt">Rechercher</button>
            @if($box['q'] !== '')<a href="{{ route('pro.einvoices.index',['tab'=>'inbox']) }}">Effacer la recherche</a>@endif
        </form>
        <nav class="fx-actions mb-3" aria-label="Suivi des fournisseurs">
            @foreach(\App\Services\EInvoicing\SupplierBox::FOLDERS as $key => $title)
                <a class="fx-btn {{ $box['folder'] === $key ? '' : 'alt' }}" @if($box['folder'] === $key) aria-current="page" @endif
                   href="{{ route('pro.einvoices.index',['tab'=>'inbox','folder'=>$key,'q'=>$box['q']]) }}">{{ $title }} · {{ $box['counts'][$key] }}</a>
            @endforeach
        </nav>
        <small>Une facture peut apparaître dans plusieurs listes. Les retards font partie des montants à payer.</small>
    @endif
    @forelse($items as $item)
        @php
            $new = $tab === 'prepare';
            $meta = $new ? [] : $item->metadata;
            $name = $new ? ($item->client_company ?: $item->client_name) : $meta['counterparty'];
            $number = $new ? $item->invoice_number : $meta['number'];
            $amount = $new ? $item->total : $meta['total'];
            $currency = $new ? $item->currency : $meta['currency'];
        @endphp
        <a class="fx-row" href="{{ route($new ? 'pro.einvoices.prepare' : 'pro.einvoices.show', $item->id) }}">
            <span class="fx-file" aria-hidden="true"><svg width="23" height="25" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M5 2h9l5 5v15H5zM14 2v6h5M8 12h8M8 16h6"/></svg></span>
            <span><strong>{{ $name }}</strong><small>{{ $number }} · {{ ($new ? $item->finalized_at : $item->created_at)->format('d/m/Y') }}</small></span>
            <span>
                @if($new)
                    <small>{{ \App\Support\CommercialIdentity::TERRITORIES[$item->seller_snapshot['commercial']['territory'] ?? ''] ?? 'Territoire à préciser' }}</small>
                @else
                    <small>{{ $item->source() }}</small>
                    @if(isset($box['rows'][$item->id]))
                        @php $expense = $box['rows'][$item->id]; @endphp
                        <small>{{ \App\Services\EInvoicing\PurchaseLedger::STATES[$expense['state']] }} @if($expense['due']) · échéance {{ implode('/', array_reverse(explode('-', $expense['due']))) }} @endif</small>
                    @endif
                    <b>{{ \App\Models\ElectronicDocument::STATES[$item->state] ?? $item->state }}</b>
                @endif
            </span>
            <strong>@if(is_numeric($amount)){{ number_format($amount, 2, ',', ' ') }} {{ $currency === 'EUR' ? '€' : $currency }}@endif</strong>
            <span class="fx-next">{{ $new ? 'Vérifier' : 'Ouvrir' }} →</span>
        </a>
    @empty
        <div class="fx-empty">
            @if($tab === 'prepare')
                <strong>Aucune facture en attente</strong>
                <span>Une fois émises, vos factures apparaissent ici.</span>
                <a href="{{ route('pro.invoices') }}">Retrouver mes factures →</a>
            @elseif($tab === 'archive')
                <strong>Votre premier Factur-X apparaîtra ici.</strong>
                <a href="{{ route('pro.einvoices.index') }}">Préparer un fichier →</a>
            @elseif($tab === 'alerts')
                <strong>Aucun retour en attente de vérification.</strong>
            @else
                <span>Aucun document dans cette rubrique pour le moment.</span>
            @endif
        </div>
    @endforelse
    {{ $items->links() }}
</section>
@if($tab === 'prepare')
    <details class="ij-fold">
        <summary>Comment une facture arrive-t-elle chez mon client ?</summary>
        <x-invoice-journey context="workspace" />
    </details>
@endif
@endsection
