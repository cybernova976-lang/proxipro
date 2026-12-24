@extends('admin.layouts.app')
@section('title','Facturation électronique')
@section('content')
<div class="container-fluid py-3">
    <h1 class="h3 fw-bold">Facturation électronique</h1>
    <a class="btn btn-primary my-2" href="{{ route('admin.einvoices.preparation') }}">Préparer un autre pilote</a>
    <a class="btn btn-outline-primary my-2" href="{{ route('admin.einvoices.economics') }}">Simuler les coûts et les marges</a>
    <p>Suivi de production · Les essais sont exclus des chiffres du pilote. Les clés et les factures restent confidentielles.</p>
    <div class="row g-3">
        @if($progress)
            <section class="col-12" aria-labelledby="publisher-title">
                <div class="card p-3 border-primary">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <h2 class="h5 mb-0" id="publisher-title">Pilote privé · {{ config('legal.entity_name') }}</h2>
                        @if($progress['connected'])<span class="badge bg-success">Raccordement vérifié</span>@endif
                    </div>
                    @if($progress['checkedAt'])
                        <small class="mb-2 text-muted">Dernière vérification de l’entreprise le {{ $progress['checkedAt']->timezone('Europe/Paris')->format('d/m/Y à H:i') }} (Paris).</small>
                    @endif
                    <p class="alert alert-info py-2" role="status">{{ $progress['next'] }}</p>
                    <div class="row g-2">
                        @foreach($progress['steps'] as $label => $ok)
                            <div class="col-12 col-lg-6"><div class="d-flex gap-2 align-items-start">
                                <span class="badge {{ $ok ? 'bg-success' : 'bg-light text-dark border' }}">{{ $ok ? 'Confirmé' : 'À vérifier' }}</span>
                                <span>{{ $label }}</span>
                            </div></div>
                        @endforeach
                    </div>
                    <h3 class="h6 border-top pt-3 mt-3">Échanges réels de l’entreprise</h3>
                    <dl class="row g-2 mb-2">
                        @foreach($progress['exchanges'] as $label => $status)
                            <div class="col-12 col-lg-6">
                                <dt class="fw-normal">{{ $label }}</dt>
                                <dd class="mb-0 fw-bold">{{ $status }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    <small class="text-muted">Une adresse active permet d’identifier l’entreprise. Seuls les échanges réels permettent de tester la livraison et la réception. Le représentant contrôle les originaux depuis son espace. Le résultat reste visible 24 h. Aucun autre compte n’est activé automatiquement.</small>
                </div>
            </section>
        @endif
        <section class="col-12" aria-labelledby="invoices-volume">
            <div class="card p-3">
                <h2 class="h5" id="invoices-volume">Usage de l’API · {{ $volume['month'] }}</h2>
                <div class="d-flex gap-3 flex-wrap">
                    <span>Dépôts confirmés <strong>{{ $volume['sent'] }}</strong></span>
                    <span>Originaux reçus <strong>{{ $volume['received'] }}</strong></span>
                    <span>Estimation du volume à 0,01 € HT par facture <strong>{{ number_format($volume['total'] / 100, 2, ',', ' ') }} € HT</strong></span>
                </div>
                <small class="mt-2 text-muted">Selon les événements enregistrés dans Prokejem. Les imports manuels et les essais sont exclus. Estimation au premier tarif, hors vérifications, dégressivité et minimum annuel. Le relevé SUPER PDP fait foi.</small>
                <a class="mt-2" href="https://www.superpdp.tech/tarifs/" target="_blank" rel="noopener noreferrer">Voir les tarifs de SUPER PDP ↗</a>
            </div>
        </section>
        <section class="col-12" aria-labelledby="archive-check">
            <div class="card p-3">
                <h2 class="h5" id="archive-check">Conservation des documents</h2>
                @if($archiveCheck)
                    @php
                        $checked = \Carbon\CarbonImmutable::parse($archiveCheck->checked_at, 'UTC')->setTimezone('Europe/Paris');
                    @endphp
                    <p class="mb-2">Contrôle du {{ $checked->format('d/m/Y à H\hi') }} · heure de Paris</p>
                    <div class="d-flex flex-wrap gap-3">
                        <span>Fichiers privés vérifiés <strong>{{ $archiveCheck->copies }}</strong></span>
                        <span>Originaux électroniques vérifiés <strong>{{ $archiveCheck->originals }}</strong></span>
                        <span>Copies manquantes <strong>{{ $archiveCheck->missing }}</strong></span>
                        <span>Échecs de lecture <strong>{{ $archiveCheck->failed }}</strong></span>
                    </div>
                    @if($archiveCheck->failed || $archiveCheck->missing)
                        <p role="alert" class="alert alert-danger mt-2">Vérifiez les journaux de conservation et la sauvegarde indépendante avant toute suppression. Un PDF généré ne remplace jamais un original électronique.</p>
                    @endif
                    @if($checked->lt(now()->subHours(36)))
                        <p role="alert" class="alert alert-warning mt-2">Dernier contrôle trop ancien. Vérifiez le planificateur.</p>
                    @endif
                @else
                    <p>Premier contrôle en attente.</p>
                @endif
                <small class="text-muted">Copie des PDF émis chaque heure, contrôle des fichiers chaque nuit. La restauration d’une sauvegarde se teste séparément.</small>
                <div class="mt-3 pt-3 border-top">
                    <h3 class="h6 fw-bold">Sauvegarde indépendante</h3>
                    @if(!$backup['configured'])
                        <p class="alert alert-warning py-2 px-3 mb-2"><strong>Stockage privé à configurer.</strong> La copie automatique hors de Railway est inactive.</p>
                    @elseif(!$backup['enabled'])
                        <p class="mb-1 text-danger">Sauvegarde automatique désactivée.</p>
                    @elseif(!$backup['latest'])
                        <p class="mb-1">Première sauvegarde en attente.</p>
                    @elseif(!$backup['latest']->finished_at)
                        @if(\Carbon\CarbonImmutable::parse($backup['latest']->started_at, 'UTC')->lt(now()->subHours(6)))
                            <p role="alert" class="mb-1 text-danger">Copie interrompue ou anormalement longue.</p>
                        @else
                            <p class="mb-1">Copie en cours de vérification.</p>
                        @endif
                    @elseif(!$backup['latest']->inventory)
                        <p role="alert" class="mb-1 text-danger">Dernière tentative en échec. Contrôlez le stockage et les fichiers sources.</p>
                    @endif
                    @if($last = $backup['success'])
                        @php
                            $copiedAt = \Carbon\CarbonImmutable::parse($last->finished_at, 'UTC')->setTimezone('Europe/Paris');
                        @endphp
                        <p class="mb-1">Dernière copie relue <strong class="d-inline-block">{{ $copiedAt->format('d/m/Y à H\hi') }} (Paris)</strong></p>
                        <div class="d-flex flex-wrap gap-2 column-gap-3 mb-2">
                            <span>Dossiers vérifiés <strong>{{ $last->documents }}</strong></span>
                            <span>Fichiers ajoutés <strong>{{ $last->added }}</strong></span>
                            <span>Volume vérifié <strong>{{ number_format($last->bytes / 1048576, 2, ',', ' ') }} Mio</strong></span>
                        </div>
                        @if($copiedAt->lt(now()->subHours(36)))
                            <p role="alert" class="text-danger mb-1">Aucune copie confirmée depuis plus de 36 heures.</p>
                        @endif
                    @endif
                    <small class="text-muted">Devis et factures conservés, originaux électroniques et journaux. Les justificatifs déposés séparément et les essais sont exclus.</small>
                </div>
            </div>
        </section>
        @if(array_sum($health))
            <section class="col-12" id="incidents">
                <div class="alert alert-warning mb-0">
                    <h2 class="h5">Pilote en production · Points à vérifier</h2>
                    <ul>
                        @foreach(array_filter($health) as $issue => $count)
                            <li>{{ $issue }} · <strong>{{ $count }}</strong></li>
                        @endforeach
                    </ul>
                    <p class="mb-0">Contrôlez les connexions ci-dessous. Pour un dépôt incertain, rapprochez le journal de l’entreprise et le compte SUPER PDP avant toute intervention. Ne renvoyez pas la facture.</p>
                </div>
            </section>
        @endif
        @if($sandbox)
            <section class="col-12" aria-labelledby="sandbox-title">
                <div class="card p-3 border-primary">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <h2 class="h5 mb-0" id="sandbox-title">Parcours de test SUPER PDP</h2>
                        <span class="badge bg-primary">Bac à sable</span>
                    </div>
                    <p class="text-muted">Ces résultats proviennent du journal de test. Ils n’activent aucun envoi réel.</p>
                    @if($sandbox['review'])
                        <p class="alert alert-warning">Vérifiez la vente fictive et ses derniers retours avant de poursuivre. Ne répétez pas le dépôt.</p>
                    @endif
                    <div class="row g-3">
                        @foreach(['sale' => 'Vente fictive', 'purchases' => 'Achats fictifs'] as $group => $title)
                            <div class="col-lg-6">
                                <h3 class="h6 fw-bold">{{ $title }}</h3>
                                <ul class="list-unstyled mb-0">
                                    @foreach($sandbox[$group] as $label => $ok)
                                        <li class="d-flex align-items-baseline gap-2 py-1">
                                            <i aria-hidden="true" class="fas {{ $ok ? 'fa-check-circle text-success' : 'fa-clock text-secondary' }}"></i>
                                            <span><span class="visually-hidden">{{ $ok ? 'Confirmé' : 'En attente' }}. </span>{{ $label }}
                                                @unless($ok)<small class="text-muted"> · À vérifier</small>@endunless
                                            </span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif
        <section class="col-lg-6"><div class="card h-100 p-3">
            <h2 class="h5">Connexion à SUPER PDP en production</h2>
            <p>{{ config('legal.entity_name') }} · SIREN {{ config('legal.registration_number') }} · <a href="https://www.superpdp.tech/app/contracts/list" target="_blank" rel="noopener noreferrer">Contrat API ↗</a></p>
            @if($verifiedAt)
                <p class="alert alert-success" role="status"><strong>Connexion de l’éditeur vérifiée</strong><br>
                    Application et SIREN confirmés le {{ $verifiedAt->setTimezone('Europe/Paris')->format('d/m/Y à H\hi') }} (Paris).</p>
            @elseif($checks['Application de production distincte'])
                <p class="alert alert-info">Accès configurés. Aucun contrôle réussi depuis 24 h avec ces identifiants.</p>
            @else
                <p>Configurez les identifiants de production sur le service web de Railway.</p>
            @endif
            @if($checks['Application de production distincte'] && $checks['Adresse de retour HTTPS'])
                <form method="post" action="{{ route('admin.einvoices.verify') }}" class="mb-2">
                    @csrf
                    <button class="btn btn-outline-primary" type="submit">Vérifier la connexion</button>
                </form>
                <small class="mb-3">Ce contrôle lit uniquement l’identité de l’éditeur. Chaque entreprise doit autoriser son propre accès. L’annuaire reste inchangé.</small>
            @endif
            @foreach($checks as $name=>$ok)<div class="d-flex justify-content-between gap-2 border-top py-2">{{ $name }} <strong class="{{ $ok?'text-success':'text-secondary' }}">{{ $ok?'Configuré':'À préparer' }}</strong></div>@endforeach
            <details class="mt-2">
                <summary>Préparer l’accès des entreprises</summary>
                <p class="mt-2">Vérifiez le contrat et le mandat avant de sélectionner les pilotes. Contrôlez l’adresse de retour dans l’<a href="https://www.superpdp.tech/app/applications" target="_blank" rel="noopener noreferrer">application confidentielle</a>.</p>
                <code class="text-break">{{ $callback }}</code>
            </details>
        </div></section>
        <section class="col-lg-6"><div class="card h-100 p-3">
            <h2 class="h5">Fonctions du pilote</h2>
            @foreach($modes as $name=>$on)<div class="d-flex justify-content-between gap-2 border-top py-2">{{ $name }} <strong class="{{ $on?'text-success':'text-secondary' }}">{{ $on?'Ouverte':'Fermée' }}</strong></div>@endforeach
            <p class="mt-3">Entreprises vérifiées lors du dernier contrôle · <b>{{ $connected }}</b></p>
            <p>Demandes sans retour confirmé · <b>{{ $pending }}</b></p>
            <p>Avant toute reprise, contrôler le journal avec l’entreprise. Ne pas répéter un envoi incertain.</p>
        </div></section>
        <section class="col-12" id="pilotes"><div class="card p-3">
            <h2 class="h5">Accès des entreprises pilotes · {{ $pilots->total() }}</h2>
            <p class="mb-2">Seuls les comptes sélectionnés sur le serveur figurent ici. Lever une suspension ne valide aucune identité et n’ouvre aucune fonction fermée.</p>
            @forelse($pilots as $pilot)
                @php
                    $last = $decisions->get($pilot->id);
                    $paused = $last?->decision === 'pause';
                @endphp
                <div class="border-top py-3">
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <strong>{{ $pilot->company_name ?: 'Entreprise à compléter' }} · Compte n° {{ $pilot->id }}</strong>
                        <span class="badge {{ $paused ? 'bg-warning text-dark' : 'bg-secondary' }}">{{ $paused ? 'Suspendu' : 'Sélectionné' }}</span>
                        <span class="badge bg-light text-dark border">{{ \App\Services\EInvoicing\PartnerAccess::verificationOnly($pilot) ? 'Vérification seule' : 'Échanges selon les fonctions ouvertes' }}</span>
                    </div>
                    @if($last)
                        <small class="d-block text-muted mt-1">{{ $paused ? 'Suspension' : 'Suspension levée' }} le {{ \Illuminate\Support\Carbon::parse($last->created_at)->timezone('Europe/Paris')->format('d/m/Y à H:i') }} (Paris) @if($last->actor_id) · Admin n° {{ $last->actor_id }} @endif</small>
                    @endif
                    <details class="mt-2">
                        <summary class="text-primary">{{ $paused ? 'Lever la suspension' : 'Suspendre l’accès du compte' }}</summary>
                        <p class="my-2">La suspension bloque les échanges depuis Prokejem. Les copies et la révocation restent accessibles. Seule l’entreprise peut réactiver sa relève automatique.</p>
                        <form method="post" action="{{ route('admin.einvoices.pilot', $pilot->id) }}">
                            @csrf
                            <input type="hidden" name="previous" value="{{ $last?->id ?? 0 }}">
                            <input type="hidden" name="decision" value="{{ $paused ? 'resume' : 'pause' }}">
                            <label class="d-block mb-2"><input type="checkbox" name="confirm" required> Je confirme pour le compte n° {{ $pilot->id }}.</label>
                            <button class="btn {{ $paused ? 'btn-primary' : 'btn-outline-danger' }}">{{ $paused ? 'Lever la suspension' : 'Suspendre l’accès' }}</button>
                        </form>
                    </details>
                </div>
            @empty
                <small class="text-muted">Aucun compte sélectionné.</small>
            @endforelse
            {{ $pilots->withQueryString()->fragment('pilotes')->links() }}
        </div></section>
        <section class="col-12"><div class="card p-3">
            <h2 class="h5">Retours du pilote en production</h2>
            <p>Chaque ligne compte les factures distinctes depuis le début du pilote. Un dépôt seul ne garantit pas la livraison. Un envoi déclaré par le partenaire ne garantit pas son acceptation fiscale.</p>
            @foreach($evidence as $name=>$count)
                <div class="d-flex justify-content-between gap-2 border-top py-2"><span>{{ $name }}</span><strong>{{ $count }}</strong></div>
            @endforeach
            <details class="mt-2"><summary>Comment valider les échanges réels ?</summary>
                <ol class="mt-2">
                    <li>Obtenir l’accord des deux entreprises et vérifier leurs adresses de réception. Commencer par une relève contrôlée.</li>
                    <li>Pour une vente effective, rapprocher numéro, montant et original des deux côtés. Vérifier les retours 202 ou 203.</li>
                    <li>Vérifier les réponses avec le fournisseur. Un refus exige un motif réel. Garder les scénarios fictifs en environnement de test.</li>
                    <li>Rapprocher chaque déclaration de la période et des encaissements constatés. Contrôler les retours fiscaux avant de conclure.</li>
                </ol>
            </details>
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
