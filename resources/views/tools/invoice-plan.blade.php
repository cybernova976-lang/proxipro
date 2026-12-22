<section class="fe-plan" id="calendrier" aria-labelledby="titre-calendrier">
    <h2 id="titre-calendrier">Quelles démarches pour mon entreprise ?</h2>
    <p>Ces repères concernent les entreprises établies en France et assujetties à la TVA, même en franchise en base. <a href="#cas-particuliers">Vérifier les exceptions</a></p>

    <div class="fe-picker" hidden>
        <div class="fe-choices">
            <label>Mon entreprise
                <select id="fe-company">
                    <option value="">Choisir ma catégorie</option>
                    <option value="micro">Micro-entreprise</option>
                    <option value="pme">TPE ou PME</option>
                    <option value="eti">ETI ou grande entreprise</option>
                </select>
            </label>
            <label>Je facture
                <select id="fe-client">
                    <option value="">Choisir mes clients</option>
                    <option value="entreprise">Des entreprises en France</option>
                    <option value="particulier">Des particuliers</option>
                    <option value="mixte">Entreprises et particuliers</option>
                    <option value="etranger">Une entreprise à l’étranger</option>
                    <option value="public">Un acheteur public</option>
                </select>
            </label>
        </div>
        <div class="fe-advice" aria-live="polite" aria-atomic="true">
            <p class="fe-prompt">Choisissez votre catégorie et vos clients pour voir vos démarches, sans inscription.</p>
            <div class="fe-answer" hidden>
                <div class="fe-task">
                    <h3>Vos achats</h3>
                    <strong>Depuis le 1er septembre 2026</strong>
                    <p>Vous devez pouvoir recevoir les factures électroniques de vos fournisseurs. Vérifiez que la réception est activée sur votre plateforme agréée.</p>
                    <a href="#exemple-reception">Voir un exemple de réception →</a>
                </div>
                <div class="fe-task">
                    <h3>Vos ventes</h3>
                    <div data-client="entreprise particulier mixte etranger">
                        <strong data-company="micro pme">Dès le 1er septembre 2027</strong>
                        <strong data-company="eti">Depuis le 1er septembre 2026</strong>
                    </div>
                    <p data-client="entreprise">Pour les opérations concernées, vérifiez le SIREN du client et envoyez la facture par une plateforme agréée.</p>
                    <p data-client="particulier">Remettez la facture ou le reçu à votre client comme d’habitude. Transmettez les données de vente requises aux impôts via votre plateforme agréée.</p>
                    <p data-client="mixte">Votre plateforme agréée envoie les factures électroniques aux entreprises concernées en France. Pour vos ventes aux particuliers, elle transmet les données requises aux impôts.</p>
                    <p data-client="etranger">Si le client est établi à l’étranger pour cette vente, la France ne vous impose pas de lui envoyer une facture électronique. Vérifiez les données à transmettre aux impôts français via votre plateforme agréée.</p>
                    <p data-client="public">Pour un marché public, la facturation électronique est déjà obligatoire. Demandez les références de commande à votre client et vérifiez ses consignes de dépôt sur Chorus Pro.</p>
                    <p data-client="particulier mixte etranger">Cette déclaration, appelée <strong>e-reporting</strong>, peut aussi concerner les paiements.</p>
                    <div class="fe-examples">
                        <a data-client="entreprise mixte" href="#exemple-entreprise">Exemple avec une entreprise →</a>
                        <a data-client="particulier mixte" href="#exemple-particulier">Exemple avec un particulier →</a>
                        <a data-client="etranger" href="https://www.impots.gouv.fr/professionnel/questions/mes-clients-sont-la-fois-des-entreprises-et-des-particuliers-par-quel">Consulter les règles à l’international ↗</a>
                        <a data-client="public" href="https://www.economie.gouv.fr/entreprises/gerer-son-entreprise-au-quotidien/gerer-sa-comptabilite-et-ses-demarches/marches-publics-la-facturation-electronique-comment-ca">Facturer un marché public ↗</a>
                    </div>
                </div>
                <div class="fe-next" data-client="entreprise particulier mixte">
                    <p>La création du PDF sur Prokejem ne déclenche aucun envoi au client ni aux impôts.</p>
                    <a class="primary" data-company="micro" href="{{ route('tools.micro-invoice') }}">Facture micro-entreprise →</a>
                    <a class="primary" data-company="pme eti" href="{{ route('tools.create-invoice') }}">Créer ma facture PDF →</a>
                </div>
            </div>
        </div>
    </div>

    <details class="fe-schedule" open>
        <summary>Calendrier et cas particuliers</summary>
        <div class="fe-dates">
            <div class="card">
                <h3><time datetime="2026-09-01">1er septembre 2026</time></h3>
                <p>Toutes les entreprises concernées, y compris les micro-entreprises, doivent pouvoir <strong>recevoir</strong> les factures électroniques.</p>
                <p>Les grandes entreprises et les entreprises de taille intermédiaire (ETI) doivent aussi <strong>les émettre</strong>.</p>
            </div>
            <div class="card">
                <h3><time datetime="2027-09-01">1er septembre 2027</time></h3>
                <p>Les petites et moyennes entreprises (PME) et les micro-entreprises doivent à leur tour <strong>émettre</strong> leurs factures électroniques pour les opérations concernées.</p>
                <a href="#exemple-franchise">Je facture sans TVA, suis-je concerné ?</a>
            </div>
        </div>
        <p>La transmission des données de vente et de paiement aux impôts, quand elle est requise, suit le calendrier d’émission. <a href="https://www.impots.gouv.fr/professionnel/questions/partir-de-quand-suis-je-concerne-par-la-reforme-de-la-facturation">Vérifier le calendrier officiel</a>.</p>
        <p>Pour confirmer vos obligations, <a href="https://www.impots.gouv.fr/professionnel/la-facturation-electronique-quest-ce-que-ca-change-pour-moi">répondez aux quatre questions des impôts</a>.</p>
    </details>
</section>
