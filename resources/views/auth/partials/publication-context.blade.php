@if(session()->has(\App\Models\ToolDocument::RESUME))
<p class="mb-6 rounded-xl border border-indigo-100 bg-indigo-50 p-4 text-sm text-indigo-900">
    @if(\App\Support\DemandPublicationContinuation::toolResume(request()))
        Après connexion, vous reviendrez dans Prokejem Outils. Si votre document est ouvert dans un autre onglet, gardez-le ouvert pour terminer votre téléchargement.
    @elseif(session(\App\Models\ToolDocument::RESUME) === 'e-invoicing')
        Vous retrouverez la préparation de votre entreprise dans l’espace Pro. La connexion à SUPER PDP est facultative. Chaque sens d’échange nécessite une vérification et une autorisation.
    @elseif(session(\App\Models\ToolDocument::RESUME) === 'dashboard')
        Vous accéderez directement à votre tableau de bord pro pour créer et suivre vos documents.
    @else
        Votre document est sauvegardé. Vous le retrouverez dans votre espace pro après connexion. Essai de 7 jours sans carte pour les nouveaux utilisateurs du générateur.
    @endif
</p>
@elseif($contactAd = \App\Support\DemandPublicationContinuation::pendingAd(request()))
<div class="mb-6 rounded-xl border border-indigo-100 bg-indigo-50 p-4 text-sm text-indigo-900">
    <p class="font-semibold mb-1">Retrouvez cette publication après connexion</p>
    <p class="mb-0">{{ Str::limit($contactAd->title, 100) }}</p>
</div>
@elseif(session()->has(\App\Support\DemandPublicationContinuation::PROFILE_SESSION_KEY))
<p class="mb-6 rounded-xl border border-indigo-100 bg-indigo-50 p-4 text-sm text-indigo-900">
    Après connexion, vous retrouverez le profil choisi pour écrire votre message.
</p>
@endif
