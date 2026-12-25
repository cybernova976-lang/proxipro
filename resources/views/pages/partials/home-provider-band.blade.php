<section class="ph-block home-provider-invite" id="espace-prestataires" aria-labelledby="home-band-title">
    <div class="ph-wrap">
        <div class="ph-band">
            <div>
                <p class="ph-eyebrow">Vous avez un savoir-faire</p>
                <h2 id="home-band-title">Recevez les demandes qui vous correspondent.</h2>
                <p>Créez votre profil, indiquez vos métiers et votre zone d’intervention. Présentez vos services et vos réalisations.</p>
                <div class="ph-band__actions">
                    <a class="ph-btn-white" href="{{ route('register', ['continue' => 'provider']) }}">Créer mon profil prestataire <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
                    <a class="ph-band__link" href="{{ route('public.provider-offers') }}">Voir les offres prestataires</a>
                </div>
            </div>
            <ul>
                <li><i class="fas fa-bell" aria-hidden="true"></i><div><b>Des demandes ciblées</b><span>Selon vos métiers et votre zone d’intervention.</span></div></li>
                <li><i class="fas fa-file-invoice" aria-hidden="true"></i><div><b>Du devis à la facture</b><span>@if(config('einvoicing.controlled'))Factur-X et suivi des paiements. <a href="{{ route('tools.e-invoicing') }}">Envoi et réception via SUPER PDP après activation</a>.@elseif(\App\Services\Recovery\PrivateR2::hasRecentBackup())PDF privés avec sauvegarde chiffrée chaque nuit.@else Rédigés en ligne, remis au client en PDF.@endif</span></div></li>
                <li><i class="fas fa-credit-card" aria-hidden="true"></i><div><b>Paiement en ligne</b><span>Versé après la confirmation de votre client.</span></div></li>
            </ul>
        </div>
    </div>
</section>
