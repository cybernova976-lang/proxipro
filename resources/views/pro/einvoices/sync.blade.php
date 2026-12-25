<section id="reception" class="fx-card fx-tint">
    <div class="fx-kicker">Réception et suivi</div>
    @if($ready)
        @php
            $reception = \App\Services\EInvoicing\PartnerInbox::open($partner);
            $syncGrant = \App\Services\EInvoicing\PartnerGrants::latest($partner);
            $canAuto = \App\Services\EInvoicing\PartnerGrants::allows(auth()->user(), $partner, 'automatic');
            $polling = $canAuto && \App\Services\EInvoicing\RecurringExchange::polling(auth()->user(), $partner);
        @endphp
        <h2>{{ $partner->company_name }}</h2>
        @if($reception && ! in_array('active', $partner->addresses ?? [], true))
            <p class="fx-notice">Réception autorisée, adresse active à confirmer. <a href="{{ route('pro.einvoices.partner.index') }}">Vérifier mon adresse →</a></p>
        @endif
        @if($canAuto)
            <p><strong>{{ $polling ? 'Relève automatique active' : 'Relève automatique disponible' }}</strong> · Toutes les cinq minutes, Prokejem consulte les statuts{{ $reception ? ' et importe jusqu’à cinq factures fournisseurs' : '' }}. Vous pouvez arrêter à tout moment. Aucune réponse ni déclaration n’est envoyée par la relève.</p>
        @elseif($partner->auto_sync)
            <p class="fx-notice">Relève automatique suspendue. Vérifiez vos droits et l’adresse de réception.</p>
        @endif
        @if($syncGrant?->monthly_limit)
            <small>{{ \App\Services\EInvoicing\RecurringExchange::usage($partner->siren) }} / {{ $syncGrant->monthly_limit }} opérations sans validation individuelle ce mois-ci, tous sens confondus. Au plafond, utilisez la validation individuelle.</small>
        @endif
        @if($partner->failures)
            <p class="fx-notice" role="alert">Relève interrompue. La reprise repart du dernier élément conservé. Vérifiez la connexion et les originaux chez SUPER PDP.</p>
        @endif
        <p>{{ $reception ? 'La relève récupère les factures fournisseurs et les statuts de vos dossiers.' : 'Seuls les statuts de vos envois sont relevés. Consultez vos achats sur votre plateforme de réception.' }}</p>
        @if($partner->failures && $partner->retry_at && $partner->auto_sync && config('einvoicing.partner.auto_sync'))
            <p class="fx-notice">Relève interrompue. Nouvelle tentative à partir de {{ $partner->retry_at->timezone('Europe/Paris')->format('H:i') }} (Paris). Les dossiers déjà récupérés sont conservés.</p>
        @endif
        <small>{{ $partner->synced_at ? 'Dernière relève le '.$partner->synced_at->timezone('Europe/Paris')->format('d/m/Y à H:i').' (Paris)' : 'Aucune relève effectuée' }}{{ $partner->more ? ' · Suite disponible' : '' }}</small>
        @unless($readonly)
            <div class="fx-actions">
                <form method="post" action="{{ route('pro.einvoices.partner.sync') }}">@csrf
                    @if($polling)
                        <input type="hidden" name="grant" value="{{ $syncGrant->id }}">
                        <button class="fx-btn" name="scheduled" value="1">Relever maintenant</button>
                        <button class="fx-btn alt">Demander une relève individuelle</button>
                    @else
                    <button class="fx-btn">{{ $partner->more ? 'Poursuivre la relève' : ($reception ? 'Relever les factures' : 'Actualiser les statuts') }}</button>
                    @endif
                </form>
                @if($canAuto || $partner->auto_sync)
                    <form method="post" action="{{ route('pro.einvoices.partner.automatic') }}">@csrf
                        <input type="hidden" name="grant" value="{{ $syncGrant?->id }}">
                        <button class="fx-btn alt" name="active" value="{{ (int)!$partner->auto_sync }}">{{ $partner->auto_sync ? 'Arrêter la relève automatique' : 'Activer la relève toutes les 5 min' }}</button>
                    </form>
                @endif
            </div>
            @if($partner->auto_sync && config('einvoicing.partner.auto_sync') !== true)<small>Relève automatique suspendue par le service.</small>@endif
        @endunless
    @else
        <h2>Recevoir mes factures fournisseurs</h2>
        <p>La réception nécessite une entreprise vérifiée et une adresse active chez SUPER PDP. Vos anciennes copies restent accessibles.</p>
    @endif
    <a href="{{ route('pro.einvoices.partner.index') }}">{{ $partner ? 'Vérifier ma connexion' : 'Préparer mon entreprise' }} →</a>
</section>
