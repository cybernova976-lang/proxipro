<section class="card biz-help" aria-labelledby="biz-title">
    @switch($tool)
        @case('micro-invoice')
            <h2 id="biz-title">Comment facturer en micro-entreprise ?</h2>
            <p>Indiquez votre nom et votre prénom, votre adresse et votre SIRET. Le modèle présente l’identité de l’entrepreneur individuel et le numéro de facture. Contrôlez la suite de votre numérotation avant de valider.</p>
            <h3>Faut-il ajouter de la TVA ?</h3>
            <p>Un micro-entrepreneur peut être en franchise en base ou facturer de la TVA. Pour une mission à 500 € HT, le client règle 500 € en franchise ou 600 € au taux de 20 %. Vérifiez votre situation dans la <a href="https://entreprendre.service-public.gouv.fr/vosdroits/F36244">fiche fiscale du micro-entrepreneur</a>.</p>
            @break
        @case('work-quote')
            <h2 id="biz-title">Comment chiffrer un chantier ?</h2>
            <p>Précisez les unités dans la désignation. Pour un chantier de peinture, 25 m² de préparation à 8 € et 25 m² de peinture à 16 € donnent 600 € HT. Ajoutez séparément les fournitures et les déplacements qui restent à facturer.</p>
            <h3>Avant de faire signer le devis</h3>
            <p>Contrôlez les dates, les modalités d’exécution, les assurances, les informations sur les déchets et les mentions propres à votre activité. Précisez aussi si le devis est payant. Consultez les <a href="https://www.economie.gouv.fr/dgccrf/les-fiches-pratiques/devis">indications de la DGCCRF sur les devis</a>.</p>
            @break
        @case('no-vat-invoice')
            <h2 id="biz-title">Quelle mention mettre sur une facture sans TVA ?</h2>
            <p>Le motif dépend de votre opération. La franchise en base, l’autoliquidation et une exonération liée à l’activité ont des conditions différentes. Le générateur inscrit le motif retenu ou vous invite à préciser sa référence.</p>
            <h3>Comment vérifier le montant ?</h3>
            <p>Pour trois interventions à 150 € sans TVA, le total à régler est de 450 €. Précisez le motif de non-application de la TVA qui correspond à votre opération. Vérifiez le <a href="https://www.impots.gouv.fr/professionnel/les-regimes-dimposition-la-tva">régime applicable sur impots.gouv.fr</a>.</p>
            @break
        @case('deposit-invoice')
            <h2 id="biz-title">Comment calculer la facture d’acompte ?</h2>
            <p>Sur un contrat de 1 000 € HT soumis à 20 % de TVA, un acompte de 30 % représente 300 € HT et 60 € de TVA. Le client règle 360 € TTC. Il reste 840 € TTC si les prestations restent identiques.</p>
            <h3>Comment éviter de facturer deux fois ?</h3>
            <p>Indiquez la référence du contrat et détaillez la prestation dans l’objet. Pour un devis accepté dans votre espace pro, créez l’acompte depuis sa fiche pour le rattacher à la facture finale. Un acompte préparé séparément ici devra être pris en compte lors du calcul du solde.</p>
            @break
        @case('service-quote')
            <h2 id="biz-title">Facturer à l’heure ou au forfait ?</h2>
            <p>Pour une intervention de durée variable, indiquez l’unité et la quantité prévue. Quatre heures de conseil à 60 € et un rapport au forfait de 110 € représentent 350 € HT. Pour un forfait, décrivez précisément ce que le client recevra.</p>
            <h3>Quels éléments faire valider ?</h3>
            <p>Précisez les livrables, les délais, les frais annexes, le nombre de retouches et les conditions d’acompte. Gardez une trace de l’accord du client avant de démarrer la mission.</p>
            @break
        @case('quote-to-invoice')
            <h2 id="biz-title">Comment transformer un devis accepté en facture ?</h2>
            <p>Choisissez votre devis. Le générateur reprend le client, les prestations, les remises et les taux de TVA. Vérifiez la date de livraison ou d’exécution, les éventuels changements de prix acceptés et l’échéance. Le devis conserve son numéro et la facture reçoit le sien.</p>
            <h3>Un acompte a déjà été versé ?</h3>
            <p>Pour 1 200 € TTC de travaux et un acompte déjà facturé de 360 €, le solde est de 840 €. Pour un devis suivi dans l’espace pro, passez par sa fiche pour retrouver les acomptes liés. En saisie manuelle, vérifiez les références et les montants avant d’émettre la facture. Un PDF externe peut être retranscrit dans le formulaire.</p>
            @break
    @endswitch
    @if($invoice)
        <p>Vous préparez un PDF. Pour savoir quand passer par une plateforme agréée, <a href="{{ route('tools.e-invoicing') }}#calendrier" target="_blank" rel="noopener">vérifiez vos démarches de facturation électronique</a>.</p>
    @endif
</section>
