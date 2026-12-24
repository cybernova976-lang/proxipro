<section class="fx-card fx-tint">
    <div class="fx-kicker">Réception et suivi</div>
    @if($ready)
        @php($reception = \App\Services\EInvoicing\PartnerInbox::open($partner))
        <h2>{{ $partner->company_name }}</h2>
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
                    <button class="fx-btn">{{ $partner->more ? 'Poursuivre la relève' : ($reception ? 'Relever les factures' : 'Actualiser les statuts') }}</button>
                </form>
                @if(config('einvoicing.partner.auto_sync') === true || $partner->auto_sync)
                    <form method="post" action="{{ route('pro.einvoices.partner.automatic') }}">@csrf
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
