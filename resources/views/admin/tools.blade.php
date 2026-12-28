@extends('admin.layouts.app')
@section('title', 'Prokejem Outils · Statistiques')
@section('adminParent', 'admin.usage')
@push('page-styles')
    <link rel="stylesheet" href="{{ asset('css/admin-tools.css') }}?v={{ filemtime(public_path('css/admin-tools.css')) }}">
    <script defer src="{{ asset('js/admin-tools.js') }}?v={{ filemtime(public_path('js/admin-tools.js')) }}"></script>
    <link rel="stylesheet" href="{{ asset('css/admin-section-tabs.css') }}?v={{ filemtime(public_path('css/admin-section-tabs.css')) }}">
    <script defer src="{{ asset('js/admin-section-tabs.js') }}?v={{ filemtime(public_path('js/admin-section-tabs.js')) }}"></script>
@endpush
@section('content')
@php
    $num = fn ($n) => number_format($n, 0, ',', ' ');
    $eur = fn ($n) => number_format($n / 100, 2, ',', ' ').' €';
    $selection = ['period' => $period, 'outil' => $scope];
    $previous = $resetAt && !$sinceReset;
    $filter = $selection + ($previous ? ['cumul' => 1] : []) + ($includeHistory ? ['historique' => 1] : []);
    $maxViews = max(1, max(array_column($days, 'view')));
    $catalog = \App\Support\ToolCatalog::PAGES;
    $isCommercial = in_array($scope, ['all', 'landing'], true) || isset($catalog[$scope]['kind']);
    $isCompression = in_array($scope, ['all', 'compress'], true) || ($catalog[$scope]['group'] ?? '') === 'compress';
    $isLocal = $isCompression || in_array($catalog[$scope]['group'] ?? '', ['edit', 'convert'], true);
    $groups = [
        'Découverte' => ['view', 'search', 'model', 'open', 'electronic', 'calculate'],
        'Accès au compte' => ['register_start', 'register', 'login_start', 'login', 'resume'],
    ];
    if ($isCommercial) {
        $groups['Création de documents'] = ['start','blocked','submit','invalid','draft','free','preview','edit'];
        $groups['Paiement et suivi'] = ['trial','plans','checkout','cancel','checkout_error','paid','download','tracked'];
    }
    if ($isLocal) $groups['Édition et conversion'] = ['file','process','ready','file_error','export'];
    if ($scope === 'pdf-form') array_unshift($groups['Édition et conversion'], 'start');
    if ($isCompression) $groups['Compression avec une taille maximale'] = ['size_met','size_miss','size_already'];
