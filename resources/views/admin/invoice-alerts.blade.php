@extends('admin.layouts.app')
@section('title','Alertes de facturation')
@push('page-styles')
<style>
.fx-alerts{max-width:980px;margin:auto;color:#192945;overflow-wrap:anywhere}
.fx-alerts section{margin:18px 0;padding:clamp(14px,3vw,26px);background:white;border:1px solid #dfe5ef;border-radius:16px;box-shadow:0 3px 12px #20355708}
.fx-alerts h2{font-size:1.13rem;font-weight:700}
.fx-alerts .line{display:grid;grid-template-columns:1fr repeat(3,clamp(52px,10vw,95px));align-items:center;border-bottom:1px solid #e6ebf2;padding:6px 0}
.fx-alerts .line label{display:grid;place-items:center;min-height:44px;cursor:pointer}
.fx-alerts .line input{width:20px;height:20px;accent-color:#4056cc}
.fx-alerts .line span{font-size:.87rem;font-weight:600}
.fx-alerts .line span:not(:first-child){text-align:center}
.fx-alerts small,.fx-alerts .meta{color:#52637d}
.fx-alerts .timeline{display:flex;flex-wrap:wrap;gap:12px;margin:18px 0}
.fx-alerts .timeline div{flex:1 1 124px;padding:12px;background:#eff4ff;border-radius:12px}
.fx-alerts .timeline strong{display:block;color:#304dc0}
.fx-alerts .log{display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;border-top:1px solid #e6ebf2;padding:12px 0}
@media(max-width:520px){.fx-alerts .line{grid-template-columns:1fr repeat(3,46px)}.fx-alerts .line span{font-size:.78rem}}
</style>
@endpush
@section('content')
@php
    $choices = ['bell'=>'Cloche','mail'=>'E-mail','push'=>'Push'];
    $labels = ['sent'=>'Traité','failed'=>'Échec','uncertain'=>'À vérifier','fallback'=>'Relais par e-mail'];
    $selected = old('channels', $settings->channels);
@endphp
<div class="fx-alerts py-3">
    <a href="{{ route('admin.einvoices.approvals') }}">← Validations et journal</a>
    <h1 class="h3 fw-bold mt-3">Alertes de facturation</h1>
    <p>Choisissez comment être prévenu. Chaque décision se prend ici, après connexion à votre compte administrateur.</p>
    @if($issues)<div class="alert alert-warning"><a href="#suivi">{{ $issues }} envoi(s) en échec ou à vérifier sur 24 h</a></div>@endif
    <form method="post" action="{{ route('admin.einvoices.settings') }}">@csrf
        <section>
            <h2>Mes notifications</h2>
            <p class="meta">Gardez la cloche ou l’e-mail sur chaque ligne importante. Le push arrive sur vos appareils autorisés.</p>
            <div class="line" aria-hidden="true"><span>Événement</span>@foreach($choices as $caption)<span>{{ $caption }}</span>@endforeach</div>
            @foreach($groups as $kind => $group)
                <div class="line">
                    <span>{{ $group }}</span>
                    @foreach($choices as $channel => $caption)
                        <label><input type="checkbox" name="channels[{{ $kind }}][]" value="{{ $channel }}" aria-label="{{ $group }} · {{ $caption }}" @checked(in_array($channel,(array)($selected[$kind] ?? []),true))></label>
                    @endforeach
                </div>
            @endforeach
            <h2 class="mt-4">Quand une demande attend votre décision</h2>
            <div class="timeline">
                <div><strong>Immédiatement</strong>Canaux cochés</div>
                <div><strong>+ 30 min</strong>Push</div>
                <div><strong>+ 2 h</strong>E-mail</div>
                <div><strong>+ 12 h</strong>Dernier rappel</div>
                <div><strong>+ 24 h</strong>Expiration</div>
            </div>
            <small>Seuls les canaux cochés sont utilisés. Les rappels cessent dès la décision. Le prestataire est informé séparément et dispose d’une heure pour utiliser votre accord.</small>
        </section>
        <section>
            <h2>SMS destinés aux prestataires</h2>
            <p>Les décisions sont envoyées par e-mail par défaut. Autorisez un volume de SMS pour proposer le choix aux professionnels qui vérifient leur numéro.</p>
            <div class="d-flex flex-wrap gap-3 align-items-end mb-3">
                <label>Plafond mensuel global
                    <input class="form-control" type="number" name="sms_limit" value="{{ old('sms_limit',$settings->sms_limit) }}" min="0" max="10000" required>
                </label>
                <strong>{{ $settings->sms_used }} / {{ $settings->sms_limit }} envois réservés ce mois-ci</strong>
            </div>
            <p class="meta">0 désactive les SMS. Les codes de vérification et les tentatives sont inclus. Au plafond, l’e-mail prend le relais. Ce compteur mesure des envois, le coût dépend de la destination et du tarif Brevo.</p>
            <label class="d-flex gap-2"><input type="checkbox" name="authorize_sms" value="1" class="form-check-input flex-shrink-0"> J’autorise les frais de SMS si j’augmente le plafond.</label>
            <button type="submit" class="btn btn-primary mt-3">Enregistrer mes réglages</button>
        </section>
    </form>
    @include('partials.push-notification-controls')
    <section id="suivi">
        <h2>Suivi des 20 derniers envois</h2>
        <p class="meta">« Traité » indique que la demande d’envoi a été traitée par Prokejem. Cela ne garantit ni la réception ni la lecture du message.</p>
        @forelse($activity as $item)
            <div class="log">
                <div>
                    <strong>{{ $item->admin ? ($groups[$item->kind] ?? 'Administration') : 'Décision au prestataire' }}</strong>
                    @if($item->approval_id)<a href="{{ route('admin.einvoices.approvals',['history'=>1,'ticket'=>$item->approval_id]) }}">n° {{ $item->approval_id }}</a>@endif
                    <br><small>{{ \Illuminate\Support\Carbon::parse($item->updated_at)->timezone('Europe/Paris')->format('d/m à H:i') }} (Paris) · {{ $choices[$item->channel] ?? 'SMS' }}</small>
                </div>
                <strong class="{{ $item->status === 'sent' ? 'text-success' : 'text-danger' }}">{{ $labels[$item->status] }}</strong>
            </div>
        @empty
            <p class="mb-0">Le prochain envoi apparaîtra ici.</p>
        @endforelse
    </section>
</div>
@include('partials.push-notifications')
@endsection
