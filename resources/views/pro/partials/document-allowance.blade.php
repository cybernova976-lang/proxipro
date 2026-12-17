<div class="pk-doc-allowance text-md-end" data-doc-allowance="{{ $allowance['type'] }}">
    @if($allowance['can_create'])
        <a href="{{ $createUrl }}" class="btn btn-pro-primary">
            <i class="fas fa-plus me-1" aria-hidden="true"></i> {{ $createLabel }}
        </a>
        <p class="small text-muted mb-0 mt-1" data-doc-allowance-count>
            @if($allowance['state'] === 'premium')
                Premium actif : {{ $allowance['type'] === 'quote' ? 'devis' : 'factures' }} sans limite.
            @elseif($allowance['state'] === 'trial')
                Essai en cours jusqu’au {{ $allowance['end']->format('d/m/Y à H:i') }}
            @else
                7 jours gratuits sans carte dès la première création.
            @endif
        </p>
    @else
        <p>Essai terminé · Lecture seule</p>
        @if($proSubscriptionsEnabled ?? false)
            <a href="{{ route('pro.subscription') }}" class="btn btn-pro-primary" data-doc-allowance-premium>Choisir mon abonnement</a>
        @else
            <p>{{ \App\Services\CommercialDocumentAllowance::SUBSCRIPTIONS_CLOSED }}</p>
        @endif
    @endif
</div>
