@extends('admin.layouts.app')
@section('title','Pilote de facturation électronique')
@section('content')
@php
    $money = static fn ($value) => number_format($value, 2, ',', ' ').' €';
    $date = static fn ($value) => $value ? \Carbon\Carbon::parse($value)->tz('Europe/Paris')->format('d/m/Y à H:i') : '—';
    $flags = ['trial_network'=>'Raccordement des invités','send'=>'Envoi','receive'=>'Réception','reply'=>'Réponses','report'=>'E-reporting','auto_sync'=>'Synchronisation automatique','self_service'=>'Libre accès'];
    $labels = ['invite'=>'Invitation','accept'=>'Acceptation','decline'=>'Refus','leave'=>'Départ','pause'=>'Suspension','resume'=>'Reprise','plan'=>'Plan révisé'] + \App\Services\EInvoicing\PilotTrial::SCOPES;
    $steps = ['new'=>'À commencer', 'draft'=>'Brouillon', 'editing'=>'Modification', 'correcting'=>'Correction', 'packed'=>'Factur-X', 'routed'=>'Destinataire', 'missing'=>'Adresse absente', 'sent'=>'Envoyée','uncertain'=>'Coupure','rejected'=>'Rejet', 'received'=>'Reçue', 'refused'=>'Refus', 'accepted'=>'Accord', 'partial'=>'Acompte', 'transferred'=>'Virement', 'paid'=>'Payée', 'reported'=>'Déclaration simulée', 'credited'=>'Avoir'];
