@extends('pro.finance.layout')
@section('topbar_title','Mes finances')
@section('finance')
@php($money=fn($n)=>\App\Support\Money::eur($n/100))
<header class="fx-head">
    <div><h1>Mes finances</h1><p>Activité de {{ $end->locale('fr')->isoFormat('MMMM YYYY') }} · Montants TTC en euros</p></div>
    <form class="fx-actions"><input type="month" name="month" aria-label="Mois de référence" min="2000-01" max="{{ $today->format('Y-m') }}" value="{{ $end->format('Y-m') }}" required><button class="fx-btn alt">Afficher</button></form>
</header>
<section class="fin-stats" aria-label="Bilan du mois">
    <div class="fin-feature">
        <span>Flux net du mois</span>
        <strong>{{ $money($current['receipts']-$current['paid']) }}</strong>
        <small>Encaissements moins achats réglés</small>
    </div>
    <div>
        <span>Facturé aux clients</span><strong>{{ $money($current['sales']) }}</strong>
        <small>Encaissé · {{ $money($current['receipts']) }}</small>
    </div>
    <div>
        <span>Achats fournisseurs</span><strong>{{ $money($current['purchases']) }}</strong>
        <small>Réglé · {{ $money($current['paid']) }}</small>
    </div>
</section>
<div class="fin-grid">
    <section class="fx-card">
        <h2>Entrées et sorties</h2>
        <div class="fin-key"><span>Encaissé</span><span>Décaissé</span></div>
        <div class="fin-plot">
            @foreach($months as $m)
            <div class="fin-point" tabindex="0" role="group" aria-label="{{ $m['label'] }} · encaissé {{ $money($m['receipts']) }}, décaissé {{ $money($m['paid']) }}">
                <div class="fin-bars" aria-hidden="true"><i style="height:{{ round(100*$m['receipts']/$peak,3) }}%"></i><i style="height:{{ round(100*$m['paid']/$peak,3) }}%"></i></div>
                <span>{{ $m['label'] }}</span>
            </div>
            @endforeach
        </div>
        <details><summary>Chiffres des six mois</summary>
            @foreach($months as $m)
                <div class="fin-line"><span>{{ $m['label'] }}</span><span class="fin-in">+ {{ $money($m['receipts']) }}</span><span class="fin-out">− {{ $money($m['paid']) }}</span></div>
            @endforeach
        </details>
        <div class="fin-balance">Écart ventes et achats TTC <strong>{{ $money($current['sales']-$current['purchases']) }}</strong></div>
    </section>
    <section class="fx-card">
        <div class="fx-kicker">Aujourd’hui · {{ $today->format('d/m/Y') }}</div>
        <h2>Reste à régler</h2>
        @foreach(['in'=>['Clients','pro.invoices'],'out'=>['Fournisseurs','pro.einvoices.purchases']] as $side=>[$label,$route])
            <a class="fin-dues" href="{{ route($route) }}"><span>{{ $label }} ↗<small>Dont en retard · {{ $money($pending['late'.ucfirst($side)]) }}</small></span><strong>{{ $money($pending[$side]) }}</strong></a>
        @endforeach
        <div class="fin-next"><strong>{{ $money($pending['soonIn']-$pending['soonOut']) }}</strong>
            <b>Flux prévu sur 30 jours</b>
            <small>+ {{ $money($pending['soonIn']) }} attendus<br>− {{ $money($pending['soonOut']) }} à payer</small>
            <small>Si chaque facture est réglée à temps. Retards et pièces sans échéance exclus.</small>
        </div>
    </section>
</div>
<section class="fx-card">
    <div class="fin-heading"><h2>Échéances à suivre</h2><a href="{{ route('pro.finance.reminders') }}">Gérer les rappels →</a></div>
    @forelse($events as $e)
        <a class="fin-line" href="{{ $e['url'] }}"><span>{{ $e['party'] }}<small>{{ $e['number'] }}</small></span>
            <span>{{ $e['due'] ? implode('/',array_reverse(explode('-',$e['due']))) : 'Sans date' }}</span>
            <strong class="fin-{{ $e['side'] }}">{{ $e['side']==='in'?'+':'−' }} {{ $money($e['amount']) }}</strong></a>
    @empty
        <p>Vous n’avez aucune échéance ouverte. <a href="{{ route('pro.einvoices.purchases') }}">Ajouter une dépense</a></p>
    @endforelse
</section>
<details class="fx-card"><summary>Comment lire ces estimations ?</summary>
    <p>Les ventes suivent la date d’émission des factures et avoirs enregistrés dans l’espace Pro. Les acomptes sont déduits des factures de solde. Les achats suivent leur date d’émission. Les mouvements de trésorerie reprennent les versements clients et les achats pointés à leur date de règlement.</p>
    <p>Ces estimations ne tiennent pas compte des remboursements d’avoirs non saisis, des opérations bancaires externes, des pièces hors suivi ou des PDF non intégrés au registre. Elles ne donnent ni le bénéfice comptable ni le solde de votre banque.</p>
</details>
@if($review)<p class="fx-notice">{{ $review }} pièce(s) à vérifier ou en devises exclues du calcul.</p>@endif
@endsection
