@extends('admin.layouts.app')
@section('title', 'Visibilité Google et IA')
@push('page-styles')
<link rel="stylesheet" href="{{ asset('css/admin-visibility.css') }}?v={{ filemtime(public_path('css/admin-visibility.css')) }}">
@endpush
@section('content')
<div class="pv-report">
    <header>
        <div>
            <h1>Visibilité Google et IA</h1>
            <p>Du {{ $start->format('d/m/Y') }} au {{ $end->format('d/m/Y') }} inclus · Aujourd’hui est en cours.</p>
        </div>
        <nav aria-label="Période des visites">
            @foreach([7, 30, 90] as $choice)
                <a href="{{ route('admin.visibility', ['period' => $choice]) }}" @if($days === $choice) aria-current="page" @endif>{{ $choice }} jours</a>
            @endforeach
        </nav>
    </header>
    <div class="pv-metrics">
        @foreach($channels as $id => $metric)
            <div>
                <span>{{ $metric['name'] }}</span>
                <strong>{{ number_format($metric['now'], 0, ',', ' ') }}</strong>
                <small>{{ $metric['before'] }} sur les {{ $days }} jours précédents</small>
            </div>
        @endforeach
    </div>
    <section>
        <h2>Par quelle page les visiteurs arrivent-ils ?</h2>
        <p>Une arrivée par session, à la première provenance reconnue. Les colonnes indiquent la page d’entrée. Un visiteur de l’accueil peut avoir cherché un métier sur Google.</p>
        @if($sources->isNotEmpty())
            <div class="pv-scroll" tabindex="0" role="region" aria-label="Arrivées par source et famille de pages">
                <table>
                    <thead><tr><th>Source</th>@foreach($families as $family)<th>{{ $family }}</th>@endforeach<th>Total</th></tr></thead>
                    <tbody>
                        @foreach($sources as $row)
                            <tr><th scope="row">{{ $row['name'] }}</th>@foreach($row['values'] as $value)<td>{{ $value }}</td>@endforeach<td><strong>{{ $row['total'] }}</strong></td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="pv-empty">Aucune arrivée attribuable sur cette période. Les premières visites mesurées apparaîtront ici automatiquement.</p>
        @endif
        <details>
            <summary>Comment lire ces chiffres ?</summary>
            <p>« Presse et annuaires » distingue les arrivées depuis PagesJaunes, Les Pépites Tech, J’aime les startups, Maddyness et Outremers360. Une arrivée depuis un lien marqué ne confirme pas à elle seule une publication.</p>
            <p>Mesure depuis le 27 décembre 2026, sans reprise de l’historique. La comparaison porte sur la période du {{ $previous->format('d/m/Y') }} au {{ $start->copy()->subDay()->format('d/m/Y') }}. Les jours antérieurs à la mise en service n’ont pas été mesurés.</p>
            <p>Le site reconnaît certains liens marqués et les sites d’origine transmis par le navigateur. Les robots détectés, les administrateurs, les tests signalés, les accès inconnus et les campagnes payantes identifiées sont exclus. Un lien partagé peut changer de canal. Une citation sans clic reste invisible ici.</p>
        </details>
        <a href="{{ route('admin.campaigns') }}">Campagnes et inscriptions →</a>
    </section>
    <section id="google-search" data-trades="{{ $trades->toJson() }}">
        <h2>Quels mots amènent des visiteurs depuis Google ?</h2>
        <p>Dans <a href="https://search.google.com/search-console/performance/search-analytics?resource_id=sc-domain%3Aprokejem.fr" target="_blank" rel="noopener noreferrer">les performances de Prokejem sur Google ↗</a>, choisissez une période simple, puis « Exporter » et « Télécharger au format CSV ». Ouvrez ici le ZIP reçu ou son fichier Requêtes.csv.</p>
        <label for="pv-file">Analyser un export Google Search Console</label>
        <input type="file" id="pv-file" accept=".zip,.csv,.tsv" aria-describedby="pv-scope">
        <p id="pv-scope">Le fichier reste sur votre appareil. La période vient de l’export, indépendamment du filtre ci-dessus.</p>
        <p role="status" id="pv-result"></p>
        <div id="pv-analysis" hidden>
            <div class="pv-scroll" tabindex="0" role="region" aria-label="Recherches par intention">
                <table>
                    <thead><tr><th>Recherches</th><th>Clics</th><th>Impressions</th><th>Taux de clic</th><th>Position moyenne</th></tr></thead>
                    <tbody></tbody>
                </table>
            </div>
            <p>Classement indicatif d’après les mots de la recherche. La position est pondérée par les impressions. Google masque certaines requêtes, le total peut donc être inférieur à celui de Search Console.</p>
            <details><summary>Voir les expressions et leur classement</summary><ul id="pv-queries"></ul></details>
        </div>
        <a href="https://search.google.com/search-console/index?resource_id=sc-domain%3Aprokejem.fr" target="_blank" rel="noopener noreferrer">Contrôler l’indexation des pages ↗</a>
    </section>
    <section>
        <h2>Faire connaître Prokejem</h2>
        <p>Le kit regroupe les textes à partager, le logo et un QR code. Les liens prévus pour chaque réseau permettent de suivre les retours.</p>
        <a href="{{ route('press') }}">Ouvrir le kit de présentation →</a>
    </section>
</div>
@vite('resources/js/search-visibility.js')
@endsection
