@extends('pro.finance.layout')
@section('topbar_title','Mes rappels')
@section('finance')
<header class="fx-head"><div><h1>Mes rappels</h1><p>Suivez les paiements à venir et choisissez quand relancer vos clients.</p></div></header>
<div class="fin-pair">
    <section class="fx-card">
        <div class="fx-kicker">Pour moi · Notification dans la cloche</div>
        <h2>Fournisseurs · {{ $costs->total() }}</h2>
        <p>Un rappel avant l’échéance, sans écrire au fournisseur. Si la date prévue est passée, le rappel sera présenté au prochain passage en journée, jusqu’au jour de l’échéance.</p>
        @if(\App\Support\BellNotifications::isMuted(auth()->user(),'quotes'))<p class="fx-notice">Les alertes « Devis et factures » sont désactivées dans vos préférences. Aucun rappel ne sera affiché.</p>@endif
        @foreach($costs as $row)
            @php($alert=$row['entry']['alert_days']??0)
            <div class="fin-entry">
                <a href="{{ route('pro.einvoices.show',$row['id']) }}">{{ $row['meta']['counterparty'] }} · {{ $row['meta']['number'] }}</a>
                <small>À payer le {{ implode('/', array_reverse(explode('-',$row['due']))) }} · {{ $row['meta']['currency']==='EUR' ? \App\Support\Money::eur($row['balance']/100) : str_replace('.',',',(string)($row['meta']['balance']??$row['meta']['total'])).' '.$row['meta']['currency'] }}</small>
                @if(($row['entry']['alerted_for']??null)===$row['due'])
                    <span class="fin-tag">Rappel déjà affiché</span>
                @elseif(!$readonly || $alert)
                    <form class="fx-actions" method="post" action="{{ route('pro.finance.plan',$row['id']) }}">
                        @csrf @method('PUT')
                        <input type="hidden" name="version" value="{{ $row['entry']['version']??0 }}">
                        @if($readonly)<input type="hidden" name="alert_days" value="0">
                        @else @include('pro.partials.alert-days',['value'=>$alert]) @endif
                        <button class="fx-btn alt">{{ $readonly?'Annuler':'Enregistrer' }}</button>
                    </form>
                @endif
            </div>
        @endforeach
        {{ $costs->links() }}
        <div class="fx-actions"><a href="{{ route('pro.einvoices.purchases') }}">Gérer les dépenses →</a></div>
    </section>
    <section class="fx-card">
        <div class="fx-kicker">Pour mes clients · E-mail Premium</div>
        <h2>Factures envoyées · {{ $sales->total() }}</h2>
        <p>Une seule relance par facture, avec le PDF et le solde restant. Elle est annulée en cas de règlement intégral. Si le délai est passé, elle peut partir dès le prochain passage.</p>
        @unless($premium)<a href="{{ route('pro.subscription') }}">Voir Premium →</a>@endunless
        @foreach($sales as $invoice)
            <div class="fin-entry">
                <a href="{{ route('pro.invoices.show',$invoice) }}">{{ $invoice->client_name }} · {{ $invoice->invoice_number }}</a>
                <small>{{ $invoice->sent_to_email }} · {{ \App\Support\Money::eur($invoice->balance()) }} · échéance du {{ $invoice->due_date->format('d/m/Y') }}</small>
                @if($invoice->reminder_sent_at)
                    <span class="fin-tag">Relance envoyée le {{ $invoice->reminder_sent_at->format('d/m/Y') }}</span>
                @elseif($invoice->reminder_enabled)
                    <form class="fx-actions" method="post" action="{{ route('pro.invoices.reminder',$invoice) }}">
                        @csrf @method('PUT')<input type="hidden" name="enabled" value="0">
                        <span class="fin-tag">{{ $premium && $follow->plannedFor($invoice) ? 'Prévue dès le '.$follow->plannedFor($invoice)->format('d/m/Y') : 'Suspendue' }}</span>
                        <button class="fx-btn alt">Annuler la relance</button>
                    </form>
                @elseif($premium && $follow->canPlan($invoice))
                    <form class="fx-actions" method="post" action="{{ route('pro.invoices.reminder',$invoice) }}">
                        @csrf @method('PUT')<input type="hidden" name="enabled" value="1">
                        @include('pro.partials.client-delay')
                        <button class="fx-btn">Programmer la relance</button>
                    </form>
                @else
                    <small>Pas de relance automatique.</small>
                @endif
            </div>
        @endforeach
        {{ $sales->links() }}
        <div class="fx-actions"><a href="{{ route('pro.invoices') }}">Retrouver mes factures →</a></div>
    </section>
</div>
@endsection
