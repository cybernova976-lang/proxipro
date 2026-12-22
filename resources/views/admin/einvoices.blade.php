@extends('admin.layouts.app')
@section('title','Facturation électronique')
@section('content')
<div class="container-fluid py-3">
    <h1 class="h3 fw-bold">Facturation électronique</h1>
    <p>Suivi de production · Les essais sont exclus. Cette page ne donne aucun accès aux clés ou au contenu des factures.</p>
    <div class="row g-3">
        <section class="col-lg-6"><div class="card h-100 p-3">
            <h2 class="h5">Préparer l’accès à SUPER PDP</h2>
            <p>1. <a href="https://www.superpdp.tech/app/companies/create" target="_blank" rel="noopener noreferrer">Ajouter {{ config('legal.entity_name') }}</a> avec le SIREN <b>{{ config('legal.registration_number') }}</b>, confirmer le représentant légal et son identité, puis examiner le <a href="https://www.superpdp.tech/app/contracts/list" target="_blank" rel="noopener noreferrer">contrat API</a>.</p>
            <p>2. Créer une application confidentielle pour l’entreprise vérifiée. Indiquer cette URL de retour.</p>
            <code class="text-break mb-3">{{ $callback }}</code>
            <p>3. Configurer les accès privés sur Railway, puis contrôler le pilote.</p>
            @foreach($checks as $name=>$ok)<div class="d-flex justify-content-between gap-2 border-top py-2">{{ $name }} <strong class="{{ $ok?'text-success':'text-secondary' }}">{{ $ok?'Configuré':'À préparer' }}</strong></div>@endforeach
            <small>Les contrôles locaux ne confirment ni les droits du contrat ni la validité des identifiants.</small>
        </div></section>
        <section class="col-lg-6"><div class="card h-100 p-3">
            <h2 class="h5">Fonctions du pilote</h2>
            @foreach($modes as $name=>$on)<div class="d-flex justify-content-between gap-2 border-top py-2">{{ $name }} <strong class="{{ $on?'text-success':'text-secondary' }}">{{ $on?'Ouverte':'Fermée' }}</strong></div>@endforeach
            <p class="mt-3">Entreprises vérifiées lors du dernier contrôle · <b>{{ $connected }}</b></p>
            <p>Demandes sans retour confirmé · <b>{{ $pending }}</b></p>
            <p>Avant toute reprise, contrôler le journal avec l’entreprise. Ne pas répéter un envoi incertain.</p>
        </div></section>
        <section class="col-12"><div class="card p-3">
            <h2 class="h5">Connexions à vérifier · {{ $incidents->total() }}</h2>
            @forelse($incidents as $item)
                <div class="d-flex flex-wrap gap-3 border-top py-2">
                    <b>Compte n° {{ $item->user_id }}</b>
                    <span>{{ $item->disabled_at?'Accès suspendu':($item->failures?'Relève interrompue':'Relève en attente') }}</span>
                    <span>Dernière réussite · {{ $item->synced_at?->timezone('Europe/Paris')->format('d/m/Y H:i') ?? 'Aucune' }}</span>
                    @if($item->retry_at && !$item->disabled_at)<span>Reprise possible dès le {{ $item->retry_at->timezone('Europe/Paris')->format('d/m/Y H:i') }} (Paris)</span>@endif
                </div>
            @empty<p>Aucun incident de connexion signalé.</p>@endforelse
            {{ $incidents->links() }}
        </div></section>
    </div>
</div>
@endsection
