@extends('admin.layouts.app')
@section('title', 'Coûts de la facturation électronique')
@section('content')
@php($money = static fn ($value) => number_format($value, 2, ',', ' ').' €')
<div class="container-fluid py-3">
    <a href="{{ route('admin.einvoices') }}">← Facturation électronique</a>
    <h1 class="h3 fw-bold mt-3">Quel volume inclure dans Premium ?</h1>
    <p>Les calculs comparent les formules existantes. Aucune modification des tarifs, des droits ou des prélèvements.</p>
    <section class="card p-3 mb-3">
        <h2 class="h6 fw-bold">Activité observée depuis le 1er {{ $now->locale('fr')->translatedFormat('F Y') }}</h2>
        <div class="d-flex flex-wrap gap-3">
            <span>Ventes <strong>{{ $observed['out'] ?? 0 }}</strong></span>
            <span>Achats <strong>{{ $observed['in'] ?? 0 }}</strong></span>
        </div>
        <small class="text-muted">Dossiers de membres créés ce mois avec une référence SUPER PDP. Hors essais. Le décompte facturé dépend du contrat.</small>
    </section>
    <form class="card p-3 mb-4" method="get" action="{{ route('admin.einvoices.economics') }}">
        <h2 class="h5 fw-bold">Hypothèses de travail</h2>
        @if($invalid)
            <p role="alert" class="alert alert-warning">Valeur hors limites. Les valeurs d’exemple ont été rétablies.</p>
        @endif
        <div class="row g-3">
            @foreach(\App\Services\EInvoicing\InvoiceEconomics::INPUTS as $field => [$label, , $min, $max, $step])
                <div class="col-12 col-sm-6 col-xl-3 d-flex flex-column justify-content-end">
                    <label class="form-label" for="model-{{ $field }}">{{ $label }}</label>
                    <input class="form-control" type="number" step="{{ $step }}" min="{{ $min }}" max="{{ $max }}" id="model-{{ $field }}" name="{{ $field }}" value="{{ $input[$field] }}" required>
                </div>
            @endforeach
            <div class="col-12 col-lg-6">
                <label class="form-label" for="pricing">Coût de l’API par facture facturable</label>
                <select class="form-select" id="pricing" name="pricing">
                    <option value="flat" @selected($input['pricing'] === 'flat')>Prudent · 0,01 € HT sans remise</option>
                    <option value="tiers" @selected($input['pricing'] === 'tiers')>Dégressif · tranches mutualisées à confirmer</option>
                </select>
            </div>
            <div class="col-12 col-lg-6 d-flex flex-wrap align-items-end gap-2">
                <button class="btn btn-primary" type="submit">Recalculer</button>
                <a class="btn btn-outline-secondary" href="{{ route('admin.einvoices.economics') }}">Réinitialiser</a>
            </div>
        </div>
    </form>
    <h2 class="h5 fw-bold">Solde estimé par abonné et par mois</h2>
    <p class="alert alert-info">Prévoyez <strong>{{ number_format($monthlyGb, 3, ',', ' ') }} Go par mois</strong> pour une copie des nouveaux dossiers. Avec deux copies et 132 mois de recul, le stock atteindrait <strong>{{ number_format($budgetGb, 2, ',', ' ') }} Go</strong>. Ajustez la taille des dossiers pour inclure PDF, XML, journaux et surcoût du chiffrement.</p>
    <p>Chaque scénario suppose que les {{ $input['accounts'] }} abonnés ont la même formule. Les soldes ne s’additionnent pas. Ils excluent les coûts non renseignés et l’impôt sur les bénéfices.</p>
    @unless($open)<p class="alert alert-info">Les nouvelles souscriptions sont fermées.</p>@endunless
    <div class="row g-3 mb-3">
        @forelse($plans as $plan)
            <div class="col-12 col-md-6 col-xl-4">
                <article class="card p-3 h-100">
                    <h3 class="h6 fw-bold mb-1">{{ $plan['plan']['label'] }} · {{ $money($plan['plan']['amount']) }}</h3>
                    <small class="text-muted">{{ $plan['plan']['billing'] === 'recurring' ? 'Renouvelable' : 'Paiement unique' }} · {{ $plan['plan']['months'] }} mois</small>
                    <strong class="h3 fw-bold my-2 {{ $plan['balance'] < 0 ? 'text-danger' : 'text-success' }}">{{ $money($plan['balance']) }}</strong>
                    <dl class="mb-1">
                        @foreach(['revenue' => 'Recette HT', 'stripe' => 'Paiement', 'platform' => 'API et vérifications', 'storage' => 'Provision de stockage', 'overhead' => 'Assistance et frais fixes'] as $key => $label)
                            <div class="d-flex flex-wrap justify-content-between gap-1">
                                <dt class="fw-normal">{{ $label }}</dt><dd class="mb-1 text-nowrap">{{ $money($plan[$key]) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    <div class="border-top pt-2">
                        @if($plan['customers'])
                            <p class="mb-1">Coûts couverts dès <strong>{{ number_format($plan['customers'], 0, ',', ' ') }} {{ $plan['customers'] === 1 ? 'abonné' : 'abonnés' }}</strong></p>
                        @else
                            <p class="mb-1 text-danger">Coûts non couverts dans la plage simulée.</p>
                        @endif
                        <p class="mb-1">Pour {{ $input['accounts'] }} abonnés <strong class="text-nowrap">{{ $money($plan['total']) }}/mois</strong></p>
                        <p class="mb-1">À {{ 2 * $input['volume'] }} factures <strong class="text-nowrap {{ $plan['stress'] < 0 ? 'text-danger' : '' }}">{{ $money($plan['stress']) }}/abonné</strong></p>
                        @if($plan['limit'] < 0)
                            <strong class="text-danger">Déficitaire même sans facture</strong>
                        @else
                            <small>Solde positif ou nul jusqu’à {{ $plan['limit'] === 100000 ? 'au moins ' : '' }}{{ number_format($plan['limit'], 0, ',', ' ') }} factures par abonné et par mois.</small>
                        @endif
                    </div>
                </article>
            </div>
        @empty
            <p>Aucune formule active dans le catalogue.</p>
        @endforelse
    </div>
    <details class="card p-3">
        <summary class="fw-bold">Calcul, sources et points à confirmer</summary>
        <ul class="mt-2 mb-0">
            <li><a href="https://www.superpdp.tech/tarifs/">SUPER PDP</a> · 2 € HT par vérification, minimum supposé de 10 € HT par an sur le compte éditeur. L’option dégressive simule 0,01 € jusqu’à 10 000 factures par mois, puis 0,005 € jusqu’à 100 000 et 0,0025 € au-delà. Confirmer les tranches, les flux entrants et sortants, les rejets et la fréquence des contrôles.</li>
            <li><a href="https://stripe.com/fr/pricing">Stripe</a> · Carte standard de l’EEE, 1,5 % + 0,25 € par règlement et 0,7 % de Billing pour les prélèvements récurrents. Prix encaissé et frais répartis sur la durée de la formule. Vérifier le contrat et le régime de TVA.</li>
            <li>Le calcul provisionne deux copies pendant 132 mois pour chaque nouveau dossier, soit dix ans plus une marge d’un an jusqu’à la clôture de l’exercice. Cette provision ne garantit aucune durée de conservation. Le prix indicatif de 0,15 € par Go de 1 000 Mo est une hypothèse en euros. <a href="https://docs.railway.com/pricing">Railway publie ses prix en dollars</a>. Ajustez le coût selon le stockage retenu et les sauvegardes.</li>
            <li>Les volumes mensuels sont constants sur un an. Le seuil en abonnés conserve le même nombre moyen de vérifications par abonné. Les essais gratuits, impayés, remboursements et coûts des autres avantages Premium sont à budgéter séparément.</li>
        </ul>
    </details>
</div>
@endsection