@endphp
<div class="ot-report admin-tabbed">
    <header class="ot-heading">
        <div>
            <div class="ot-kicker">STATISTIQUES · PROKEJEM OUTILS</div>
            <h1>{{ $pages[$scope] ?? 'Activité des outils' }}</h1>
            <span>Du {{ $start->format('d/m/Y') }} au {{ $end->format('d/m/Y') }}</span>
        </div>
        <div class="ot-actions">
            <a class="ot-export" href="{{ route('admin.tools', $filter + ['format' => 'csv']) }}">↓ Exporter en CSV</a>
            @if(auth()->user()->isPrincipalAdmin())
                <button class="ot-reset" type="button" aria-haspopup="dialog" aria-controls="ot-reset-dialog" aria-label="Réinitialiser les statistiques">
                    <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11a9 9 0 1 1 2.5 7.3M3 4v7h7"/></svg>
                    Réinitialiser
                </button>
                <dialog id="ot-reset-dialog" aria-labelledby="ot-reset-title" aria-describedby="ot-reset-description">
                    <h2 id="ot-reset-title">Repartir de zéro ?</h2>
                    <p id="ot-reset-description">Les compteurs de <strong>toutes les pages de Prokejem Outils</strong> repartiront de zéro dès la confirmation, même si vous avez filtré une seule page.</p>
                    <p>Vous pourrez revoir les chiffres précédents. Les comptes, documents, essais et paiements restent intacts.</p>
                    <form method="post" action="{{ route('admin.tools.reset') }}">
                        @csrf
                        <input type="hidden" name="depuis" value="{{ $resetAt?->timestamp ?? 0 }}">
                        <input type="hidden" name="period" value="{{ $period }}">
                        <input type="hidden" name="outil" value="{{ $scope }}">
                        <button class="ot-cancel" type="button" autofocus>Annuler</button>
                        <button class="ot-confirm" type="submit" name="confirmation" value="1">Remettre à zéro</button>
                    </form>
                </dialog>
            @endif
        </div>
    </header>
    @include('admin.partials.section-tabs', [
        'label' => 'Rubriques des statistiques de Prokejem Outils',
        'sections' => [
            'bilan' => ['overview', 'Vue d’ensemble', 'Bilan'],
            'canaux' => ['sources', 'Origine des visites', 'Origines'],
            'pages' => ['pages', 'Résultats par page', 'Pages'],
            'evenements' => ['activity', 'Événements', 'Actions'],
        ],
    ])
    <div class="admin-tab-content">
        <div class="ot-filters">
            <nav aria-label="Période">
                @foreach([1 => 'Aujourd’hui', 7 => '7 jours', 30 => '30 jours', 90 => '90 jours'] as $duration => $title)
                    <a data-keep-panel href="{{ route('admin.tools', ['period' => $duration] + $filter) }}" @if($duration === $period) aria-current="true" @endif>{{ $title }}</a>
                @endforeach
            </nav>
            <form data-keep-panel action="{{ route('admin.tools') }}" method="get">
                <input type="hidden" name="period" value="{{ $period }}">
                @if($previous)<input type="hidden" name="cumul" value="1">@endif
                @if($includeHistory)<input type="hidden" name="historique" value="1">@endif
                <select name="outil" aria-label="Filtrer par page">
                    <option value="all">Toutes les pages</option>
                    @foreach($pages as $key => $name)
                        <option value="{{ $key }}" @selected($key === $scope)>{{ $name }}</option>
                    @endforeach
                </select>
                <button type="submit">Filtrer</button>
            </form>
        </div>
        @if($resetAt)
            <div class="ot-window">
                <div>
                    <strong>{{ $sinceReset ? 'Depuis la remise à zéro' : 'Chiffres précédents inclus' }}</strong>
                    <time datetime="{{ $resetAt->toIso8601String() }}">{{ $resetAt->format('d/m/Y à H:i:s') }} UTC</time>
                </div>
                @if($sinceReset)
                    <a data-keep-panel href="{{ route('admin.tools', $selection + ['cumul' => 1]) }}">Inclure les chiffres précédents</a>
                @else
                    <a data-keep-panel href="{{ route('admin.tools', $selection) }}">Revenir à la remise à zéro</a>
                @endif
            </div>
        @endif
        <div class="ot-audience {{ $includeHistory ? 'ot-history' : '' }}">
            @if($includeHistory)
                <div>
                    <strong>Historique inclus</strong>
                    <p>Les anciens chiffres peuvent inclure les tests des administrateurs. Une session commencée avant le filtrage et poursuivie après peut compter deux fois.</p>
                </div>
                <a data-keep-panel href="{{ route('admin.tools', $selection + ($previous ? ['cumul' => 1] : [])) }}">Revenir aux mesures filtrées</a>
            @else
                <div>
                    <strong>Administrateurs exclus</strong>
                    @if($hasLegacy && !$sinceReset)
                        <p>Seules les visites depuis le début du filtrage sont affichées.</p>
                    @endif
                    <details>
                        <summary>Que comptent les sessions et les vues ?</summary>
                        <p>Une personne qui recharge deux fois la même page dans la même session compte pour 1 session et 3 vues. Si elle change de navigateur, une nouvelle session commence.</p>
                        <p>Une mise à jour du site ne crée aucune vue. Les robots reconnus et les tests signalés sont exclus. Un navigateur privé sans identification peut encore compter.</p>
                    </details>
                </div>
                @if($hasLegacy && !$sinceReset)
                    <a data-keep-panel href="{{ route('admin.tools', $filter + ['historique' => 1]) }}">Inclure l’historique</a>
                @endif
            @endif
        </div>
        <div id="bilan">
            <div class="ot-cards">
                <div>
                    <span>Sessions</span><strong>{{ $num($summary['visitor']) }}</strong>
                    <small>{{ $isCommercial ? $num($summary['view']).($summary['view'] > 1 ? ' pages vues' : ' page vue') : 'Sur la période' }}</small>
                </div>
                @if($isCommercial)
                    <div><span>PDF créés</span><strong>{{ $num($summary['free']) }}</strong><small>{{ $num($summary['trial']) }} essais démarrés</small></div>
                @else
                    <div><span>Pages vues</span><strong>{{ $num($summary['view']) }}</strong><small>Rechargements inclus</small></div>
                @endif
                <div><span>Inscriptions</span><strong>{{ $num($summary['register']) }}</strong><small>{{ $num($summary['login']) }} connexions à un compte existant</small></div>
                @if($isCommercial)
                    <div><span>Abonnements</span><strong>{{ $eur($summary['cents']) }}</strong><small>{{ $num($summary['paid']) }} premiers paiements</small></div>
                @else
                    <div><span>{{ $isLocal ? 'Téléchargements' : 'Outils ouverts' }}</span><strong>{{ $num($summary[$isLocal ? 'export' : 'open']) }}</strong><small>Clics mesurés</small></div>
                @endif
            </div>
            <div class="ot-overview">
                <section>
                    <h2>Fréquentation</h2>
                    <p><i></i>Pages vues <i></i>Sessions par jour</p>
                    @if($summary['view'])
                        <div class="ot-chart" aria-label="Vues et sessions par jour">
                        @foreach($days as $date => $values)
                            <div class="ot-day" tabindex="0" style="--v:{{ 100*$values['view']/$maxViews }}%;--n:{{ 100*$values['visitor']/$maxViews }}%">
                                <span>{{ substr($date,8,2) }}/{{ substr($date,5,2) }} · {{ $num($values['view']) }} vues · {{ $num($values['visitor']) }} sessions</span>
                            </div>
                        @endforeach
                        </div>
                        <div class="ot-axis"><span>{{ $start->format('d/m') }}</span>@if(count($days) > 1)<span>{{ $end->format('d/m') }}</span>@endif</div>
                    @else
                        <div class="ot-empty">Aucune vue mesurée pour cette sélection.</div>
                    @endif
                </section>
                <section>
                    <h2>Appareils</h2>
                    <p>Nombre de pages vues par type d’appareil</p>
                    @foreach(['mobile'=>'Téléphone', 'desktop'=>'Ordinateur', 'tablet'=>'Tablette'] as $key => $label)
                        <div class="ot-device">
                            <div><span>{{ $label }}</span><strong>{{ $num($devices[$key]) }}</strong></div>
                            <progress max="{{ max(1,$summary['view']) }}" value="{{ $devices[$key] }}" aria-label="Vues sur {{ $label }}"></progress>
                        </div>
                    @endforeach
                </section>
            </div>
        </div>
        <div id="canaux">
            @include('admin.tool-traffic')
        </div>
        <div id="pages">
            <section class="ot-pages">
                <h2>Résultats par page</h2>
                <p>Sélectionnez une page pour examiner son activité.</p>
                <div class="ot-scroll" tabindex="0">
                    <table aria-label="Comparaison des outils">
                        <thead><tr><th>Page</th><th>Sessions</th><th>Vues</th><th>Débuts</th><th>PDF créés</th><th>Inscriptions</th><th>Connexions</th><th>Essais</th><th>Abonnements</th></tr></thead>
                        <tbody>
                        @foreach($pages as $key => $name)
                            @php
                                $c = $totals[$key];
                                $commercial = isset($catalog[$key]['kind']);
                            @endphp
                            <tr @if($scope === $key) class="ot-active" @endif>
                                <td><a href="{{ route('admin.tools', ['outil' => $key] + $filter) }}">{{ $name }}</a></td>
                                <td>{{ $num($c['visitor']) }}</td><td>{{ $num($c['view']) }}</td>
                                <td>{{ $starts[$key] === null ? '—' : $num($starts[$key]) }}</td>
                                <td>{{ $commercial ? $num($c['free']) : '—' }}</td>
                                <td>{{ $num($c['register']) }}</td><td>{{ $num($c['login']) }}</td>
                                <td>{{ $num($c['trial']) }}</td><td>{{ $num($c['paid']) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        <div id="evenements">
            <h2 class="ot-subtitle">Événements · {{ $pages[$scope] ?? 'Toutes les pages' }}</h2>
            <div class="ot-grid">
                @foreach($groups as $title => $events)
                    <section><h2>{{ $title }}</h2>
                        @foreach($events as $event)
                            <div class="ot-line"><span>{{ $labels[$event] }}</span><strong>{{ $num($summary[$event]) }}</strong></div>
                        @endforeach
                    </section>
                @endforeach
            </div>
        </div>
        <details class="ot-note ot-tab-note">
            <summary>Comment lire ces résultats</summary>
            <p>Une session compte une fois sur la période, même si elle visite plusieurs outils. Une personne peut ouvrir plusieurs sessions. Les vues incluent les rechargements et excluent les aperçus privés.</p>
            <p>Les administrateurs sont exclus, y compris les premières vues de la session où ils s’identifient. Une fois déconnectés, leurs visites sur ce navigateur sont ignorées pendant 180 jours si le cookie est conservé. Un autre membre connecté reste compté.</p>
            <p>Pour tester sur un autre navigateur sans vous connecter, vous pouvez <a href="{{ route('legal.cookies') }}#audienceMeasurementChoice">désactiver la mesure sur ce navigateur</a>.</p>
            <p>Un début correspond à la première saisie d’un formulaire, à un calcul de TVA ou, pour les autres outils de fichiers, à une sélection de fichier. Un aperçu verrouillé ne compte pas comme un PDF créé.</p>
            <p>La mesure commence à la mise en service et respecte la désactivation de l’audience. Un abonnement correspond au premier paiement confirmé après le démarrage d’un essai attribué à cette page. Les renouvellements et les accès offerts sont exclus. Le CSV détaille les compteurs quotidiens non nuls par page.</p>
        </details>
    </div>
</div>
@endsection
