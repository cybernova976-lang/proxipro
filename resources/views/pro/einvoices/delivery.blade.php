@isset($checklist)
    <h3 class="fx-before">Avant le dépôt</h3>
    <ul class="fx-diagnostics">
        @foreach($checklist['items'] as $name => $issue)
            <li @class(['needs' => $issue !== null])>
                <strong>{{ $name }}</strong>
                @if($issue)<small>{{ $issue }}</small>@else<span>Vérifié</span>@endif
            </li>
        @endforeach
    </ul>
    <small>Prokejem contrôle le dossier localement. SUPER PDP vérifiera le fichier lors de la demande d’envoi.</small>
    @if($expired && $checklist['canReview'])
        <p class="fx-notice">Le contrôle de l’adresse a expiré après 10 minutes. Vérifiez à nouveau le destinataire.</p>
    @endif
@endisset
@if($doc->state === 'replaced')
    <p>Cette ancienne copie reste disponible pour consultation. Retrouvez la nouvelle dans « Mes Factur-X ».</p>
@elseif($doc->remote_id)
    <p>SUPER PDP a accusé réception du fichier. Le dépôt ne confirme ni la livraison au client ni son règlement.</p>
@elseif(in_array($doc->state, ['pending','uncertain']))
    <p class="fx-notice">Le dépôt reste à confirmer. Tout nouvel envoi est bloqué pour éviter une facture en double.</p>
    @if($sending && ! $readonly)
        <form class="fx-stack" method="post" action="{{ route('pro.einvoices.partner.reconcile', $doc) }}">@csrf
            <button class="fx-btn">Rechercher le dépôt sans renvoyer</button>
        </form>
    @endif
@elseif($checklist['canReview'] ?? false)
    @if(\App\Services\EInvoicing\OperationApproval::enforced())
        @php($trustRule = \App\Services\EInvoicing\InvoiceTrust::active(auth()->user(), $partner, 'send'))
        @php($autonomy = \App\Services\EInvoicing\PartnerGrants::latest($partner))
        @if($trustRule && $autonomy?->monthly_limit && (\App\Services\EInvoicing\RecurringExchange::usage($partner->siren) >= $autonomy->monthly_limit || \App\Services\EInvoicing\RecurringExchange::usage() >= \App\Services\EInvoicing\PartnerCommerce::rules()['budget']))
            <p class="fx-notice">Plafond mensuel atteint. Chaque nouveau dépôt nécessite une validation individuelle.</p>
        @elseif($trustRule && \App\Services\EInvoicing\InvoiceTrust::used($partner->siren) >= $trustRule->daily_limit)
            <p class="fx-notice"><strong>Plafond quotidien atteint.</strong> Pour poursuivre aujourd’hui, demandez la validation de chaque dépôt. Les envois directs reprennent à minuit, heure de Paris, si votre autorisation reste valide.</p>
        @elseif($trustRule)
            <p class="fx-notice"><strong>Envoi direct.</strong> Après votre confirmation, Prokejem vérifiera le destinataire et déposera la facture sans attendre de validation administrative.</p>
        @else
            <p class="fx-notice"><strong>Validation préalable.</strong> Chaque contrôle d’adresse et chaque dépôt exigent un accord. Sans accord, le bouton enregistre une demande. Après validation, revenez confirmer l’action. L’adresse sera vérifiée à nouveau avant le dépôt.</p>
        @endif
    @endif
    @if($review && $review['link'] === $partner->id)
        @php($active = isset($review['entries'][$meta['address']]))
        @if($active)
            <div class="fx-receipt">
                <strong>Adresse active dans l’annuaire</strong>
                <p>{{ $review['entries'][$meta['address']] ?: $meta['counterparty'] }} · SIREN {{ $meta['buyer'] }}</p>
                <code>{{ $meta['address'] }}</code>
                <p>{{ $meta['number'] }} · <b>{{ \App\Support\Money::eur($meta['total']) }} TTC</b></p>
            </div>
            @if(config('einvoicing.partner.send') === true)
                <form class="fx-stack" method="post" data-dispatch action="{{ route('pro.einvoices.partner.send', $doc) }}">@csrf
                    <input type="hidden" name="nonce" value="{{ $review['nonce'] }}">
                    <label class="fx-check"><input type="checkbox" name="confirm" required> Je confirme le client, le montant et l’envoi réel de cette facture par SUPER PDP.</label>
                    <button class="fx-btn">Envoyer la facture électronique</button>
                </form>
            @else
                <p>Adresse vérifiée. Le dépôt réel est désactivé.</p>
            @endif
        @else
            <p class="fx-notice">Cette adresse n’est pas active. Aucun dépôt. {{ $review['entries'] ? 'Choisissez une autre adresse du client.' : 'Demandez au client de vérifier son inscription dans l’annuaire.' }}</p>
        @endif
        @if($choices = array_diff_key($review['entries'], [$meta['address'] => true]))
            <details @if(! $active) open @endif>
                <summary>Changer l’adresse de facturation</summary>
                <form method="post" class="fx-stack" action="{{ route('pro.einvoices.partner.reroute', $doc) }}">@csrf
                    @include('pro.einvoices.addresses', ['options' => $choices])
                    <label class="fx-check"><input name="confirm" type="checkbox" required> Je confirme cette nouvelle adresse. L’ancienne copie restera consultable.</label>
                    <button class="fx-btn alt">Créer la copie corrigée</button>
                </form>
            </details>
        @endif
    @endif
    <form method="post" class="fx-stack" action="{{ route('pro.einvoices.partner.review', $doc) }}">@csrf
        <button @class(['fx-btn','alt' => $review])>{{ $review ? 'Actualiser l’adresse' : 'Vérifier le destinataire' }}</button>
    </form>
    <small>Seul le SIREN du client est utilisé pour interroger l’annuaire. Cette vérification n’envoie aucune facture.</small>
@else
    <a href="{{ route('pro.einvoices.partner.index') }}">Vérifier mon accès à SUPER PDP →</a>
@endif
