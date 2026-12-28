<section id="pages">
    <nav class="usage-spaces" aria-label="Filtrer les pages par espace">
        @foreach($spaces as $id => $label)
            <a href="{{ route('admin.usage', $dates + ['space' => $id]) }}#pages" data-space="{{ $id }}"
               @if($id === $space) aria-current="true" @endif>
                <span>{{ $label }}</span>
                <strong>{{ $number($totals[$id]) }}</strong> {{ $totals[$id] > 1 ? 'vues' : 'vue' }}
            </a>
        @endforeach
    </nav>
    <div class="usage-ranking">
        <header>
            <h2>{{ $spaces[$space] }}</h2>
            <span>{{ $number($pages->count()) }} {{ $pages->count() > 1 ? 'pages visitées' : 'page visitée' }}</span>
        </header>
        @if($pages->isEmpty())
            <p class="usage-empty">Aucune vue enregistrée pour cet espace sur la période choisie.</p>
        @else
            <div class="usage-columns" aria-hidden="true"><span>Page</span><span>Vues ↓</span></div>
            <ol role="list">
                @foreach($pages as $page)
                    <li data-space="{{ $page['space'] }}">
                        <span class="usage-position" aria-hidden="true">{{ $loop->iteration }}</span>
                        <div class="usage-page">
                            <span>{{ $page['label'] }}</span>
                            @if($space === 'all')<small>{{ $spaces[$page['space']] }}</small>@endif
                        </div>
                        <span class="usage-track" aria-hidden="true">
                            <span style="width: {{ round(100 * $page['count'] / $pages->first()['count'], 2) }}%"></span>
                        </span>
                        <strong>{{ $number($page['count']) }}<span class="visually-hidden"> {{ $page['count'] > 1 ? 'vues' : 'vue' }}</span></strong>
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
    <details class="usage-note">
        <summary>Comment les vues sont-elles comptées ?</summary>
        <p>Chaque ouverture enregistrée compte pour une vue, y compris si la même personne revient. Les visites des membres et des visiteurs sont regroupées sans nom ni historique individuel.</p>
        <p>« Prokejem » regroupe les pages du site hors Outils et Espace Pro. Les annonces, profils et documents sont regroupés par type de page. Les pages non répertoriées figurent dans « Autres pages ».</p>
        <p>Les visites reconnues comme administratives sont exclues. Pour les outils, le classement couvre toute la période choisie, même après une remise à zéro du rapport Outils. Les anciens compteurs qui incluaient les administrateurs sont écartés.</p>
    </details>
</section>
