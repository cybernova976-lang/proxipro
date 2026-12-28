@extends('admin.layouts.app')

@section('title', 'Utilisation réelle')

@push('page-styles')
    <link rel="stylesheet" href="{{ asset('css/admin-section-tabs.css') }}?v={{ filemtime(public_path('css/admin-section-tabs.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin-usage.css') }}?v={{ filemtime(public_path('css/admin-usage.css')) }}">
    <script defer src="{{ asset('js/admin-section-tabs.js') }}?v={{ filemtime(public_path('js/admin-section-tabs.js')) }}"></script>
@endpush

@section('content')
@php
    $number = fn ($value) => number_format($value, 0, ',', ' ');
    $dates = ['period' => $preset];
    if ($preset === 'custom') {
        $dates += ['from' => $start->toDateString(), 'to' => $end->toDateString()];
    }
    $toolsPeriod = in_array($preset, ['1', '7', '30', '90'], true) ? $preset : '30';
@endphp
<div class="usage-report admin-tabbed">
    <div class="security-heading">
        <h1 class="h3 fw-bold mb-1"><i class="fas fa-chart-line text-primary me-2"></i>Utilisation réelle</h1>
        <p class="mb-0">@if($period === 1)Le {{ $start->format('d/m/Y') }}@else Du {{ $start->format('d/m/Y') }} au {{ $end->format('d/m/Y') }}@endif</p>
    </div>
    @include('admin.partials.section-tabs', [
        'label' => 'Rubriques de l’utilisation réelle',
        'sections' => [
            'apercu' => ['overview', 'Vue d’ensemble', 'Aperçu'],
            'pages' => ['pages', 'Pages visitées', 'Pages visitées'],
        ],
    ])
    <div class="admin-tab-content">
        <div class="usage-filters">
            <nav aria-label="Période analysée">
                @foreach([1 => 'Aujourd’hui', 'yesterday' => 'Hier', 7 => '7 jours', 30 => '30 jours', 90 => '90 jours'] as $days => $label)
                    <a data-keep-panel href="{{ route('admin.usage', ['period' => $days, 'space' => $space]) }}"
                       @if($preset === (string) $days) aria-current="true" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            <details @if($preset === 'custom' || $dateError) open @endif>
                <summary>Période personnalisée</summary>
                <form method="get" action="{{ route('admin.usage') }}" data-keep-panel>
                    <input type="hidden" name="period" value="custom">
                    <input type="hidden" name="space" value="{{ $space }}">
                    @foreach(['from' => ['Du', $start], 'to' => ['Au', $end]] as $field => [$label, $date])
                        <label>{{ $label }}
                            <input type="date" class="form-control" required name="{{ $field }}" min="{{ $earliest->toDateString() }}"
                                   max="{{ $today->toDateString() }}" value="{{ $date->toDateString() }}">
                        </label>
                    @endforeach
                    <button class="btn btn-primary" type="submit">Appliquer</button>
                </form>
                @if($dateError)<p role="alert" class="text-danger mt-2 mb-0">{{ $dateError }}</p>@endif
            </details>
        </div>

<section id="apercu">
<div class="alert alert-info border-0 shadow-sm mb-4">
    <div class="d-flex gap-3">
        <i class="fas fa-shield-alt fs-4 mt-1"></i>
        <div>
            <strong>Mesure interne et agrégée.</strong>
            Aucun compte, adresse IP, user-agent complet, recherche, message ou paramètre d’URL n’est conservé dans ces statistiques.
            Les données de fréquentation commencent à s’accumuler à partir de l’activation de cette fonctionnalité.
        </div>
    </div>
</div>

