@push('page-styles')
@vite('resources/js/partner-statement.js')
<link rel="stylesheet" href="{{ asset('css/admin-partners.css') }}?v={{ filemtime(public_path('css/admin-partners.css')) }}">
@endpush
@php
    $eur = static fn ($value) => number_format($value, 2, ',', ' ').' €';
    $when = static fn ($date) => \Illuminate\Support\Carbon::parse($date)->timezone('Europe/Paris')->format('d/m/Y à H:i');
    $states = \App\Models\SuperPdpConnection::LABELS;
    $countLabel = static fn ($number, $unit) => $number.' '.$unit.($number > 1 ? 's' : '');
@endphp
<div class="pd-board" id="pilotes">
    <div class="pd-head">
        <div>
            <div class="pd-kicker">SUPER PDP · Production</div>
            <h2>Suivi des entreprises</h2>
        </div>
        <span class="pd-pill {{ array_filter($modes) ? 'warn' : '' }}">{{ array_filter($modes) ? 'Fonctions ouvertes sur le serveur' : 'Échanges réels fermés' }}</span>
    </div>
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <form method="get" action="{{ route('admin.einvoices') }}#pilotes" class="pd-filter">
        <label>Entreprise ou SIREN<input type="search" class="form-control" name="search" maxlength="80" placeholder="Rechercher une entreprise" value="{{ $search }}"></label>
        <label>Mois de consommation<input type="month" class="form-control" name="month" value="{{ $month }}" max="{{ now('Europe/Paris')->format('Y-m') }}"></label>
        <button class="btn btn-primary">Filtrer</button>
        @if($search !== '')<a href="{{ route('admin.einvoices', ['month'=>$month]) }}#pilotes">Tout voir</a>@endif
    </form>
    <div class="pd-metrics">
        <div><span>Accès sélectionnés</span><strong>{{ count($ids) }}</strong><small>{{ $countLabel($requests->total(), 'candidature') }} en attente</small></div>
        <div><span>Entreprises vérifiées</span><strong>{{ $connected }}</strong><small>Connexions confirmées</small></div>
        <div><span>Vérifications du relevé</span><strong>{{ $usage['imported'] ? $usage['checks'] : '—' }}</strong><small>{{ $usage['imported'] ? $countLabel($usage['units'], 'unité').' de facturation' : 'Relevé non importé' }}</small></div>
        <div><span>Coût estimé HT</span><strong>{{ $eur($meter['cost']) }}</strong><small>{{ $usage['imported'] ? 'Selon le relevé' : 'Estimation locale' }} · {{ $month }}</small></div>
    </div>
    @include('admin.partner-costs')
    <details class="pd-import" id="statement">
        <summary>Relevé de consommation {{ $usage['imported'] ? '· import du '.$when($usage['imported']).' (Paris)' : '· importer le fichier SUPER PDP' }}</summary>
        <p>Choisissez le relevé mensuel complet du contrat. Seuls les identifiants des entreprises et les compteurs du fichier <code>price_breakdown.csv</code> sont conservés. Le fichier ne contient pas la période. Vérifiez le mois avant de confirmer.</p>
        <form method="post" action="{{ route('admin.einvoices.usage') }}" enctype="multipart/form-data" data-partner-statement>
            @csrf
            <div class="pd-filter">
                <label><span data-statement-format>Fichier price_breakdown.csv · 2 Mo maximum</span><input type="file" name="statement" required accept=".csv" class="form-control"></label>
                <label>Mois du relevé<input type="month" name="month" value="{{ $month }}" required class="form-control" max="{{ now('Europe/Paris')->format('Y-m') }}"></label>
            </div>
            <p role="status" aria-live="polite"></p>
            <label><input type="checkbox" name="confirm" required> J’ai vérifié le contrat et le mois du fichier.</label>
            <label><input type="checkbox" name="replace" value="1"> Remplacer le relevé de ce mois s’il existe déjà.</label>
            <button class="btn btn-primary">Importer le relevé</button>
        </form>
        <p>Estimation d’après les <a href="https://www.superpdp.tech/tarifs/" target="_blank" rel="noopener noreferrer">tarifs API de SUPER PDP</a>. Chaque vérification compte pour 2 € HT. Les unités sont estimées par tranches sur l’ensemble du contrat puis réparties au prorata. Le minimum annuel de 10 € HT s’applique au contrat entier. Les crédits et prélèvements restent à vérifier chez SUPER PDP.</p>
    </details>
    @if($requests->total())
        <details class="pd-import" id="candidatures" open>
            <summary>{{ config('einvoicing.controlled') ? 'Demandes d’activation' : 'Candidatures au pilote' }} · {{ $requests->total() }}</summary>
            <p>Contrôlez le profil avant de le sélectionner en vérification seule. Une candidature ne donne aucun droit et ne lance aucune vérification payante.</p>
            @foreach($requests as $candidate)
                <p><strong>{{ $candidate->company_name }}</strong> · SIREN {{ $candidate->siren }} · compte n° {{ $candidate->user_id }} · {{ $when($candidate->updated_at) }} (Paris)</p>
                <p>{{ \App\Services\EInvoicing\PartnerOnboarding::GOALS[$candidate->goal] ?? 'Objectif à préciser' }}
                    @if($candidate->assistance)<span class="pd-pill">Accompagnement demandé</span>@endif
                    <a href="{{ route('admin.users.show', $candidate->user_id) }}">Consulter le profil et les coordonnées →</a></p>
                <form method="post" action="{{ route('admin.einvoices.preparation') }}">
                    @csrf
                    <input type="hidden" name="siret" value="{{ $candidate->siret }}">
                    <button class="btn btn-outline-primary">Contrôler le SIRET et les comptes associés</button>
                </form>
                <form method="post" action="{{ route('admin.einvoices.admission', $candidate->user_id) }}">
                    @csrf
                    <input type="hidden" name="previous" value="{{ $candidate->application_ref }}">
                    <input type="hidden" name="siret" value="{{ preg_replace('/\s+/', '', $candidate->siret) }}">
                    <label><input name="confirm" type="checkbox" required> J’ai contrôlé ce compte et le SIRET {{ $candidate->siret }}. La décision sera visible dans l’espace Pro.</label>
                    <div class="d-flex flex-wrap gap-2">
                        <button class="btn btn-primary" name="action" value="select">Sélectionner en vérification seule</button>
                        <button class="btn btn-outline-secondary" name="action" value="decline">Ne pas retenir</button>
                    </div>
                </form>
            @endforeach
            {{ $requests->withQueryString()->fragment('pilotes')->links() }}
        </details>
    @endif
    <div class="pd-head">
        <h3>Accès des entreprises · {{ $pilots->total() }}</h3>
        <small>État actuel · volumes du mois sélectionné</small>
    </div>
    @forelse($pilots as $pilot)
        @php
            $row = $companies[$pilot->id];
            $last = $decisions->get($pilot->id);
            $paused = $last?->decision === 'pause';
            $link = $row['link'];
            $cost = $row['cost'];
            $grant = $row['grant'];
            $issues = $row['activity']->issues;
        @endphp
        <article class="pd-firm" id="entreprise-{{ $pilot->id }}">
            <div class="pd-head">
                <div>
                    <h3>{{ $pilot->company_name ?: 'Entreprise à compléter' }}</h3>
                    <small>SIREN {{ $row['siren'] ?: 'à vérifier' }} · Compte n° {{ $pilot->id }}</small>
                </div>
                <span class="pd-pill {{ $paused || ! $row['verified'] ? 'warn' : 'ok' }}">{{ $paused ? 'Suspendu' : $row['stage'] }}</span>
            </div>
            <div class="pd-facts">
                <div><span>Vérifications</span>
                    @if($link)
                        <strong>Identité · {{ $states[$link->identity_status] ?? 'À vérifier' }}</strong>
                        <small>Entreprise · {{ $states[$link->company_status] ?? 'À vérifier' }}</small>
                        @if($row['address'])<small>{{ $row['address'] }}</small>@endif
                        @if($link->checked_at)<small>{{ $when($link->checked_at) }} (Paris)</small>@endif
                    @else
                        <strong>Aucune liaison</strong>
                    @endif
                </div>
                <div><span>Activité Prokejem</span>
                    <strong>{{ $countLabel($row['activity']->out, 'envoi') }} · {{ $countLabel($row['activity']->in, 'réception') }}</strong>
                    @if($row['volume']['threshold'])
                        <small @class(['pd-attention' => $row['volume']['level']])>Seuil actuel · {{ $row['volume']['threshold'] }} factures</small>
                        @if($row['volume']['level'])<small class="pd-attention">{{ $row['volume']['level'] === 100 ? 'Volume à réexaminer' : 'Seuil bientôt atteint' }}</small>@endif
                    @endif
                    <small @class(['pd-attention' => $issues])>{{ $countLabel($issues, 'dossier') }} à contrôler</small>
                    @if($row['reports']->isNotEmpty())
                        <small>Déclarations programmées · {{ $row['reports']['active'] ?? 0 }} en cours</small>
                        @if($row['reports']['review'] ?? 0)<small class="pd-attention">{{ $row['reports']['review'] }} à contrôler avec le professionnel</small>@endif
                    @endif
                    @if($link?->failures)<small class="pd-attention">{{ $countLabel($link->failures, 'échec') }} de relève</small>@endif
                </div>
                <div><span>Coût estimé HT</span>
                    <strong>{{ $cost ? $eur($cost['cost']) : ($row['local'] ? $eur($row['local']['cost']) : '—') }}</strong>
                    @if($cost)
                        <small>{{ $countLabel($cost['checks'], 'vérification') }} · {{ $countLabel($cost['units'], 'unité') }}</small>
                        @if($cost['checks'] > 1)<small class="pd-attention">Vérifications multiples à contrôler</small>@endif
                    @else
                        <small>{{ $usage['imported'] ? 'Aucune ligne correspondante' : 'En attente du relevé' }}</small>
                    @endif
                    @if($row['local'])<small>Estimation locale · {{ $eur($row['local']['cost']) }}</small>@endif
                </div>
                <div><span>{{ $row['only'] ? 'Vérification seule' : 'Autorisations' }}</span>
                    <strong>Envoi {{ $row['open']['send'] ? 'ouvert' : 'fermé' }}</strong>
                    <strong>Réception {{ $row['open']['receive'] ? 'ouverte' : 'fermée' }}</strong>
                    <small>{{ $row['commercial']['label'] }} · {{ $row['commercial']['included'] ? 'Formule éligible' : 'Échanges non inclus' }}</small>
                    @if($grant?->action === 'activate' && $grant->commercial_ref !== $row['commercial']['reference'])<small class="pd-attention">Accès suspendu. Vérifiez la formule puis fermez l’ancienne autorisation.</small>@endif
                    @if($grant?->action === 'draft')<small>Plan en attente de confirmation</small>@endif
                </div>
            </div>
            @include('admin.partner-controls')
        </article>
    @empty
        <p>{{ $search !== '' ? 'Aucun résultat. Vérifiez le nom ou le SIREN.' : 'Aucun compte sélectionné.' }}</p>
    @endforelse
    {{ $pilots->withQueryString()->fragment('pilotes')->links() }}
</div>
