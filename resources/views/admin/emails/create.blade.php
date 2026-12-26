@extends('admin.layouts.app')
@section('adminParent', 'admin.emails.index')
@section('title', 'Studio e-mail')
@section('content')
<h1 class="h3 fw-bold">Studio e-mail Prokejem</h1>
<p class="text-muted">Composez votre message, placez vos photos et choisissez vos destinataires.</p>
@php
    $isService = $emailType === \App\Support\ManagedEmailAudience::SERVICE;
    $isOffer = $emailType === \App\Support\ManagedEmailAudience::OFFERS;
@endphp
<section class="card border-0 shadow-sm mb-4" aria-labelledby="email-nature"><div class="card-body">
<h2 class="h5" id="email-nature">Nature du message</h2>
<div class="btn-group flex-wrap mb-2" role="group" aria-label="Nature du message">
<a class="btn {{ $isService || $isOffer ? 'btn-outline-secondary' : 'btn-primary' }}" href="{{ route('admin.emails.create') }}" @if(! $isService && ! $isOffer) aria-current="true" @endif>Newsletter</a>
<a class="btn {{ $isOffer ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ route('admin.emails.create', ['type' => 'offers']) }}" @if($isOffer) aria-current="true" @endif>Offres Prokejem</a>
<a class="btn {{ $isService ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ route('admin.emails.create', ['type' => 'service']) }}" @if($isService) aria-current="true" @endif>Message de service</a>
</div>
@if($isService)
<p class="small mb-2"><strong>Message de service.</strong> Il informe sur le fonctionnement de la plateforme (ouverture, mode d’emploi, changement de règles) et part à tous les comptes actifs. Il ne doit contenir aucun argument de vente : le comparatif des offres y est refusé.</p>
@elseif($isOffer)
<p class="small mb-2">Les promotions et comparatifs sont réservés aux personnes qui ont accepté de recevoir les offres Prokejem.</p>
@else
<p class="small mb-2">Partagez vos conseils et actualités avec les abonnés à la newsletter. Pour une promotion, choisissez « Offres Prokejem ».</p>
@endif
<p class="small text-muted mb-1">Partir d’un modèle :</p>
<ul class="small mb-0">
@foreach($templates as $key => $model)
<li><a href="{{ route('admin.emails.create', ['modele' => $key]) }}">{{ $model['label'] }}</a> — @if(($model['preselect'] ?? null) === \App\Support\LaunchEmailTemplates::PRESELECT_WITHOUT_TRADE) message de service, prestataires sans métier présélectionnés @else {{ $model['type'] === \App\Support\ManagedEmailAudience::SERVICE ? 'message de service, tous les comptes actifs' : ($model['type'] === 'offers' ? 'offres Prokejem, inscrits uniquement' : 'newsletter, inscrits uniquement') }} @endif</li>
@endforeach
</ul>
</div></section>
@if($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form action="{{ route('admin.emails.store') }}" method="POST" enctype="multipart/form-data" id="composer">
@csrf
<input type="hidden" name="type" value="{{ $emailType }}">
<div class="row g-4"><div class="col-xl-6">
<section class="card border-0 shadow-sm mb-3"><div class="card-body">
<h2 class="h5">1. Votre message</h2>
@foreach(['subject'=>'Objet du message', 'eyebrow'=>'Sur-titre (facultatif)', 'headline'=>'Grand titre'] as $name=>$label)
<label for="{{ $name }}" class="form-label mt-3">{{ $label }}</label><input id="{{ $name }}" name="{{ $name }}" class="form-control" maxlength="255" value="{{ old($name, $template[$name] ?? '') }}" @if($name !== 'eyebrow') required @endif>
@endforeach
@include('admin.emails.blocks')
</div></section>
<section class="card border-0 shadow-sm"><div class="card-body">
<h2 class="h5">2. Vos destinataires</h2>
@if($isService)
<p class="small text-muted">{{ $recipients->count() }} comptes actifs avec une adresse vérifiée, quelles que soient leurs préférences de newsletter.@if($unverifiedCount > 0) {{ $unverifiedCount }} {{ $unverifiedCount > 1 ? 'comptes actifs n’ont pas confirmé leur adresse et ne sont pas joignables' : 'compte actif n’a pas confirmé son adresse et n’est pas joignable' }}.@endif</p>
@else
<p class="small text-muted">{{ $recipients->count() }} comptes actifs avec une adresse vérifiée, inscrits {{ $isOffer ? 'aux offres Prokejem' : 'à la newsletter' }} et autorisant les e-mails.</p>
@endif
<input type="hidden" name="audience" id="audience" value="selected">
@php
    $recipientFilters = [
        'tous' => ['Tous', $recipients->count()],
        'particuliers' => ['Particuliers', $recipients->count() - $professionalCount],
        'professionnels' => ['Professionnels', $professionalCount],
        'sans-metier' => ['Prestataires sans métier', count($withoutTradeIds)],
    ];
@endphp
<div class="btn-group flex-wrap mb-3" role="group" aria-label="Trier les destinataires">
@foreach($recipientFilters as $filter => [$label, $total])
<button type="button" class="btn btn-outline-secondary {{ $filter === $initialFilter ? 'active' : '' }}" data-recipient-filter="{{ $filter }}" aria-pressed="{{ $filter === $initialFilter ? 'true' : 'false' }}">{{ $label }} <span class="badge bg-light text-dark border ms-1" data-joignables="{{ $filter }}">{{ $total }}</span></button>
@endforeach
</div>
<div class="d-flex flex-wrap gap-2 mb-3"><button type="button" id="selectAll" class="btn btn-sm btn-outline-primary">Sélectionner la liste affichée</button><button type="button" id="selectNone" class="btn btn-sm btn-outline-secondary">Tout désélectionner</button></div>
<label for="recipientSearch" class="visually-hidden">Rechercher un destinataire</label><input id="recipientSearch" class="form-control mb-2" placeholder="Rechercher un nom ou une adresse">
<div style="max-height:280px;overflow:auto" id="recipientList" data-initial-filter="{{ $initialFilter }}">
@foreach($recipients as $recipient)
@php $isProfessional = $recipient->isRegisteredAsProfessional(); @endphp
<label class="recipient d-flex gap-2 border-bottom py-2" data-sans-metier="{{ in_array($recipient->id, $withoutTradeIds, true) ? '1' : '0' }}" data-type="{{ $isProfessional ? 'professionnels' : 'particuliers' }}"><input type="checkbox" name="recipients[]" value="{{ $recipient->id }}" @checked(in_array($recipient->id, old('recipients', $preselectedIds)))><span style="overflow-wrap:anywhere">{{ $recipient->name }}@if($isProfessional) <span class="badge bg-light text-dark border ms-1">Professionnel</span>@endif<small class="d-block text-muted">{{ $recipient->email }}</small></span></label>
@endforeach
<p class="small text-muted py-3 mb-0 d-none" id="recipientEmpty">Aucun compte joignable dans cette liste.</p>
</div>
<p class="mt-3 fw-bold" id="selectionCount" aria-live="polite"></p>
<button class="btn btn-primary w-100" type="submit">Préparer les e-mails pour validation</button>
<p class="small text-muted mt-2 mb-0">Rien ne part à cette étape. Chaque destinataire reçoit un message individuel après votre validation dans la file d’envoi, message par message ou pour tout le lot.</p>
</div></section></div>
<div class="col-xl-6"><section class="card border-0 shadow-sm" style="position:sticky;top:var(--admin-bar-offset)"><div class="card-header bg-white d-flex justify-content-between align-items-center"><strong>Aperçu instantané</strong><button type="button" class="btn btn-sm btn-outline-secondary" id="mobilePreview">Vue mobile</button></div><div style="background:#f3f6fb;padding:12px;overflow:auto"><iframe id="preview" title="Aperçu du message" sandbox="allow-same-origin" style="display:block;width:100%;height:800px;border:0;margin:auto;background:white"></iframe></div></section></div>
</div></form>
<script defer src="{{ asset('js/admin-email-recipients.js') }}?v={{ filemtime(public_path('js/admin-email-recipients.js')) }}"></script>
<script>
(() => {
 document.getElementById('mobilePreview').onclick=event=>{const preview=document.getElementById('preview');const mobile=!preview.style.maxWidth;preview.style.maxWidth=mobile?'390px':'';event.target.textContent=mobile?'Vue ordinateur':'Vue mobile';};
})();
</script>
@endsection