<div class="usage-kpi-grid mb-4">
    <a class="usage-kpi text-decoration-none" href="{{ route('admin.usage', $dates) }}#pages">
        <span class="usage-kpi-icon bg-primary-subtle text-primary"><i class="fas fa-eye"></i></span>
        <div><strong>{{ $number($summary['page_views']) }}</strong><span>Pages vues · Voir le détail →</span></div>
    </a>
    <div class="usage-kpi">
        <span class="usage-kpi-icon bg-success-subtle text-success"><i class="fas fa-door-open"></i></span>
        <div><strong>{{ number_format($summary['sessions']) }}</strong><span>Sessions quotidiennes hors Outils</span></div>
    </div>
    <div class="usage-kpi">
        <span class="usage-kpi-icon bg-info-subtle text-info"><i class="fas fa-mobile-alt"></i></span>
        <div><strong>{{ number_format($summary['pwa_page_views']) }}</strong><span>Vues dans l’application ({{ $summary['pwa_share'] }} %)</span></div>
    </div>
    <div class="usage-kpi">
        <span class="usage-kpi-icon bg-warning-subtle text-warning"><i class="fas fa-download"></i></span>
        <div><strong>{{ number_format($summary['pwa_installs']) }}</strong><span>Installations détectées</span></div>
    </div>
    <div class="usage-kpi">
        <span class="usage-kpi-icon bg-danger-subtle text-danger"><i class="fas fa-bell"></i></span>
        <div><strong>{{ number_format($summary['push_devices']) }}</strong><span>Appareils avec notifications</span></div>
    </div>
    <div class="usage-kpi">
        <span class="usage-kpi-icon bg-secondary-subtle text-secondary"><i class="fas fa-users"></i></span>
        <div><strong>{{ number_format($summary['push_users']) }}</strong><span>Comptes joignables par notification</span></div>
    </div>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white border-0 pt-4 px-4">
        <h2 class="h5 fw-bold mb-1"><i class="fas fa-bullhorn text-primary me-2"></i>Tunnel de publication des demandes</h2>
        <p class="small text-muted mb-0">Le taux de publication est indicatif : il compare les vues agrégées du formulaire aux demandes réellement créées sur la période.</p>
    </div>
    <div class="card-body px-4 pb-4">
        <div class="demand-funnel-grid">
            <div>
                <span>Ouvertures du formulaire</span>
                <strong>{{ number_format($summary['demand_starts']) }}</strong>
                <small>Formulaire de demande</small>
            </div>
            <div>
                <span>Demandes publiées</span>
                <strong>{{ number_format($summary['demand_publications']) }}</strong>
                <small>{{ $summary['demand_completion_rate'] !== null ? $summary['demand_completion_rate'].' % des ouvertures' : 'Taux disponible après les premières vues' }}</small>
            </div>
            <div>
                <span>Avec au moins une proposition</span>
                <strong>{{ number_format($summary['demands_with_proposal']) }}</strong>
                <small>{{ $summary['demand_proposal_rate'] !== null ? $summary['demand_proposal_rate'].' % des demandes' : 'Aucune demande sur la période' }}</small>
            </div>
            <div>
                <span>Délai médian avant 1re proposition</span>
                <strong>
                    @if($summary['median_first_proposal_minutes'] === null)
                        —
                    @elseif($summary['median_first_proposal_minutes'] < 60)
                        {{ $summary['median_first_proposal_minutes'] }} min
                    @else
                        {{ intdiv($summary['median_first_proposal_minutes'], 60) }} h {{ $summary['median_first_proposal_minutes'] % 60 }}
                    @endif
                </strong>
                <small>Demandes ayant reçu une proposition</small>
            </div>
            <div>
                <span>Première proposition en 24 h</span>
                <strong>{{ $summary['demand_proposal_rate_24h'] === null ? '—' : number_format($summary['demand_proposal_rate_24h'], 1, ',', ' ').' %' }}</strong>
                <small>
                    @if($summary['demands_observed_24h'])
                        {{ $summary['demands_answered_24h'] }} sur {{ $summary['demands_observed_24h'] }} demandes observées
                    @else
                        Aucune demande observée sur 24 h complètes
                    @endif
                </small>
            </div>
        </div>
        <p class="small text-muted mt-2">Seules les demandes de services publiques sont comptées. Le taux à 24 h mesure les demandes ayant reçu au moins une proposition dans les 24 heures suivant leur création. Les demandes plus récentes sont exclues de ce taux.</p>

        <div class="journey-measure mt-4">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                <div>
                    <h3 class="h6 fw-bold mb-1">Passage étape par étape</h3>
                    <p class="small text-muted mb-0">Chaque étape est comptée au maximum une fois par visite du formulaire. L’écart avec l’étape suivante indique une perte observée, pas un utilisateur unique abandonné.</p>
                </div>
                <div class="journey-resume-badges">
                    <span><strong>{{ number_format($summary['demand_auth_redirects']) }}</strong> passages vers la connexion</span>
                    <span><strong>{{ number_format($summary['demand_draft_resumes']) }}</strong> brouillons repris</span>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table align-middle journey-table mb-2">
                    <thead>
                        <tr>
                            <th>Étape</th>
                            <th class="text-end">Affichages</th>
                            <th class="text-end">Invités</th>
                            <th class="text-end">Connectés</th>
                            <th class="text-end">Erreurs</th>
                            <th class="text-end">Vers l’étape suivante</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($demandJourney as $journeyStep)
                            <tr>
                                <td><span class="journey-step-number">{{ $journeyStep['step'] }}</span><strong>{{ $journeyStep['label'] }}</strong></td>
                                <td class="text-end fw-bold">{{ number_format($journeyStep['views']) }}</td>
                                <td class="text-end">{{ number_format($journeyStep['guest_views']) }}</td>
                                <td class="text-end">{{ number_format($journeyStep['member_views']) }}</td>
                                <td class="text-end {{ $journeyStep['errors'] > 0 ? 'text-danger fw-bold' : 'text-muted' }}">{{ number_format($journeyStep['errors']) }}</td>
                                <td class="text-end">
                                    {{ $journeyStep['next_rate'] !== null ? $journeyStep['next_rate'].' %' : '—' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @php($journeyDeviceTotal = (int) $demandJourneyDevices->sum())
            <p class="small text-muted mb-0">
                Appareils sur ces étapes :
                <strong>{{ number_format($demandJourneyDevices->get('mobile', 0)) }}</strong> mobile,
                <strong>{{ number_format($demandJourneyDevices->get('tablet', 0)) }}</strong> tablette,
                <strong>{{ number_format($demandJourneyDevices->get('desktop', 0)) }}</strong> ordinateur
                ({{ number_format($journeyDeviceTotal) }} affichages d’étape).
            </p>
            @include('admin.partials.usage-guided-journey')
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-xl-8">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white border-0 pt-4 px-4">
                <h2 class="h5 fw-bold mb-1">Évolution quotidienne</h2>
                <p class="small text-muted mb-0">Pages vues, sessions et utilisation de l’application installée.</p>
            </div>
            <div class="card-body px-4">
                @php($maxDailyViews = max(1, (int) $dailyUsage->max('page_views')))
                <div class="usage-bars {{ $period > 30 ? 'usage-bars-long' : '' }}" aria-label="Graphique de fréquentation quotidienne">
                    @foreach($dailyUsage as $day)
                        <div class="usage-bar-day" title="{{ $day['date']->format('d/m') }} : {{ $day['page_views'] }} pages, {{ $day['sessions'] }} sessions">
                            <div class="usage-bar-stack">
                                <span class="usage-bar usage-bar-pwa" style="height: {{ min(100, round(($day['pwa_views'] / $maxDailyViews) * 100)) }}%"></span>
                                <span class="usage-bar usage-bar-pages" style="height: {{ min(100, round(($day['page_views'] / $maxDailyViews) * 100)) }}%"></span>
                            </div>
                            <small>{{ $period <= 30 || $loop->iteration % 7 === 1 ? $day['date']->format('d/m') : '' }}</small>
                        </div>
                    @endforeach
                </div>
                <div class="d-flex flex-wrap gap-3 small mt-3">
                    <span><i class="usage-legend bg-primary"></i> Pages vues</span>
                    <span><i class="usage-legend bg-info"></i> Vues PWA</span>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white border-0 pt-4 px-4">
                <h2 class="h5 fw-bold mb-1">Appareils</h2>
                <p class="small text-muted mb-0">Répartition des pages vues.</p>
            </div>
            <div class="card-body px-4">
                @php($deviceTotal = max(1, (int) $deviceBreakdown->sum()))
                @foreach(['mobile' => ['Mobile', 'fa-mobile-alt', 'primary'], 'tablet' => ['Tablette', 'fa-tablet-alt', 'info'], 'desktop' => ['Ordinateur', 'fa-desktop', 'secondary']] as $key => [$label, $icon, $color])
                    @php($value = (int) $deviceBreakdown->get($key, 0))
                    <div class="mb-4">
                        <div class="d-flex justify-content-between mb-2">
                            <span><i class="fas {{ $icon }} text-{{ $color }} me-2"></i>{{ $label }}</span>
                            <strong>{{ number_format($value) }}</strong>
                        </div>
                        <div class="progress" style="height: 9px;">
                            <div class="progress-bar bg-{{ $color }}" style="width: {{ round(($value / $deviceTotal) * 100, 1) }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white border-0 pt-4 px-4">
                <h2 class="h5 fw-bold mb-0">Fréquentation par espace</h2>
            </div>
            <div class="card-body px-4">
                @foreach($spaces as $id => $label)
                    @continue($id === 'all')
                    <a class="usage-shortcut" href="{{ route('admin.usage', $dates + ['space' => $id]) }}#pages">
                        {{ $label }} <strong>{{ $number($totals[$id]) }} {{ $totals[$id] > 1 ? 'vues' : 'vue' }} →</strong>
                    </a>
                @endforeach
                <a class="d-block mt-3" href="{{ route('admin.tools', ['period' => $toolsPeriod, 'cumul' => 1]) }}">Statistiques de Prokejem Outils →</a>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white border-0 pt-4 px-4">
                <h2 class="h5 fw-bold mb-1">Actions métier</h2>
                <p class="small text-muted mb-0">Calculées depuis les données fonctionnelles existantes, sans duplication.</p>
            </div>
            <div class="card-body">
                <div class="business-grid">
                    <div><strong>{{ number_format($businessStats['registrations']) }}</strong><span>Inscriptions</span></div>
                    <div><strong>{{ number_format($businessStats['ads']) }}</strong><span>Annonces publiées</span></div>
                    <div><strong>{{ number_format($businessStats['messages']) }}</strong><span>Messages envoyés</span></div>
                    <div><strong>{{ number_format($businessStats['proposals']) }}</strong><span>Propositions</span></div>
                    <div><strong>{{ number_format($businessStats['orders']) }}</strong><span>Commandes créées</span></div>
                    <div><strong>{{ number_format($businessStats['paid_orders']) }}</strong><span>Commandes payées</span></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body p-4 d-flex flex-wrap justify-content-between gap-3 align-items-center">
        <div>
            <h2 class="h6 fw-bold mb-1">Conservation et portée</h2>
            <p class="small text-muted mb-0">Une session est comptée au maximum une fois par jour. Les compteurs agrégés sont automatiquement supprimés après 25 mois.</p>
        </div>
        <span class="badge bg-success-subtle text-success px-3 py-2"><i class="fas fa-check-circle me-1"></i>Aucune donnée sensible collectée</span>
    </div>
</div>

</section>
        @include('admin.partials.usage-pages')
    </div>
</div>
<style>
.bg-primary-subtle { background:rgba(13,110,253,.12) !important; }
.bg-success-subtle { background:rgba(25,135,84,.12) !important; }
.bg-info-subtle { background:rgba(13,202,240,.14) !important; }
.bg-warning-subtle { background:rgba(255,193,7,.18) !important; }
.bg-danger-subtle { background:rgba(220,53,69,.12) !important; }
.bg-secondary-subtle { background:rgba(108,117,125,.12) !important; }
.usage-kpi-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:16px; }
.usage-kpi { display:flex; align-items:center; gap:14px; padding:18px; border-radius:14px; background:#fff; box-shadow:0 2px 12px rgba(15,23,42,.06); }
.usage-kpi-icon { width:46px; height:46px; border-radius:12px; display:grid; place-items:center; flex:0 0 auto; font-size:1.1rem; }
.usage-kpi strong { display:block; font-size:1.45rem; line-height:1.1; color:#0f172a; }
.usage-kpi span { color:#64748b; font-size:.82rem; }
.usage-bars { height:240px; display:flex; align-items:flex-end; gap:5px; overflow-x:auto; padding:12px 2px 0; border-bottom:1px solid #e2e8f0; }
.usage-bar-day { min-width:18px; flex:1 0 18px; height:100%; display:flex; flex-direction:column; justify-content:flex-end; align-items:center; }
.usage-bar-stack { width:100%; height:200px; display:flex; align-items:flex-end; justify-content:center; position:relative; }
.usage-bar { position:absolute; bottom:0; border-radius:5px 5px 0 0; min-height:2px; }
.usage-bar-pages { width:75%; background:#4f46e5; opacity:.78; }
.usage-bar-pwa { width:36%; background:#06b6d4; z-index:2; }
.usage-bar-day small { font-size:.62rem; color:#94a3b8; min-height:20px; margin-top:5px; white-space:nowrap; }
.usage-legend { width:10px; height:10px; border-radius:3px; display:inline-block; margin-right:5px; }
.demand-funnel-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(155px,1fr)); gap:14px; }
.demand-funnel-grid > div { padding:16px; border:1px solid #dbeafe; border-radius:14px; background:linear-gradient(145deg,#f8fbff,#fff); }
.demand-funnel-grid span, .demand-funnel-grid small { display:block; color:#64748b; }
.demand-funnel-grid span { font-size:.8rem; font-weight:700; }
.demand-funnel-grid strong { display:block; margin:6px 0 4px; color:#0f172a; font-size:1.45rem; }
.demand-funnel-grid small { font-size:.72rem; line-height:1.35; }
.journey-measure { padding-top:20px; border-top:1px solid #e2e8f0; }
.journey-resume-badges { display:flex; flex-wrap:wrap; gap:8px; }
.journey-resume-badges span { padding:8px 11px; border-radius:999px; background:#eff6ff; color:#1e40af; font-size:.75rem; }
.journey-step-number { display:inline-grid; place-items:center; width:27px; height:27px; margin-right:9px; border-radius:50%; background:#dbeafe; color:#1d4ed8; font-size:.75rem; font-weight:800; }
.journey-table th { color:#64748b; font-size:.72rem; white-space:nowrap; }
.journey-table td { font-size:.82rem; }
.business-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:14px; }
.business-grid div { padding:18px 12px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; text-align:center; }
.business-grid strong { display:block; font-size:1.35rem; color:#0f172a; }
.business-grid span { font-size:.78rem; color:#64748b; }
@media (max-width: 991.98px) { .usage-kpi-grid, .demand-funnel-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } }
@media (max-width: 575.98px) {
    .usage-kpi-grid, .demand-funnel-grid, .business-grid { grid-template-columns:1fr; }
    .usage-kpi { padding:15px; }
    /* Les 30 jours tiennent dans l'écran : barres plus fines, une date sur cinq. */
    .usage-bars { height:210px; gap:2px; overflow-x:hidden; padding-inline:12px; }
    .usage-bar-day { min-width:0; flex:1 1 0; }
    .usage-bar-day small { visibility:hidden; }
    .usage-bar-day:nth-child(5n+1) small { visibility:visible; }
    .usage-bars.usage-bars-long { overflow-x:auto; }
    .usage-bars-long .usage-bar-day { min-width:9px; }
    .usage-bars-long .usage-bar-day small { visibility:visible; }
    .usage-bar-stack { height:170px; }
}
</style>
@endsection
