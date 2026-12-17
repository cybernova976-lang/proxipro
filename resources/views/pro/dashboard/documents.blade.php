{{-- Derniers devis et factures, dans une seule liste. --}}
<section class="pk-dash-docs" aria-labelledby="pkDocsTitle">
    <div class="pk-dash-docs__head">
        <h2 id="pkDocsTitle" class="pk-dash__title">Derniers devis et factures</h2>
        <span class="pk-dash-docs__links">
            <a href="{{ route('pro.quotes') }}">Tous les devis</a>
            <a href="{{ route('pro.invoices') }}">Toutes les factures</a>
        </span>
    </div>

    @if($recentDocuments->isEmpty())
        <p class="pk-dash-docs__empty">
            Aucun devis ni facture pour l’instant.
            @unless($access['readonly'] ?? false)
                <a href="{{ route('pro.quotes.create') }}">Préparer un premier devis</a>
            @endunless
        </p>
    @else
        <div class="wb-filters" hidden>
            <input type="search" placeholder="Client, numéro ou statut" aria-label="Rechercher par client, numéro ou statut">
            <select aria-label="Filtrer les documents récents">
                <option value="">Tous les documents</option>
                <option>Devis</option><option>Facture</option><option>Avoir</option><option>Acompte</option>
                <option>Brouillon</option><option>En retard</option><option>Prokejem Outils</option>
            </select>
        </div>
        <p class="wb-none" role="status" hidden>Aucun résultat parmi les documents récents.</p>
        <ul class="pk-dash-docs__list">
            @foreach($recentDocuments as $document)
                <li data-filter="{{ $document['type'] }}|{{ $document['status'] }}|{{ !empty($document['tools']) ? 'Prokejem Outils' : 'Pro' }}">
                    <a href="{{ $document['url'] }}">
                        <span class="pk-dash-docs__type">{{ $document['type'] }}</span>
                        <span class="pk-dash-docs__main">
                            <span class="pk-dash-docs__number">{{ str_starts_with((string) $document['number'], 'BROUILLON-') ? 'Brouillon' : $document['number'] }} @if(!empty($document['tools']))<small>Outils</small>@endif</span>
                            <span class="pk-dash-docs__client">{{ Str::limit($document['client'], 32) }}</span>
                        </span>
                        <span @class(['pk-dash-docs__total', 'pk-dash-docs__total--credit' => $document['total'] < 0])>{{ $document['total'] === null ? '—' : \App\Support\Money::eur($document['total']) }}</span>
                        <span class="pro-status pro-status-{{ $document['tone'] }}">{{ $document['status'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
    <div class="wb-archive">
        <span>Historique Prokejem Outils</span>
        <a href="{{ route('tools.create-quote', ['historique' => 1]) }}">Mes devis</a>
        <a href="{{ route('tools.create-invoice', ['historique' => 1]) }}">Mes factures</a>
    </div>
</section>
