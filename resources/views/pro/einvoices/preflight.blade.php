@php
    $fxRoute = $preflight['route'];
    $fxMoney = fn ($n) => number_format($n, 2, ',', ' ').' '.$invoice->currency;
@endphp
<section class="pro-card mb-3" id="controle-facture" style="scroll-margin-top:6rem">
    <h2 class="pro-card-title">{{ $preflight['draft'] ? 'Contrôler le brouillon' : 'Rapprocher les montants' }}</h2>
    @if($preflight['draft'])
        <p>Cette simulation ne réserve aucun numéro. Elle ne consulte ni l’annuaire ni SUPER PDP.</p>
        <form id="fx-diagnostic" class="row g-2 align-items-end mb-3" method="get" action="{{ route('pro.invoices.show', $invoice) }}#controle-facture">
            @foreach(['destination'=>'Établissement du client', 'operation'=>'Lieu de l’opération'] as $name => $label)
                <label class="col-md-4">{{ $label }}
                    <select class="form-select" name="{{ $name }}" required>
                        <option value="">Choisir le territoire</option>
                        @foreach(\App\Support\CommercialIdentity::TERRITORIES as $key => $title)
                            <option value="{{ $key }}" @selected(($name==='operation' ? $preflight['operation'] : $fxRoute['destination']) === $key)>{{ $title }}</option>
                        @endforeach
                    </select>
                </label>
            @endforeach
            <label class="col-md-4" id="fx-country">Pays du client hors France
                <select class="form-select" name="country">
                    <option value="">À préciser si nécessaire</option>
                    @foreach(\App\Services\EInvoicing\Routing::FOREIGN as $key => $title)
                        <option value="{{ $key }}" @selected($preflight['country']===$key)>{{ $title }}</option>
                    @endforeach
                </select>
            </label>
            @if($invoice->client_type === 'business')
                <label class="col-md-6"><input type="checkbox" class="form-check-input" name="public" value="1" @checked($fxRoute['public'])> Acheteur public</label>
            @endif
            <div class="col-auto"><button class="btn btn-pro-primary">Vérifier sans émettre</button></div>
        </form>
        <p id="fx-recheck" hidden role="status">Vos choix ont changé. Cliquez sur « Vérifier sans émettre » pour actualiser le résultat avant de finaliser.</p>
        <div id="fx-result">
        @if($preflight['errors'])
            <div class="alert alert-warning"><strong>À corriger avant émission</strong>
                <ul class="mb-0">@foreach($preflight['errors'] as $message => $target)
                    <li>{{ $message }} <a href="{{ route('pro.invoices.edit',$invoice) }}#{{ $target }}">Corriger →</a></li>
                @endforeach</ul>
            </div>
        @elseif($preflight['tested'])
            <p class="text-success fw-semibold">Contrôles locaux réussis · XML généré en mémoire. La plateforme n’a pas encore validé ce document.</p>
        @else
            <p>Pour tester la génération XML, précisez le territoire et, à l’étranger, le pays du client.</p>
        @endif
        @if($fxRoute['destination'])
            <p><strong>{{ \App\Services\EInvoicing\Routing::LABELS[$fxRoute['route']] }}</strong> · {{ $fxRoute['advice'] }}
            @if($fxRoute['public'])<a href="https://chorus-pro.gouv.fr/" rel="noopener noreferrer" target="_blank">Ouvrir Chorus Pro ↗</a>@endif</p>
        @endif
        </div>
        <script>
        document.addEventListener('DOMContentLoaded', function () {
            const form = document.getElementById('fx-diagnostic');
            const country = document.getElementById('fx-country');
            const strict = document.querySelectorAll('input[name="require_facturx"]');
            function syncCountry() {
                country.hidden = form.elements.destination.value !== 'other';
                form.elements.country.disabled = country.hidden;
                form.elements.country.required = !country.hidden;
            }
            syncCountry();
            strict.forEach(box => box.addEventListener('change', () => strict.forEach(item => item.checked = box.checked)));
            form.addEventListener('change', function () {
                syncCountry();
                document.getElementById('fx-result').hidden = true;
                document.getElementById('fx-recheck').hidden = false;
                strict.forEach(box => box.form.querySelectorAll('button[type="submit"]').forEach(button => button.disabled = true));
            });
        });
        </script>
    @endif
    @foreach($preflight['notes'] as $note)<p>{{ $note }}</p>@endforeach
    <details @if(count($preflight['rates'])>1 || $preflight['deposit'] || $invoice->partial_received > 0) open @endif>
        <summary class="fw-semibold">TVA et règlements · {{ $invoice->isCreditNote() ? 'Avoir' : 'Total TTC' }} {{ $fxMoney($invoice->total) }}</summary>
        <div class="table-responsive"><table class="table table-sm">
            <thead><tr><th>Taux</th><th>Base HT</th><th>TVA</th>@if($preflight['remaining'])<th>Solde TTC</th>@endif</tr></thead>
            <tbody>@foreach($preflight['rates'] as $rate)
                <tr><td>{{ $rate['rate'] }} %</td><td>{{ $fxMoney($rate['base']) }}</td><td>{{ $fxMoney($rate['tax']) }}</td>
                    @if($preflight['remaining'])<td>{{ $fxMoney($preflight['remaining'][number_format($rate['rate'],2,'.','')] / 100) }}</td>@endif
                </tr>
            @endforeach</tbody>
        </table></div>
        @if(!$invoice->isCreditNote() && $invoice->status !== 'cancelled')
            <p>Acomptes déduits {{ $fxMoney($preflight['deposit']) }} · Avoirs {{ $fxMoney($invoice->credited_total) }} · Règlements partiels {{ $fxMoney($invoice->partial_received) }}</p>
            <strong>Reste à payer {{ $fxMoney($preflight['due']) }}</strong>
        @endif
    </details>
</section>
