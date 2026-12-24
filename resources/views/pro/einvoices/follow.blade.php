<section class="fx-card" id="suivi-interne">
    <div class="fx-kicker">Suivi interne · privé</div>
    <h2>{{ $alert || $doc->state === 'pending' ? 'Comment traiter ce retour ?' : 'Historique des démarches' }}</h2>
    @if($alert || $doc->state === 'pending')<p>{{ \App\Services\EInvoicing\FollowUp::guide($doc) }}</p>@endif
    <div class="fx-actions">
        <a href="#journal-facture">Voir le motif ↓</a>
        @if($doc->direction === 'out' && $doc->pro_invoice_id)
            <a href="{{ route('pro.invoices.show', $doc->pro_invoice_id) }}#pkAdjustTitle">Facture et avoirs →</a>
        @endif
        <a href="{{ route('contact.index') }}">Contacter Prokejem →</a>
    </div>
    <small>Référence à communiquer au support · {{ $doc->reference }}</small>
    @unless($readonly || $history->currentPage() !== 1)
        <form class="fx-stack mt-3" method="post" action="{{ route('pro.einvoices.follow',$doc) }}">@csrf
            <input type="hidden" name="state" value="{{ $doc->state }}">
            <input type="hidden" name="previous" value="{{ $history->first()?->id ?? 0 }}">
            <label>Ma démarche
                <select class="form-select" name="action">
                    @foreach(\App\Services\EInvoicing\FollowUp::ACTIONS as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Note privée facultative<textarea class="form-control" rows="2" name="note" maxlength="600" placeholder="Ex. Justificatif demandé au fournisseur"></textarea></label>
            <small>Aucun envoi. Terminer le suivi ne modifie ni le statut officiel ni les alertes de la plateforme.</small>
            <div><button class="fx-btn">Enregistrer ma démarche</button></div>
        </form>
    @endunless
    @foreach($history as $entry)
        <p class="mt-2"><strong>{{ \App\Services\EInvoicing\FollowUp::ACTIONS[$entry->action] }}</strong>
            · {{ \Illuminate\Support\Carbon::parse($entry->created_at)->timezone('Europe/Paris')->format('d/m/Y à H:i') }} (Paris)
            · {{ $states[$entry->state] ?? $entry->state }}<br>{{ $entry->note }}</p>
    @endforeach
    {{ $history->fragment('suivi-interne')->links() }}
</section>
