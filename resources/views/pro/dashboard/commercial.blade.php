@php($access = \App\Services\DocumentAccess::for($user))
<section class="workbench" aria-label="Activité commerciale">
    <header class="wb-heading">
        <div>
            <p class="wb-date">{{ Str::ucfirst(now()->locale('fr')->isoFormat('dddd D MMMM YYYY')) }}</p>
            <h1>Bonjour, {{ $user->company_name ?: $user->name }}</h1>
        </div>
        @unless($access['readonly'])
        <div class="wb-actions">
            <a href="{{ route('pro.quotes.create') }}"><span aria-hidden="true">＋</span> Nouveau devis</a>
            <a href="{{ route('pro.invoices.create') }}"><span aria-hidden="true">＋</span> Nouvelle facture</a>
        </div>
        @endunless
    </header>
    @if(!$resume || $resume->is_draft || $resume->canDownload() || $access['state'] !== 'available')
        @include('pro.partials.document-trial')
    @endif
    @if($resume)
        <div class="wb-resume">
            @if($resume->is_draft)
                <div>
                    <p class="wb-date">Prokejem Outils · Brouillon privé</p>
                    <h2>{{ $access['readonly'] ? 'Consulter' : 'Reprendre' }} {{ $resume->kind === 'quote' ? 'mon devis' : 'ma facture' }}</h2>
                    <p>{{ Str::limit($resume->payload['subject'] ?? $resume->payload['client_name'] ?? 'Continuez votre saisie', 80) }}</p>
                    <small>Votre saisie est conservée dans votre compte. Aucun numéro n’a été utilisé.</small>
                </div>
                @if($access['readonly'])
                    <div>
                        <strong>{{ $resume->payload['client_name'] ?? '' }}</strong>
                        @foreach($resume->payload['items'] ?? [] as $line)
                            <p>{{ $line['description'] ?? '' }} · {{ $line['quantity'] ?? '' }} × {{ $line['unit_price'] ?? '' }} €</p>
                        @endforeach
                    </div>
                @else
                <a class="wb-go" href="{{ route('tool-documents.edit', $resume) }}">Continuer la création →</a>
                @endif
            @else
                @include('tools.document-preview', [
                    'document' => $resume, 'data' => $resume->payload, 'invoice' => $resume->kind === 'invoice',
                    'tool' => 'create-'.$resume->kind,
                ])
            @endif
        </div>
    @endif
    <div class="wb-overview">
        <div class="wb-chart">
            <p>Encaissé ce mois-ci · <a href="{{ route('pro.finance.index') }}">Mes finances →</a></p>
            <strong>{{ \App\Support\Money::eur($trend->last()['amount']) }}</strong>
            <div class="wb-plot" role="group" aria-label="Encaissements nets sur six mois">
                @foreach($trend as $point)
                    @php($caption = $point['label'].' · '.\App\Support\Money::eur($point['amount']))
                    <div class="wb-point" tabindex="0" aria-label="{{ $caption }}">
                        <span class="wb-value" aria-hidden="true">{{ \App\Support\Money::eur($point['amount']) }}</span>
                        <span class="wb-bar" style="--level:{{ max(0, round($point['amount'] / max(1, $trend->max('amount')), 4)) }}"></span>
                        <span>{{ $point['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>
        <div class="wb-stats">
            <a href="{{ route('pro.invoices') }}">
                <span class="wb-icon" aria-hidden="true">↙</span>
                <span>À encaisser<small>{{ $outstanding->qty }} {{ $outstanding->qty > 1 ? 'factures en attente' : 'facture en attente' }}</small></span>
                <strong>{{ \App\Support\Money::eur($outstanding->amount) }}</strong>
            </a>
            <a href="{{ $urgent ? route('pro.invoices.show', $urgent) : route('pro.invoices') }}">
                <span class="wb-icon" aria-hidden="true">◷</span>
                <span>Dont en retard<small>{{ $urgent ? 'À vérifier · '.Str::limit($urgent->client_name, 24) : 'Aucune échéance dépassée' }}</small></span>
                <strong>{{ \App\Support\Money::eur($overdue->amount) }}</strong>
            </a>
            <a href="{{ route('pro.quotes') }}">
                <span class="wb-icon" aria-hidden="true">↗</span>
                <span>Devis sans réponse<small>Envoyés et encore valables</small></span>
                <strong>{{ $awaiting }}</strong>
            </a>
        </div>
    </div>
    @if($isPro)
        @include('pro.dashboard.invoicing')
    @endif
    @include('pro.dashboard.documents')
</section>
