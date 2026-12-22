@extends('pro.finance.layout')
@section('topbar_title','Espace comptable')
@section('finance')
<header class="fx-head"><div><h1>Espace comptable</h1><p>Partagez vos justificatifs sans communiquer votre mot de passe.</p></div></header>
@if($shared->count())
<section class="fx-card">
    <h2>Entreprises qui me donnent accès</h2>
    @foreach($shared as $grant)
        <a class="fin-dues" href="{{ route('pro.accounts.show',$grant) }}"><span>{{ $grant->owner->company_name ?: $grant->owner->name }}
            <small>{{ $grant::SCOPES[$grant->scope] }} · accès jusqu’au {{ $grant->expires_at->format('d/m/Y') }}</small></span>Consulter →</a>
    @endforeach
</section>
@endif
<div class="fin-pair">
    <section class="fx-card">
        <div class="fx-kicker">Mon entreprise</div>
        <h2>Inviter mon comptable</h2>
        @if($access['readonly'])
            <p>Votre espace est en lecture seule. Les accès accordés sont suspendus. Vous pouvez toujours les révoquer.</p>
        @elseif(!auth()->user()->email_verified_at)
            <p>Vérifiez votre adresse e-mail avant d’envoyer une invitation.</p>
        @else
        <p>Votre comptable pourra télécharger les pièces de la période choisie, même celles ajoutées plus tard, et poser des questions. Il ne pourra ni modifier vos factures ni effectuer de paiement.</p>
        <form class="fin-stack" action="{{ route('pro.accounts.invite') }}" method="post">
            @csrf
            <label>E-mail du comptable<input type="email" name="email" required maxlength="254" value="{{ old('email') }}" placeholder="cabinet@exemple.fr"></label>
            <label>Documents accessibles<select name="scope">
                @foreach(\App\Models\AccountantAccess::SCOPES as $key=>$label)<option value="{{ $key }}" @selected(old('scope','purchases')===$key)>{{ $label }}</option>@endforeach
            </select></label>
            <div class="fin-dates">
                <label>Émis du<input type="date" name="from_date" required value="{{ old('from_date',today()->startOfYear()->toDateString()) }}"></label>
                <label>Au inclus<input type="date" name="to_date" required value="{{ old('to_date',today()->toDateString()) }}"></label>
            </div>
            <label>Durée d’accès à partir d’aujourd’hui<select name="days">
                @foreach([30,90,365] as $days)<option value="{{ $days }}" @selected((int)old('days',30)===$days)>{{ $days }} jours</option>@endforeach
            </select></label>
            @if($access['state']==='available')<small>L’invitation démarre votre essai de 7 jours sans carte. En lecture seule, les partages sont suspendus.</small>@endif
            <label class="fin-check"><input type="checkbox" name="consent" value="1" required>J’autorise cette personne à consulter et télécharger les pièces sélectionnées.</label>
            <button class="fx-btn">Envoyer l’invitation par e-mail</button>
        </form>
        @endif
    </section>
    <div>
        <section class="fx-card">
            <div class="fx-kicker">J’ai reçu une invitation</div>
            <h2>Rejoindre une entreprise</h2>
            <p>Utilisez le compte correspondant à l’adresse invitée. Le code est valable sept jours et ne fonctionne qu’une fois.</p>
            <form method="post" class="fin-stack" action="{{ route('pro.accounts.accept') }}">
                @csrf
                <label>Code reçu par e-mail<input name="access_code" required autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="24"></label>
                <button class="fx-btn alt">Accepter l’invitation</button>
            </form>
        </section>
        <section class="fx-card mt-3">
            <h2>Mes accès accordés</h2>
            @forelse($own as $grant)
                <div class="fin-entry">
                    <div class="fin-heading"><strong>{{ $grant->recipient }}</strong><span class="fin-tag">{{ $grant->status() }}</span></div>
                    <small>{{ $grant::SCOPES[$grant->scope] }} du {{ $grant->from_date->format('d/m/Y') }} au {{ $grant->to_date->format('d/m/Y') }}</small>
                    <small>Fin d’accès le {{ $grant->expires_at->format('d/m/Y') }}
                        @if($grant->last_download_at) · Dernier téléchargement le {{ $grant->last_download_at->format('d/m/Y à H:i') }} @endif</small>
                    <a href="{{ route('pro.accounts.show',$grant) }}">Pièces et questions ({{ $grant->questions_count }}) →</a>
                    @if(in_array($grant->status(),['Accepté','En attente']))
                        <form method="post" action="{{ route('pro.accounts.revoke',$grant) }}">
                            @csrf @method('DELETE')
                            <button class="fx-btn fin-danger">{{ $grant->accepted_at?'Révoquer l’accès':'Annuler l’invitation' }}</button>
                        </form>
                    @endif
                </div>
            @empty
                <p>Aucun accès accordé. Chaque invitation pourra être annulée ici.</p>
            @endforelse
            {{ $own->links() }}
        </section>
    </div>
</div>
@endsection
