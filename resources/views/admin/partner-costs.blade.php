<section class="pd-cost" id="costs" aria-labelledby="pd-cost-title">
    <div class="pd-head">
        <h3 id="pd-cost-title">Dépenses du contrat · {{ $month }}</h3>
        <span class="pd-pill {{ $usage['imported'] ? 'ok' : '' }}">{{ $usage['imported'] ? 'Relevé importé' : 'Estimation locale' }}</span>
    </div>
    <div class="pd-cost-grid">
        <div>
            <span>Activité Prokejem</span>
            <strong>{{ $eur($meter['estimate']) }} HT</strong>
            <small>{{ count($meter['checks']) }} {{ count($meter['checks']) > 1 ? 'premiers raccordements' : 'premier raccordement' }} · {{ $countLabel($meter['documents'], 'facture') }} · {{ $countLabel(array_sum($meter['reporting']), 'jour') }} de déclaration</small>
        </div>
        <div>
            <span>D’après le relevé SUPER PDP</span>
            <strong>{{ $usage['imported'] ? $eur($usage['cost']).' HT' : 'À confirmer' }}</strong>
            <small>@if($usage['imported']){{ $countLabel($usage['checks'], 'vérification') }} · {{ $countLabel($usage['units'], 'unité') }} · écart {{ $meter['difference'] > 0 ? '+' : '' }}{{ $eur($meter['difference']) }}@else<a href="#statement">Importer le relevé mensuel ↓</a>@endif</small>
        </div>
        <div>
            @php($cents = (int) round(max($meter['cost'], $meter['estimate']) * 100))
            <span>Seuil d’alerte mensuel</span>
            <strong @class(['pd-attention' => $cents >= $rules['budget']])>{{ $eur($rules['budget'] / 100) }} HT</strong>
            <progress aria-label="Part du seuil atteinte" max="{{ $rules['budget'] }}" value="{{ min($rules['budget'], $cents) }}"></progress>
            <small>{{ $cents >= $rules['budget'] ? 'Seuil atteint' : $eur(($rules['budget'] - $cents) / 100).' avant alerte' }}</small>
        </div>
    </div>
    <details>
        <summary>Comment lire ces montants ?</summary>
        <p>Les deux estimations couvrent le contrat entier. Le relevé remplace l’estimation locale dans le total du mois. L’alerte retient le montant le plus élevé des deux. Aucun de ces chiffres ne confirme un prélèvement.</p>
        <p>Prokejem estime une vérification par premier raccordement réussi, même après reconnexion. Pour les anciens raccordements, la date de création sert de repère. Les déclarations sont regroupées par entreprise et par jour de confirmation, heure de Paris.</p>
        <p>Le relevé permet de repérer des contrôles supplémentaires et les décalages de date. Importez-le à la fin de chaque mois. Le seuil interne est indépendant du minimum annuel du contrat.</p>
    </details>
</section>
<section class="pd-cost" id="cost-alerts" aria-labelledby="pd-notices">
    <div class="pd-head">
        <h3 id="pd-notices">Alertes de frais et de raccordement</h3>
        <span class="pd-pill {{ $alerts ? 'warn' : 'ok' }}">{{ $alerts ? count($alerts).' à vérifier' : 'Aucune alerte' }}</span>
    </div>
    <small>Ce mois et le précédent · contrôle toutes les 15 minutes · notification privée dans la cloche</small>
    @if($alerts)
        <ul class="pd-notices">
            @foreach($alerts as $alert)
                <li>
                    <div><strong>{{ $alert['title'] }}</strong> {{ $alert['month'] }} @if($alert['siren']) · SIREN {{ $alert['siren'] }} @endif
                        <small>{{ $alert['detail'] }}</small>
                    </div>
                    <a href="{{ route('admin.einvoices', ['month'=>$alert['month'], 'search'=>$alert['siren']]) }}#{{ $alert['siren'] ? 'pilotes' : 'costs' }}">Vérifier →</a>
                </li>
            @endforeach
        </ul>
    @endif
