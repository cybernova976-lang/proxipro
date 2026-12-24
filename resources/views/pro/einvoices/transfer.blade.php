@extends('pro.einvoices.layout')
@section('workspace')
<div class="fx-head">
    <div><h1>Reprendre mon activité</h1><p>Retrouvez vos clients et vos tarifs dans les devis et les factures.</p></div>
    <a class="fx-btn alt" href="{{ route('pro.einvoices.archives') }}">Exporter mes documents Prokejem →</a>
</div>
@isset($preview)
    <section class="fx-card fx-tint">
        <h2>Vérifier avant import · {{ $type === 'clients' ? 'Clients' : 'Catalogue' }}</h2>
        <p>{{ count($valid) }} à ajouter · {{ count($preview)-count($valid) }} doublon(s) ignoré(s). Aucune fiche ne sera écrasée.</p>
        <div class="table-responsive" style="max-height:22rem">
            <table class="table table-sm"><thead><tr><th>Ligne</th><th>Décision</th>
                @foreach(\App\Services\EInvoicing\TransferCsv::HEADERS[$type] as $title)<th>{{ $title }}</th>@endforeach
            </tr></thead><tbody>
            @foreach($preview as $row)
                <tr><td>{{ $loop->iteration }}</td><td>{{ $row['duplicate'] ? 'Ignorer' : 'Ajouter' }}</td>
                @foreach($row['data'] as $cell)<td>{{ $cell }}</td>@endforeach</tr>
            @endforeach
            </tbody></table>
        </div>
        <form class="fx-actions mt-3" method="post" action="{{ route('pro.einvoices.import') }}">@csrf
            <input type="hidden" name="token" value="{{ $token }}">
            @if($valid)<button class="fx-btn">Confirmer l’import</button>@endif
            <a href="{{ route('pro.einvoices.transfer') }}">Retour sans importer</a>
            <small>Aperçu valable 10 minutes.</small>
        </form>
    </section>
@endisset
<div class="fx-grid">
    @foreach(['clients'=>['Clients', $clients, 'Doublons repérés par e-mail ou par nom et entreprise.'], 'catalog'=>['Catalogue', $catalog, 'Une description unique par article. Indiquez le prix HT en euros. Laissez la TVA vide pour utiliser le taux du document.']] as $key=>[$name,$count,$hint])
        <section class="fx-card fx-stack">
            <div class="fx-kicker">{{ $count }} fiche(s)</div>
            <h2>{{ $name }}</h2><p>{{ $hint }}</p>
            <div class="fx-actions">
                <a href="{{ route('pro.einvoices.export',[$key,'modele'=>1]) }}">Modèle CSV ↓</a>
                @if($count)<a href="{{ route('pro.einvoices.export',$key) }}">Exporter en CSV ↓</a>@endif
            </div>
            @unless($readonly)
                <form method="post" enctype="multipart/form-data" action="{{ route('pro.einvoices.preview') }}" class="fx-stack">@csrf
                    <input type="hidden" name="type" value="{{ $key }}">
                    <label>CSV UTF-8 · 500 lignes maximum
                        <input type="file" class="form-control" name="csv" accept=".csv,text/csv" required>
                    </label>
                    <div><button class="fx-btn alt">Voir l’aperçu</button></div>
                </form>
            @endunless
        </section>
    @endforeach
</div>
<section class="fx-card">
    <div class="fx-kicker">Numérotation · {{ now()->year }}</div>
    <h2>{{ $last ? 'Dernier compteur de facture · '.$last : 'Reprendre ma série de factures' }}</h2>
    <p>{{ $last ? 'La prochaine facture continuera la série en cours. Un import ne la modifie jamais.' : 'Dans le premier brouillon, indiquez le dernier numéro utilisé dans le champ prévu. Vérifiez la série avant de finaliser.' }}</p>
    <div class="fx-actions">
        <a href="{{ route('pro.clients') }}">Voir mes clients →</a>
        @unless($readonly)<a href="{{ route('pro.invoices.create') }}">Créer un brouillon →</a>@endunless
    </div>
</section>
<section class="fx-card">
    <h2>Mes anciens PDF</h2>
    <p>Conservez ici vos anciennes pièces en copie privée. Elles ne sont ni réémises ni comptées dans les ventes. Pour suivre un paiement fournisseur, <a href="{{ route('pro.einvoices.purchases') }}">ajoutez une dépense</a>.</p>
    @unless($readonly)
        <form method="post" enctype="multipart/form-data" action="{{ route('pro.einvoices.legacy') }}" class="fx-stack">@csrf
            <label>Référence unique<input class="form-control" name="label" required maxlength="100" placeholder="Ex. Facture 2025-012"></label>
            <label>Pièce PDF · 5 Mo maximum<input class="form-control" name="pdf" type="file" accept="application/pdf" required></label>
            <div><button class="fx-btn">Conserver la copie</button></div>
        </form>
    @endunless
    @foreach($files as $item)
        <p class="mt-3"><a href="{{ route('pro.einvoices.legacyFile',$item->id) }}">{{ $item->label }} · Télécharger le PDF ↓</a></p>
    @endforeach
    {{ $files->links() }}
</section>
@endsection
