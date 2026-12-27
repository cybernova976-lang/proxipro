<section class="ph-block ph-block--alt home-faq" id="questions-frequentes" aria-labelledby="home-faq-title">
    <div class="ph-wrap">
        <div class="ph-head">
            <div>
                <p class="ph-eyebrow">Avant de commencer</p>
                <h2 class="ph-title" id="home-faq-title">Quelques réponses, tout simplement.</h2>
            </div>
        </div>
        <div class="ph-faq">
            <details><summary>À quoi sert Prokejem ?</summary><p>{{ \App\Support\SeoStructuredData::IDENTITY }}
                Par exemple, si vous cherchez un jardinier, décrivez la surface à entretenir et votre commune. Vous pouvez aussi consulter les profils dans <a href="{{ route('providers.index') }}">l’annuaire</a>.
                <a href="{{ route('about') }}">Découvrir Prokejem</a>.</p></details>
            <details><summary>Puis-je créer un devis ou modifier un PDF sans déposer d’annonce ?</summary><p>Oui. Ouvrez <a href="{{ route('tools.index') }}">Prokejem Outils</a> pour
                <a href="{{ route('tools.create-quote') }}">préparer un devis</a>, <a href="{{ route('tools.create-invoice') }}">créer une facture</a>
                ou <a href="{{ route('tools.pdf-editor') }}">corriger un PDF scanné</a> depuis votre téléphone ou votre ordinateur.</p></details>
            <details><summary>Est-ce gratuit de publier un besoin ?</summary><p>L’inscription et la publication d’une demande sont gratuites. Le prix de la prestation est convenu avec le prestataire ; les options payantes sont présentées avant achat.</p></details>
            <details><summary>Faut-il un compte pour chercher un prestataire ?</summary><p>Les annonces et les profils publics sont consultables sans compte. Vous pouvez aussi préparer une demande. L’inscription est nécessaire pour publier et échanger dans la messagerie.</p></details>
            <details id="home-provider-pricing"><summary>Combien coûte un profil prestataire ?</summary><p>L’inscription et l’activation sont gratuites. Complétez votre profil, précisez votre statut et choisissez vos services. La vérification d’identité est facultative. Vous pouvez demander gratuitement le badge « Profil vérifié » pour rassurer vos clients. Les options de visibilité et les éventuels abonnements sont présentés avec leurs tarifs avant tout paiement. <a href="{{ route('public.provider-offers') }}">Voir les offres prestataires</a>.</p></details>
            <details><summary>Qui peut proposer des services et établir une facture ?</summary><p>Entreprises, indépendants et particuliers peuvent proposer leurs services selon leur statut. Chaque membre peut essayer les devis et factures pendant 7 jours sans carte. Sans abonnement à l’issue de l’essai, ses documents restent en lecture seule. Chacun facture sa propre prestation et reste responsable des mentions de ses documents ; PROKEJEM fournit l’outil de mise en relation. <a href="{{ route('legal.platform-rules') }}">Règles de la marketplace</a> · <a href="{{ route('legal.pro-terms') }}">Conditions de l’espace PRO</a>.</p></details>
            <details><summary>Y a-t-il des prestataires dans ma ville ?</summary><p>Indiquez votre ville dans <a href="{{ route('providers.index') }}">l’annuaire des prestataires</a>. Les services disponibles varient selon les lieux et les métiers. Confirmez la zone d’intervention et les dates avec le prestataire.</p></details>
            <details><summary>Que signifient les badges et les avis ?</summary><p>Le badge « Profil vérifié » indique un contrôle d’identité, pas une garantie de qualification. Les avis de mission affichés ici sont liés à des commandes terminées dont le paiement a été libéré. Vérifiez les compétences et assurances utiles à votre projet.</p></details>
        </div>
        <p class="ph-faq__contact">Une autre question ? <a href="{{ route('contact.index') }}">Contactez-nous</a>.</p>
    </div>
</section>
