<section class="pk-flow" aria-labelledby="invoiceOverview">
    <div class="pk-flow__head">
        <div>
            <h2 id="invoiceOverview">Facturation électronique</h2>
            <span class="pk-flow__status">
                @if($flow['failed'])Relève à vérifier
                @elseif($flow['linked'])Entreprise reliée{{ $flow['last'] ? ' · Relève du '.$flow['last']->timezone('Europe/Paris')->format('d/m à H:i').' (Paris)' : '' }}
                @else Préparez vos documents et suivez leur transmission.
                @endif
            </span>
        </div>
        <a href="{{ route('pro.einvoices.partner.index') }}">{{ $flow['linked'] ? 'Gérer ma connexion' : 'Préparer mon entreprise' }} <span aria-hidden="true">→</span></a>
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
