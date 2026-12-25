<section class="pk-flow" aria-labelledby="invoiceOverview">
    <div class="pk-flow__head">
        <div>
            <h2 id="invoiceOverview">Facturation électronique</h2>
            <span class="pk-flow__status">
                @if($flow['failed'])Relève à vérifier
                @elseif($flow['linked'])Entreprise reliée{{ $flow['last'] ? ' · Relève du '.$flow['last']->timezone('Europe/Paris')->format('d/m à H:i').' (Paris)' : '' }}
                @elseif($flow['checked'])Entreprise vérifiée · Échanges fermés
                @else Préparez vos documents et suivez leur transmission.
                @endif
            </span>
        </div>
        <a href="{{ route('pro.einvoices.partner.index') }}">{{ $flow['linked'] ? 'Gérer ma connexion' : ($flow['checked'] ? 'Voir mes autorisations' : 'Préparer mon entreprise') }} <span aria-hidden="true">→</span></a>
    </div>
    <div class="pk-flow__links">
        @foreach(['prepare'=>['Factures clients','À préparer','M6 3h8l4 4v14H6z M13 3v5h5 M9 12h6 M9 16h4'],
                  'inbox'=>['Fournisseurs','À examiner','M3 13 6 5h12l3 8v6H3z M3 13h5l2 3h4l2-3h5'],
                  'alerts'=>['Retours','À vérifier','M12 3 2 20h20z M12 9v4 M12 16v.2']] as $tab=>[$label,$detail,$path])
            <a class="pk-flow__{{ $tab }}{{ $tab==='alerts' && $flow[$tab] ? ' flagged':'' }}" href="{{ route('pro.einvoices.index',['tab'=>$tab]+($tab==='inbox' && $flow[$tab] ? ['todo'=>1]:[])) }}">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><path d="{{ $path }}"/></svg>
                <span>{{ $label }}<small>{{ $detail }}</small></span><b>{{ $flow[$tab] }}</b>
            </a>
        @endforeach
    </div>
    <div class="row g-2 my-2">
        <div class="col-md-6">
            <a class="d-block rounded-3 p-3 text-decoration-none" style="background:#ecf9f5;color:#09574a" href="{{ route('pro.invoices') }}">
                Clients · À encaisser sous 7 jours
                <strong class="d-block fs-5">{{ \App\Support\Money::eur($flow['dueSoon']) }}</strong>
            </a>
        </div>
        <div class="col-md-6">
            <a class="d-block rounded-3 p-3 text-decoration-none" style="background:#fff5e6;color:#7a400d" href="{{ route('pro.einvoices.index',['tab'=>'inbox','folder'=>'pay']) }}">
                Fournisseurs · Sous 7 jours et en retard
                <strong class="d-block fs-5">{{ \App\Support\Money::eur($flow['purchases']['due']/100) }}</strong>
                <small>{{ $flow['purchases']['late'] }} en retard · {{ $flow['purchases']['soon'] }} à venir @if($flow['purchases']['foreign']) · {{ $flow['purchases']['foreign'] }} en devise hors total @endif</small>
            </a>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-3 my-3">
        @if($flow['draft'] && !$access['readonly'])
            <a href="{{ route('pro.invoices.show', $flow['draft']) }}#controle-facture">Vérifier mon dernier brouillon →</a>
        @endif
        <a href="{{ route('pro.einvoices.transfer') }}">Importer mes clients, tarifs et anciens PDF →</a>
    </div>
    <a class="pk-flow__balance" href="{{ route('pro.einvoices.purchases') }}">
        <span>Dépenses fournisseurs</span><span>Échéances et export CSV →</span>
    </a>
    @if($partial = $flow['partial'])
        <a class="pk-flow__balance" href="{{ route('pro.invoices.show',[$partial,'versement'=>1]) }}#versements">
            <span>{{ $partial->invoice_number }} · Reste à encaisser <b>{{ \App\Support\Money::eur($partial->balance()) }}</b></span>
            <span>Ajouter un versement →</span>
        </a>
    @endif
</section>
