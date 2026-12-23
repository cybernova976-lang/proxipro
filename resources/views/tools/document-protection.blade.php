<aside class="doc-protection" aria-label="Protection des documents">
    <svg width="26" height="28" viewBox="0 0 24 26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M12 2 3 6v6c0 5 4 9 9 12 5-3 9-7 9-12V6Z"/>
        <path d="m8 13 3 3 5-6"/>
    </svg>
    <div>
        <strong>Vos devis et factures restent accessibles</strong>
        <p>Retrouvez les PDF émis depuis votre compte dans votre espace privé, même après la fin de votre abonnement, tant que votre compte reste ouvert.</p>
        @if(\App\Services\Recovery\PrivateR2::hasRecentBackup())
            <p>Chaque nuit, Prokejem vérifie vos documents et en conserve une copie de secours chiffrée dans l’Union européenne. <a href="{{ route('legal.privacy') }}#conservation">Durées de conservation</a></p>
        @endif
    </div>
</aside>