</section>
<details class="pd-import" id="cost-rules" @if(request()->boolean('rules') || $errors->hasAny(['budget','plans','plans.*.volume'])) open @endif>
    <summary>Seuil, abonnements et rentabilité · {{ count(array_filter($offers, fn($offer) => $offer['included'])) }} / {{ count($offers) }} formules éligibles</summary>
    <p>Choisissez les formules pouvant faire l’objet d’une autorisation individuelle. La création de documents et l’essai restent inchangés. Aucun achat ni enregistrement ici ne suffit à ouvrir les échanges.</p>
    <form method="post" action="{{ route('admin.einvoices.commerce') }}">
        @csrf
        <input type="hidden" name="previous" value="{{ $rules['id'] }}">
        @if(config('einvoicing.controlled'))
            <p><strong>{{ \App\Services\EInvoicing\RecurringExchange::usage() }} / {{ $rules['budget'] }} opérations autonomes ce mois-ci.</strong> Le seuil global sert aussi à limiter les envois directs, imports et déclarations programmées, à raison d’une unité par centime. Les accords individuels, contrôles d’identité et frais contractuels restent distincts. Ce compteur ne plafonne pas la facture du fournisseur.</p>
        @endif
        <label class="pd-budget">M’avertir à partir de (€ HT par mois)
            <input class="form-control" type="number" step="0.01" min="0.01" max="1000000" name="budget" value="{{ $rules['budget'] / 100 }}" required>
        </label>
        <p>Pour les comptes invités au pilote de 30 jours, ce montant limite aussi les réservations internes du groupe chaque mois. Les coûts externes restent à vérifier sur le relevé.</p>
        <div class="pd-offers">
            @foreach($offers as $key => $offer)
                <fieldset>
                    <legend>{{ $offer['plan']['label'] }} · {{ $eur($offer['plan']['amount']) }}</legend>
                    <label><input type="checkbox" name="plans[{{ $key }}][included]" value="1" @checked($offer['included'])> Formule éligible</label>
                    <label>Factures estimées / mois
                        <input type="number" class="form-control" min="0" max="100000" required name="plans[{{ $key }}][volume]" value="{{ $offer['volume'] }}">
                    </label>
                    <label>Seuil de suivi mensuel
                        <input type="number" class="form-control" min="1" max="100000" required name="plans[{{ $key }}][threshold]" value="{{ $offer['threshold'] }}">
                    </label>
                    @if($offer['threshold'] > $offer['limit'])<small class="pd-attention">Le seuil dépasse le volume rentable estimé.</small>@endif
                    <span @class(['pd-margin','pd-loss' => $offer['balance'] < 0])>{{ $eur($offer['balance']) }} / mois</span>
                    <small>Marge estimée pour {{ $offer['volume'] }} factures par abonné</small>
                    <small>{{ $offer['limit'] < 0 ? 'Déficit dès la première facture' : 'Équilibre jusqu’à '.$offer['limit'].' factures' }}</small>
                    @if($offer['stress'] < 0 && $offer['balance'] >= 0)<small class="pd-attention">Déficit si le volume double.</small>@endif
                </fieldset>
            @endforeach
        </div>
        <p>Le professionnel et l’administrateur sont avertis à 80 % puis à 100 % du seuil. Au-delà, examinez les besoins du client avant de proposer une offre adaptée. Ce seuil par formule n’ajoute aucun supplément. Les limites des autorisations automatiques s’appliquent séparément.</p>
        <p>La simulation se recalcule après enregistrement. Elle suppose 25 abonnés, 25 vérifications par an et 20 % de TVA incluse. Elle déduit les frais de paiement, le stockage, l’assistance et les frais fixes. Le volume sert à la simulation, sans quota ni supplément.</p>
        <a href="{{ route('admin.einvoices.economics') }}">Ajuster les hypothèses dans le simulateur →</a>
        <label><input type="checkbox" name="confirm" required> Je confirme ces règles. Retirer une formule bloque ses échanges et impose une nouvelle autorisation si elle redevient éligible.</label>
        <button class="btn btn-primary">Enregistrer les règles</button>
        @if($rules['updated'])<small>Version {{ $rules['id'] }} · enregistrée le {{ $when($rules['updated']) }} (Paris) · compte n° {{ $rules['actor'] ?? '—' }}</small>@endif
    </form>
</details>
