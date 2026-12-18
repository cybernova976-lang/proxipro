@extends('admin.layouts.app')
@section('title', 'Prokejem Outils · Statistiques')
@section('adminParent', 'admin.usage')
@push('page-styles')
    <link rel="stylesheet" href="{{ asset('css/admin-tools.css') }}?v={{ filemtime(public_path('css/admin-tools.css')) }}">
@endpush
@section('content')
@php
    $num = fn ($n) => number_format($n, 0, ',', ' ');
    $eur = fn ($n) => number_format($n / 100, 2, ',', ' ').' €';
    $filter = ['period' => $period, 'outil' => $scope];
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
    if ($isCompression) $groups['Compression avec une taille maximale'] = ['size_met','size_miss','size_already'];
@endphp
<div class="ot-report">
    <header class="ot-heading">
        <div>
            <div class="ot-kicker">STATISTIQUES · PROKEJEM OUTILS</div>
            <h1>{{ $pages[$scope] ?? 'Activité des outils' }}</h1>
            <span>Du {{ $start->format('d/m/Y') }} au {{ $end->format('d/m/Y') }}</span>
        </div>
        <a class="ot-export" href="{{ route('admin.tools', $filter + ['format' => 'csv']) }}">↓ Exporter en CSV</a>
    </header>
    <div class="ot-filters">
        <nav aria-label="Période">
            @foreach([1 => 'Aujourd’hui', 7 => '7 jours', 30 => '30 jours', 90 => '90 jours'] as $duration => $title)
                <a href="{{ route('admin.tools', ['period' => $duration, 'outil' => $scope]) }}" @if($duration === $period) aria-current="true" @endif>{{ $title }}</a>
            @endforeach
        </nav>
        <form action="{{ route('admin.tools') }}" method="get">
            <input type="hidden" name="period" value="{{ $period }}">
            <select name="outil" aria-label="Filtrer par page">
                <option value="all">Toutes les pages</option>
                @foreach($pages as $key => $name)
                    <option value="{{ $key }}" @selected($key === $scope)>{{ $name }}</option>
                @endforeach
            </select>
            <button type="submit">Filtrer</button>
        </form>
    </div>
    <div class="ot-cards">
        <div><span>Visiteurs estimés</span><strong>{{ $num($summary['visitor']) }}</strong><small>{{ $num($summary['view']) }} pages vues</small></div>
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
            <p><i></i>Pages vues <i></i>Visiteurs par jour</p>
            @if($summary['view'])
                <div class="ot-chart" aria-label="Vues et visiteurs par jour">
                @foreach($days as $date => $values)
                    <div class="ot-day" tabindex="0" style="--v:{{ 100*$values['view']/$maxViews }}%;--n:{{ 100*$values['visitor']/$maxViews }}%">
                        <span>{{ substr($date,8,2) }}/{{ substr($date,5,2) }} · {{ $num($values['view']) }} vues · {{ $num($values['visitor']) }} visiteurs</span>
                    </div>
                @endforeach
                </div>
                <div class="ot-axis"><span>{{ $start->format('d/m') }}</span>@if($period > 1)<span>{{ $end->format('d/m') }}</span>@endif</div>
            @else
                <div class="ot-empty">Aucune vue mesurée pour cette sélection.</div>
            @endif
        </section>
        <section>
            <h2>Appareils</h2>
            @foreach(['mobile'=>'Téléphone', 'desktop'=>'Ordinateur', 'tablet'=>'Tablette'] as $key => $label)
                <div class="ot-device">
                    <div><span>{{ $label }}</span><strong>{{ $num($devices[$key]) }}</strong></div>
                    <progress max="{{ max(1,$summary['view']) }}" value="{{ $devices[$key] }}" aria-label="Vues sur {{ $label }}"></progress>
                </div>
            @endforeach
        </section>
    </div>
    <section class="ot-pages">
        <h2>Résultats par page</h2>
        <p>Sélectionnez une page pour examiner son activité.</p>
        <div class="ot-scroll" tabindex="0">
            <table aria-label="Comparaison des outils">
                <thead><tr><th>Page</th><th>Visiteurs</th><th>Vues</th><th>Débuts</th><th>PDF créés</th><th>Inscriptions</th><th>Connexions</th><th>Essais</th><th>Abonnements</th></tr></thead>
                <tbody>
                @foreach($pages as $key => $name)
                    @php($c = $totals[$key])
                    @php($commercial = isset($catalog[$key]['kind']))
                    <tr @if($scope === $key) class="ot-active" @endif>
                        <td><a href="{{ route('admin.tools',['period'=>$period,'outil'=>$key]) }}">{{ $name }}</a></td>
                        <td>{{ $num($c['visitor']) }}</td><td>{{ $num($c['view']) }}</td>
                        <td>{{ in_array($key,['index','convert','landing','e-invoicing','mayotte-invoicing']) ? '—' : $num($c['start'] + $c['file'] + $c['calculate']) }}</td>
                        <td>{{ $commercial ? $num($c['free']) : '—' }}</td>
                        <td>{{ $num($c['register']) }}</td><td>{{ $num($c['login']) }}</td>
                        <td>{{ $num($c['trial']) }}</td><td>{{ $num($c['paid']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>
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
    <div class="ot-note">
        <strong>Comment lire ces résultats</strong>
        <p>Un visiteur correspond à une session observée au moins une fois sur la période. Une même personne peut utiliser plusieurs appareils ou revenir avec une autre session. Le total déduplique les pages. Les vues excluent les aperçus privés.</p>
        <p>Les débuts correspondent à une première saisie ou à la sélection d’un fichier. Les tentatives reçues comptent les envois au serveur, y compris les corrections. Un aperçu verrouillé ne compte pas comme un PDF créé.</p>
        <p>La mesure commence à la mise en service et respecte la désactivation de l’audience. Un abonnement correspond au premier paiement confirmé après le démarrage d’un essai attribué à cette page. Les renouvellements et les accès offerts sont exclus. Le CSV détaille les compteurs quotidiens non nuls par page.</p>
    </div>
</div>
@endsection
