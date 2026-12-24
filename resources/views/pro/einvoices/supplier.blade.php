<small>Fournisseur · {{ $meta['counterparty'] }}@if(!empty($meta['buyer']))<br>Destinataire · SIREN {{ $meta['buyer'] }}@endif</small>
<a href="{{ route('pro.einvoices.purchases') }}">Classer et suivre mes dépenses →</a>
@if(!empty($meta['issue_date']))<small>Émise le {{ $meta['issue_date'] }} @if(!empty($meta['due_date'])) · Échéance {{ $meta['due_date'] }} @endif</small>@endif
@if(!$doc->remote_id)
    <p>Import personnel. Aucun envoi à SUPER PDP. @if($doc->state === 'replaced')Le même original a été reçu par SUPER PDP et le suivi a été transféré.@endif</p>
@elseif(in_array($doc->state,['pending','uncertain']))
    <p>La réponse reste à confirmer. Actualisez le journal avant de contacter le fournisseur. Le renvoi est bloqué.</p>
@elseif($ready && !$readonly && \App\Services\EInvoicing\PartnerInbox::canReply($doc,$partner))
    <p>Vérifiez l’original, le montant et la prestation. Votre réponse sera transmise au fournisseur. Elle ne déclenche aucun paiement.</p>
    @foreach(['approve'=>'Approuver', 'refuse'=>'Refuser'] as $choice=>$label)
        <details>
            <summary>{{ $label }} la facture</summary>
            <form method="post" class="fx-stack" action="{{ route('pro.einvoices.partner.reply', $doc) }}">@csrf
                <input type="hidden" name="decision" value="{{ $choice }}">
                @if($choice === 'refuse')
                    <label>Motif de refus<select name="reason" required><option value="">Choisir un motif</option>
                        @foreach(\App\Services\EInvoicing\Exchange::REASONS as $key=>$reason)<option value="{{ $key }}">{{ $reason }}</option>@endforeach
                    </select></label>
                @endif
                <label class="fx-check"><input type="checkbox" name="confirm" required> Je confirme {{ $choice === 'approve' ? 'l’approbation' : 'le refus' }} de {{ $meta['number'] }}.</label>
                <button class="fx-btn">{{ $choice === 'approve' ? 'Transmettre mon accord' : 'Transmettre mon refus' }}</button>
            </form>
        </details>
    @endforeach
@else
    <p>Consultez le journal pour vérifier les réponses. Si une action reste nécessaire, vérifiez aussi votre espace SUPER PDP.</p>
@endif
