@extends('admin.layouts.app')
@section('title','Validations SUPER PDP')
@push('page-styles')
<style>
.fx-approvals{max-width:1060px;margin:auto;color:#182641;overflow-wrap:anywhere}
.fx-approvals .gate{background:#fff;border:1px solid #dfe5ef;border-radius:16px;padding:clamp(14px,3vw,26px);margin:16px 0;box-shadow:0 3px 12px #20355708}
.fx-approvals .scope{background:#edf4ff;border-radius:12px;padding:16px;color:#213b6a}
.fx-approvals .facts{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(190px,100%),1fr));gap:14px;padding:14px 0;border-block:1px solid #e6ebf2}
.fx-approvals dt,.fx-approvals small{font-size:.84rem;color:#536581;font-weight:500}
.fx-approvals dd{margin:0;font-weight:600}
.fx-approvals .status{font-size:.85rem;font-weight:650;border-radius:9px;padding:7px 10px;background:#eaf1ff;color:#214078}
.fx-approvals .waiting{background:#fff1cd;color:#79410b}
.fx-approvals summary{font-weight:600;cursor:pointer;color:#274d9e}
.fx-approvals .approve{border-left:3px solid #4056cc;padding:0 15px}
</style>
@endpush
@section('content')
@php($when = fn ($value) => \Illuminate\Support\Carbon::parse($value)->timezone('Europe/Paris')->format('d/m/Y à H:i'))
<div class="fx-approvals py-3">
    <a href="{{ route('admin.einvoices') }}">← Facturation électronique</a>
    <h1 class="h3 fw-bold mt-3">Validations SUPER PDP</h1>
    <p>Vérifiez l’entreprise, le destinataire et le coût. Aucun envoi ne part de cet écran.</p>
    <div class="scope">
        <strong>Un accord pour une seule opération</strong>
        <p class="mb-1">Le demandeur dispose d’une heure pour reprendre l’action à l’identique. Un refus, un retrait ou une expiration bloque cette demande. Les contrôles techniques du compte font partie de chaque opération.</p>
        <small>Frais unitaires indicatifs HT pour PROKEJEM, hors minimum contractuel. Seul le relevé SUPER PDP fait foi. Horaires de Paris.</small>
    </div>
    @if($errors->any())<div class="alert alert-danger mt-2" role="alert">Vérifiez le SIREN à neuf chiffres et cochez la confirmation.</div>@endif
    <nav class="mt-3 d-flex flex-wrap gap-2" aria-label="Suivi des validations">
        <a class="btn {{ !$history ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ route('admin.einvoices.approvals') }}">À traiter · {{ $pending }} en attente</a>
        <a class="btn {{ $history ? 'btn-primary' : 'btn-outline-primary' }}" href="{{ route('admin.einvoices.approvals',['history'=>1]) }}">Journal des opérations</a>
        <a class="btn btn-outline-primary" href="{{ route('admin.einvoices.alerts') }}">Mes alertes et leur suivi</a>
        <a class="btn btn-outline-secondary" href="{{ route('admin.einvoices') }}">Gérer les entreprises de confiance</a>
    </nav>
    @forelse($rows as $item)
        <article class="gate">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                <div>
                    <small>N° {{ $item->id }} · {{ $when($item->created_at) }} · Compte n° {{ $item->user_id }}</small>
                    <h2 class="h5 mt-1 fw-bold">{{ $item->title }}</h2>
                </div>
                <span class="status {{ $item->state === 'pending' ? 'waiting' : '' }}">{{ $item->label }}</span>
            </div>
            <p><strong>{{ $item->action === 'register' ? 'Registre des entreprises' : 'SUPER PDP' }}</strong> · {{ $item->description }}</p>
            <dl class="facts">
                @foreach($item->details as $label => $value)
                    <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
                <div><dt>Frais estimés pour PROKEJEM</dt><dd>{{ $item->estimated_cents ? number_format($item->estimated_cents / 100, 2, ',', ' ').' € HT' : 'Aucun coût unitaire prévu' }}</dd></div>
            </dl>
            @if(in_array($item->action, \App\Services\EInvoicing\InvoiceTrust::ACTIONS, true))
                <p><a href="{{ route('admin.einvoices',['search'=>$item->siren]) }}#entreprise-{{ $item->user_id }}">Gérer la validation des envois de cette entreprise →</a></p>
            @endif
            @if($item->trust_id)
                <p>Entreprise de confiance · décision n° {{ $item->trust_id }} · aucune validation individuelle</p>
            @endif
            @if($item->actor_id)<small>Administrateur n° {{ $item->actor_id }} @if($item->decided_at) · Décision du {{ $when($item->decided_at) }} @endif</small>@endif
            @if($item->used_at)<small> · Utilisation du {{ $when($item->used_at) }}</small>@endif
            @if(in_array($item->state,['pending','approved']))
                <p class="my-2">Expire le {{ $when($item->expires_at) }} · SIREN <strong>{{ $item->siren }}</strong></p>
                @if($item->state === 'pending')
                    <details class="approve my-3">
                        <summary>Examiner et approuver</summary>
                        <form class="mt-3" method="post" action="{{ route('admin.einvoices.decide',$item->id) }}">
                            @csrf
                            <input type="hidden" name="fingerprint" value="{{ $item->fingerprint }}">
                            <label>Recopiez le SIREN {{ $item->siren }}<input name="siren" class="form-control my-2" autocomplete="off" inputmode="numeric" pattern="[0-9]{9}" maxlength="9" required></label>
                            <label class="d-block mb-3"><input type="checkbox" name="confirm" required> J’autorise cette opération réelle, les données indiquées et les frais éventuels.</label>
                            <button name="decision" value="approved" class="btn btn-primary">Autoriser une seule fois</button>
                        </form>
                    </details>
                @endif
                <form method="post" action="{{ route('admin.einvoices.decide',$item->id) }}">
                    @csrf
                    <input type="hidden" name="fingerprint" value="{{ $item->fingerprint }}">
                    <button class="btn btn-outline-danger" name="decision" value="{{ $item->state === 'pending' ? 'denied' : 'withdrawn' }}">{{ $item->state === 'pending' ? 'Refuser la demande' : 'Retirer mon accord' }}</button>
                </form>
            @elseif(in_array($item->state,['claimed','failed']))
                <p class="mt-2 mb-0">Contrôlez le résultat dans le dossier avant toute nouvelle tentative. Un échec ne prouve pas l’absence de frais ou de dépôt.</p>
            @endif
        </article>
    @empty
        <section class="gate"><h2 class="h5">{{ $history ? 'Aucune opération enregistrée' : 'Aucune validation en cours' }}</h2>
            <p class="mb-0">Les nouvelles demandes apparaîtront ici. Une notification sera visible dans votre espace administrateur.</p>
        </section>
    @endforelse
    {{ $rows->links() }}
    @if($events->count())
        <details class="gate"><summary>Dernières décisions de confiance</summary>
        @foreach($events as $event)
            <p class="mt-2 mb-0">N° {{ $event->id }} · {{ $when($event->created_at) }} · SIRET {{ $event->siret }} · {{ $event->trusted ? 'Envois directs autorisés · plafond de '.$event->daily_limit.' par jour' : 'Validation systématique rétablie' }} · Admin n° {{ $event->actor_id }}</p>
        @endforeach
        </details>
    @endif
</div>
@endsection
