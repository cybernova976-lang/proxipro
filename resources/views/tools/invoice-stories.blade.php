@php
    $examples = [
        'entreprise' => [
            'tab' => 'Je facture une entreprise',
            'title' => 'Lina dépanne l’ordinateur d’une boulangerie pour 120 €',
            'context' => 'Lina dirige une petite entreprise à Lyon. En octobre 2027, elle intervient chez un client professionnel français.',
            'steps' => [
                ['laptop', 'Elle prépare la facture', 'Lina saisit le SIREN, le numéro à 9 chiffres de la boulangerie. Elle facture 100 € hors taxe. Avec 20 € de TVA, le total est de 120 €.'],
                ['platform', 'Sa plateforme la transmet', 'Lina valide l’envoi dans son logiciel connecté ou sur sa plateforme agréée. Sa plateforme retrouve celle de la boulangerie et lui transmet la facture.'],
                ['shop', 'La boulangerie la reçoit', 'Le gérant retrouve la facture dans son logiciel ou sur sa plateforme. Il vérifie les 120 € et paie Lina par virement.'],
            ],
            'lesson' => 'Facture reçue et facture payée, quelle différence ?',
            'answer' => 'La réception confirme la remise du document. Lina doit encore vérifier que les 120 € sont bien arrivés sur son compte.',
        ],
        'particulier' => [
            'tab' => 'Je facture un particulier',
            'title' => 'Même dépannage à 120 €, cette fois chez Paul',
            'context' => 'En octobre 2027, Paul fait réparer son ordinateur personnel par Lina, qui dirige une petite entreprise à Lyon.',
            'steps' => [
                ['laptop', 'Lina facture Paul', 'Elle indique le nom de Paul et le détail du dépannage. Elle ne lui demande aucun numéro SIREN.'],
                ['home', 'Paul reçoit son document', 'Lina lui remet sa facture, par exemple sur papier. Paul peut la conserver et payer comme d’habitude. Il n’a pas à ouvrir un compte sur une plateforme.'],
                ['report', 'Lina déclare la vente', 'Lina inclut les 100 € hors taxe et les 20 € de TVA dans les montants de ventes aux particuliers que sa plateforme communique aux impôts.'],
            ],
            'lesson' => 'C’est quoi, l’e-reporting ?',
            'answer' => 'C’est la transmission de certaines données aux impôts. Pour Paul, rien ne change. C’est Lina qui s’en charge avec sa plateforme.',
        ],
        'reception' => [
            'tab' => 'Je reçois une facture',
            'title' => 'Lina reçoit une facture internet de 48 €',
            'context' => 'En octobre 2026, son opérateur, une grande entreprise française, lui facture son abonnement professionnel.',
            'steps' => [
                ['platform', 'Lina active la réception', 'Elle vérifie avec son comptable si une plateforme est déjà en place. Sinon, elle en choisit une et fait activer son adresse de facturation électronique.'],
                ['inbox', 'La facture arrive', 'La plateforme de l’opérateur transmet la facture à celle de Lina. Lina la consulte dans son espace de réception ou son logiciel connecté.'],
                ['laptop', 'Elle vérifie les 48 €', 'Elle compare la période et le montant à son contrat. Si elle paie déjà par prélèvement, elle vérifie le débit pour éviter de payer deux fois.'],
            ],
            'lesson' => 'Pourquoi dès 2026 ?',
            'answer' => 'Lina doit pouvoir recevoir les factures électroniques de ses fournisseurs dès le 1er septembre 2026. Pour ses propres ventes, sa petite entreprise a jusqu’au 1er septembre 2027 pour passer à l’émission.',
        ],
        'franchise' => [
            'tab' => 'Je facture sans TVA',
            'title' => 'Jules crée un logo pour un café et facture 300 €',
            'context' => 'Jules est graphiste en micro-entreprise et bénéficie de la franchise en base de TVA. Lui et son client travaillent en France.',
            'steps' => [
                ['laptop', 'Jules indique 300 €', 'Il applique son régime de franchise, ajoute la mention de non-application de la TVA et ne facture aucune TVA au café.'],
                ['platform', 'Il transmet la facture', 'À partir du 1er septembre 2027, pour cette prestation, Jules passe par sa plateforme agréée ou un logiciel qui y est connecté.'],
                ['shop', 'Le café paie 300 €', 'La facture arrive sur la plateforme du café. Le client règle le prix convenu de 300 €, sans TVA à récupérer sur cet achat.'],
            ],
            'lesson' => 'Une micro-entreprise est-elle concernée ?',
            'answer' => 'Oui, même en franchise en base de TVA. Jules doit aussi pouvoir recevoir les factures électroniques de ses fournisseurs dès le 1er septembre 2026.',
        ],
    ];
@endphp
<section id="exemples" class="fe-stories" aria-labelledby="titre-exemples">
    <h2 id="titre-exemples">Comment ça marche en pratique ?</h2>
    <p>Choisissez une situation pour suivre le trajet de la facture. <a href="#cas-particuliers">Voir les autres cas ↓</a></p>
    <div class="fe-tabs" role="tablist" aria-label="Ma situation" hidden>
        @foreach($examples as $key => $example)
            <button type="button" role="tab" id="choix-{{ $key }}" aria-controls="exemple-{{ $key }}">{{ $example['tab'] }}</button>
        @endforeach
    </div>
    @foreach($examples as $key => $example)
        <div class="fe-story card" id="exemple-{{ $key }}">
            <h3>{{ $example['title'] }}</h3>
            <p>{{ $example['context'] }}</p>
            <ol>
                @foreach($example['steps'] as [$scene, $step, $explanation])
                    <li>
                        @include('tools.invoicing-scene', ['scene' => $scene])
                        <div>
                            <h4><span aria-hidden="true">{{ $loop->iteration }}</span>{{ $step }}</h4>
                            <p>{{ $explanation }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
            <div class="fe-lesson">
                <strong>{{ $example['lesson'] }}</strong>
                <p>{{ $example['answer'] }}</p>
            </div>
        </div>
    @endforeach
</section>