@endphp
<div class="container-fluid py-3">
    <a href="{{ route('admin.einvoices') }}">← Facturation électronique</a>
    <h1 class="h3 fw-bold mt-3">Pilote sur invitation</h1>
    <p>Un essai par entreprise, 30 jours à partir de l’acceptation. Heures de Paris.</p>
    <div class="row g-2">
        @foreach($stats as $label => $count)
            <div class="col-6 col-lg-3"><div class="card p-3 h-100"><strong class="fs-4">{{ $count }}</strong>{{ $label }}</div></div>
        @endforeach
    </div>
    <section class="card p-3 my-3">
        <h2 class="h5">Inviter un professionnel déjà inscrit</h2>
        <p>Recherchez son numéro de compte, son SIRET, son nom d’entreprise ou son e-mail exact. Vérifiez le SIRET avant de confirmer. L’invitation apparaît pendant 14 jours dans l’espace Pro. Aucun e-mail automatique.</p>
        <form class="d-flex flex-wrap gap-2 mb-2" method="post" action="{{ route('admin.einvoices.trials') }}">@csrf
            <input class="form-control flex-grow-1 w-auto mw-100" aria-label="Compte professionnel" name="search" maxlength="125" value="{{ $search }}" required>
            <button class="btn btn-primary">Chercher</button>
        </form>
        @if($search !== '')
            @forelse($candidates as $person)
                @php $siret = preg_replace('/\s+/', '', (string) $person->siret); @endphp
                <form method="post" class="border rounded p-3 mb-2" action="{{ route('admin.einvoices.manage',$person->id) }}">@csrf
                    <strong>#{{ $person->id }} · {{ $person->company_name }} · {{ $siret ?: 'SIRET manquant' }}</strong>
                    <input type="hidden" name="siret" value="{{ $siret }}">
                    <label class="d-block my-2"><input type="checkbox" name="confirm" required> Je confirme le compte et l’établissement.</label>
                    <button class="btn btn-primary" name="action" value="invite" @disabled(strlen($siret)!==14)>Afficher l’invitation dans son espace</button>
                </form>
            @empty
                <p>Aucun professionnel éligible trouvé. Vérifiez les invitations existantes.</p>
            @endforelse
        @endif
        <details><summary>Message à transmettre individuellement</summary>
            <p>Bonjour, je vous propose de tester gratuitement notre parcours de facturation électronique pendant 30 jours, sans carte ni renouvellement. Il s’agit d’une simulation avec des entreprises fictives. Pour découvrir l’exercice et donner votre avis, connectez-vous avec votre compte Prokejem habituel sur {{ route('pro.trial.index') }}. Vous pouvez décliner ou arrêter à tout moment.</p>
        </details>
    </section>
    <div class="row g-3">
        <div class="col-lg-6"><section class="card h-100 p-3">
            <h2 class="h5">Budget des invités · {{ $meter['month'] }}</h2>
            <strong>{{ $money($used / 100) }} réservés sur {{ $money($budget / 100) }}</strong>
            <p>Le seuil mensuel du contrat sert aussi de plafond pour les réservations du groupe. Une tentative de raccordement réserve 200 centimes, chaque envoi, réception, réponse ou déclaration réserve 1 centime. Une opération incertaine reste provisionnée.</p>
            <p>Ces limites internes ne plafonnent pas la facture du fournisseur, notamment les arrivées externes. Les exercices sont gratuits.</p>
            <p>Contrat entier, estimation locale HT {{ $money($meter['estimate']) }} · volumes du relevé importé {{ $meter['statement']['imported'] ? $money($meter['statement']['cost']).' estimés HT' : 'indisponibles' }}.</p>
            <a href="{{ route('admin.einvoices',['rules'=>1]) }}#cost-rules">Consulter les relevés et ajuster le seuil →</a>
        </section></div>
        <div class="col-lg-6"><section class="card h-100 p-3">
            <h2 class="h5">Contrôles avant tout échange</h2>
            @foreach($flags as $key => $label)
                <div class="d-flex justify-content-between gap-2 mb-1"><span>{{ $label }}</span>
                    <span class="badge {{ ($modes[$key] ?? false) ? 'bg-warning text-dark' : 'bg-secondary' }}">{{ ($modes[$key] ?? false) ? 'Permis par le serveur' : 'Fermé' }}</span>
                </div>
            @endforeach
            <details class="mt-2"><summary>Preuves réelles des comptes ayant accepté</summary>
                <p>Les exercices ne valident jamais une transmission. Avant un essai réel, contrôlez l’identité, la destination, le consentement, le budget et l’existence d’une opération commerciale.</p>
                @forelse($proof as $label=>$total)<div>{{ $label }} · {{ $total }}</div>@empty<p>Aucun participant.</p>@endforelse
            </details>
        </section></div>
    </div>
    <h2 class="h4 mt-4">Suivi des participants</h2>
    <p>Un succès correspond à un encaissement confirmé ou à un avoir dans l’exercice. Une absence de progression depuis 72 h invite à vérifier une difficulté.</p>
    @forelse($rows as $item)
        @php
            $member = $users->get($item->user_id);
            $state = $member ? \App\Services\EInvoicing\PilotTrial::state($item,$member) : 'changed';
            $rights = json_decode($item->permissions,true);
        @endphp
        <article class="card p-3 mb-3">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                <h3 class="h5 text-break">Invitation {{ $item->id }} · #{{ $item->user_id }} · {{ $member?->company_name ?: 'Compte indisponible' }} · {{ $item->siret }}</h3>
                <span class="badge {{ $state === 'active' ? 'bg-success' : 'bg-secondary' }}">{{ \App\Services\EInvoicing\PilotTrial::STATES[$state] }}</span>
            </div>
            <p>Invitation {{ $date($item->invited_at) }} · Acceptation {{ $date($item->accepted_at) }} · Fin {{ $date($item->ends_at) }}</p>
            <p>Exercice · {{ $steps[$item->stage] ?? 'À revoir' }} · {{ $item->completed }} succès · {{ $item->incidents }} {{ $item->incidents === 1 ? 'incident simulé' : 'incidents simulés' }} · Dernière action {{ $date($item->played_at) }}</p>
            @if($item->feedback_at)
                <blockquote class="border-start border-primary ps-3 text-break"><strong>Avis {{ $item->rating }}/5</strong> · {{ $item->feedback ? \Illuminate\Support\Facades\Crypt::decryptString($item->feedback) : 'Sans commentaire' }}</blockquote>
            @endif
            @if($member && in_array($state,['active','paused','invited','changed'],true))
                <form method="post" action="{{ route('admin.einvoices.manage',$member->id) }}" class="d-flex gap-2 flex-wrap align-items-center mb-2">@csrf
                    <input type="hidden" name="revision" value="{{ $item->revision }}">
                    <label><input type="checkbox" name="confirm" required> Confirmer pour ce compte</label>
                    <button class="btn btn-outline-danger" name="action" value="{{ $state==='paused'?'resume':'pause' }}">{{ $state==='paused'?'Reprendre sans rétablir les droits':'Suspendre le pilote' }}</button>
                </form>
            @endif
            @if($state === 'active')
                <details>
                    <summary>Préparer les droits · {{ count($rights) }} prévus · {{ $money($item->reserved_cents/100) }} sur {{ $money($item->limit_cents/100) }}</summary>
                    <p>Ce plan ne suffit pas à autoriser les échanges. Il faut aussi une admission, une connexion vérifiée et une ouverture distincte par sens. Chaque révision ferme les autorisations précédentes.</p>
                    <form method="post" action="{{ route('admin.einvoices.manage',$member->id) }}">@csrf
                        <input type="hidden" name="revision" value="{{ $item->revision }}">
                        @foreach(\App\Services\EInvoicing\PilotTrial::SCOPES as $key=>$label)
                            <label class="me-3 mb-2"><input type="checkbox" name="permissions[]" value="{{ $key }}" @checked(in_array($key,$rights,true))> {{ $label }}</label>
                        @endforeach
                        <label class="d-block">Plafond pour tout l’essai, en centimes
                            <input type="number" class="form-control w-auto" min="{{ $item->reserved_cents }}" max="10000" name="limit_cents" required value="{{ $item->limit_cents }}">
                        </label>
                        <label class="d-block my-2"><input type="checkbox" name="confirm" required> J’ai vérifié le compte et les limites.</label>
                        <button class="btn btn-outline-primary" name="action" value="plan">Enregistrer le plan</button>
                    </form>
                </details>
            @endif
        </article>
    @empty
        <p>Aucune invitation. Vous pouvez préparer les essais sans contacter qui que ce soit.</p>
    @endforelse
    {{ $rows->links() }}
    <details class="card p-3"><summary>15 dernières décisions et réservations</summary>
        @foreach($events as $entry)
            <p>{{ $date($entry->created_at) }} · Invitation {{ $entry->trial_id }} · Compte #{{ $entry->actor_id }} · {{ $labels[$entry->action] ?? 'Décision' }} · {{ $money($entry->cents/100) }}</p>
        @endforeach
    </details>
</div>
@endsection
