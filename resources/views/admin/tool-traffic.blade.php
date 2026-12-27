<section class="ot-traffic" aria-labelledby="ot-traffic-heading">
    <div class="ot-traffic-head">
        <div>
            <h2 id="ot-traffic-heading">D’où viennent les visites ?</h2>
            <p>Premier accès aux outils pendant la session · {{ $pages[$scope] ?? 'Toutes les pages' }}</p>
        </div>
        @if($channels)
            <a href="{{ route('admin.tools', ['format' => 'canaux'] + $filter) }}" class="ot-channel-csv">Exporter les canaux en CSV</a>
        @endif
    </div>
    <details class="ot-link-builder">
        <summary>Créer un lien de partage par canal</summary>
        <p>Choisissez où vous allez partager le lien. Utilisez un lien différent pour chaque canal afin de comparer les résultats.</p>
        <div class="ot-link-fields">
            <label>Page à partager
                <select id="ot-link-page">
                    @foreach($pages as $key => $name)
                        <option value="{{ \App\Support\ToolCatalog::shareUrl($key) }}" @selected($key === ($scope === 'all' ? 'index' : $scope))>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Canal
                <select id="ot-link-channel">
                    @foreach(\App\Support\ToolTraffic::CHANNELS as $code => $name)
                        <option value="{{ $code }}">{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Lien public
                <input type="text" id="ot-link-url" readonly>
            </label>
            <button type="button" id="ot-link-copy">Copier le lien</button>
        </div>
        <span role="status" id="ot-link-status"></span>
    </details>
    @if($channels)
        <table class="ot-sources" data-no-stack aria-label="Résultats par canal">
            <thead>
                <tr>
                    <th scope="col">Provenance</th><th scope="col">Sessions</th><th scope="col">Vues</th>
                    <th scope="col">Débuts</th><th scope="col">Téléchargements</th><th scope="col">PDF créés</th><th scope="col">Inscriptions</th>
                </tr>
            </thead>
            <tbody>
            @foreach($channels as $channel)
                <tr>
                    <th scope="row">
                        {{ $channel['label'] }}
                        <small>{{ $channel['method'] }}</small>
                    </th>
                    <td data-label="Sessions">
                        <strong>{{ $num($channel['visitor']) }}</strong>
                        @if($summary['visitor'])
                            <span>{{ round(100 * $channel['visitor'] / $summary['visitor']) }} %</span>
                        @endif
                    </td>
                    @foreach(['view' => 'Vues', 'starts' => 'Débuts', 'export' => 'Téléchargements', 'free' => 'PDF créés', 'register' => 'Inscriptions'] as $metric => $label)
                        <td data-label="{{ $label }}">{{ $num($channel[$metric]) }}</td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
    @else
        <p class="ot-traffic-empty">Aucune visite mesurée pour cette sélection. Les prochaines visites apparaîtront ici.</p>
    @endif
    <details class="ot-traffic-help">
        <summary>Comment interpréter la provenance ?</summary>
        <p>Un lien de partage indique le bouton utilisé ou le canal choisi lors de sa création. Si un lien WhatsApp est transféré par e-mail, il conserve la mention WhatsApp. Pour les liens copiés ou partagés depuis l’appareil, la plateforme apparaît si elle transmet un indice reconnu.</p>
        <p>Un lien marqué indique une campagne ou une plateforme. À défaut, le site d’origine est utilisé si le navigateur le transmet. Un favori ou un message sans indication de provenance peut apparaître en accès direct. Les anciennes vues restent sans attribution.</p>
        <p>Le pourcentage indique la part des sessions de la sélection. Les téléchargements correspondent aux clics dans les outils de fichiers. Les PDF créés proviennent des générateurs de devis et de factures. Une même session peut produire plusieurs actions.</p>
    </details>
    <div class="ot-geography">
        <h3>Pays et territoires estimés</h3>
        <p>Sessions par zone de connexion. Un réseau mobile ou un VPN peut modifier l’estimation. L’adresse IP n’est pas conservée dans ces statistiques.</p>
        @forelse($countries as $code => $visits)
            @if($loop->iteration === 6)
                <details><summary>Autres zones ({{ count($countries) - 5 }})</summary>
            @endif
            <div class="ot-country">
                <span data-country="{{ $code }}">{{ $code === 'ZZ' ? 'Non déterminé' : $code }}</span>
                <progress aria-label="Sessions · {{ $code }}" value="{{ $visits }}" max="{{ max(1, $summary['visitor']) }}"></progress>
                <strong>{{ $num($visits) }}</strong>
            </div>
            @if($loop->last && $loop->iteration >= 6)
                </details>
            @endif
        @empty
            <span>Aucune session pour cette sélection.</span>
        @endforelse
    </div>
</section>
