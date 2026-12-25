<div class="pd-controls">
    @if(config('einvoicing.controlled') && !$row['open']['send'])
        <p><strong>Validation avant envoi</strong> · Choisissez les envois directs ou votre accord à chaque facture au moment de l’ouverture.</p>
    @endif
    @if(config('einvoicing.controlled') && $row['open']['send'] && $grant)
        @php($policy = \App\Services\EInvoicing\InvoiceTrust::latest($pilot->id, $grant->id))
        <section class="border rounded-3 p-3 mb-3">
            <h4 class="h6 fw-bold">Validation avant envoi</h4>
            @if($policy?->trusted)
                <form method="post" action="{{ route('admin.einvoices.trust', $pilot->id) }}">@csrf
                    <input type="hidden" name="grant" value="{{ $grant->id }}">
                    <input type="hidden" name="previous" value="{{ $policy->id }}">
                    <p>{{ \App\Services\EInvoicing\InvoiceTrust::active($pilot, $link, 'send') ? 'Entreprise de confiance · envois directs autorisés' : 'Dispense suspendue' }} · SIRET {{ $policy->siret }}</p>
                    <p>{{ \App\Services\EInvoicing\InvoiceTrust::used($link->siren) }} tentative(s) de dépôt aujourd’hui · seuil de validation {{ $policy->daily_limit }}</p>
                    <button class="btn btn-outline-danger" name="mode" value="manual">Rétablir ma validation à chaque envoi</button>
                </form>
            @else
                <strong>Mon accord est requis pour chaque envoi.</strong>
            @endif
            <form method="post" action="{{ route('admin.einvoices.trust', $pilot->id) }}">@csrf
                <input type="hidden" name="grant" value="{{ $grant->id }}">
                <input type="hidden" name="previous" value="{{ $policy?->id ?? 0 }}">
                    <details>
                        <summary>{{ $policy?->trusted ? 'Modifier le plafond quotidien' : 'Autoriser les envois sans mon accord à chaque fois' }}</summary>
                        <label>Envois par jour avant validation individuelle<input name="daily_limit" class="form-control" type="number" min="1" max="10000" value="{{ $policy?->daily_limit ?? 30 }}" required></label>
                        <p>Au-delà, chaque dépôt exige votre accord. Toutes les tentatives de dépôt du même SIREN comptent, même interrompues. Le compteur repart à minuit, heure de Paris.</p>
                        <p>Pour ce seul établissement, la vérification des destinataires et les dépôts de factures nationales pourront entraîner des frais sans nouvelle validation. Les contrôles techniques, le consentement du professionnel et les limites du pilote restent obligatoires.</p>
                        <p>La dispense prend fin si vous la retirez ou si cette autorisation d’envoi est fermée. Les demandes en attente seront annulées. Les réponses restent manuelles. Les déclarations et la relève ont leurs propres autorisations.</p>
                        <label>Recopiez le SIREN {{ $link->siren }}<input class="form-control" name="siren" inputmode="numeric" pattern="[0-9]{9}" required autocomplete="off"></label>
                        <label><input type="checkbox" name="confirm" required> Je confirme les envois directs pour le SIRET {{ $pilot->siret }} et les frais associés.</label>
                        <button class="btn btn-primary" name="mode" value="trusted">{{ $policy?->trusted ? 'Mettre à jour le plafond' : 'Déclarer cette entreprise de confiance' }}</button>
                    </details>
            </form>
        </section>
    @endif
    @if($admission = $row['admission'])
        <p>{{ \App\Services\EInvoicing\PartnerOnboarding::GOALS[$row['journey']?->goal] ?? 'Accès pilote' }}
            @if($row['journey']?->assistance) · Accompagnement demandé @endif
        </p>
        @if($row['verified'] && !$paused)
            <details>
                <summary>{{ $row['only'] ? 'Préparer le passage aux échanges' : 'Revenir en vérification seule' }}</summary>
                <p>Cette décision ferme les droits précédents. L’ouverture exige ensuite un plan par direction, sa confirmation et les autorisations du serveur.</p>
                <form method="post" action="{{ route('admin.einvoices.admission', $pilot->id) }}">
                    @csrf
                    <input name="connection" type="hidden" value="{{ $link->id }}">
                    <input name="previous" type="hidden" value="{{ $admission->version }}">
                    <input name="siret" type="hidden" value="{{ $admission->siret }}">
                    <label><input name="confirm" type="checkbox" required> Je confirme cette décision pour le SIRET {{ $admission->siret }}.</label>
                    <button class="btn btn-outline-primary" name="action" value="{{ $row['only'] ? 'prepare' : 'restrict' }}">{{ $row['only'] ? 'Préparer sans ouvrir' : 'Limiter à la vérification' }}</button>
                </form>
            </details>
        @endif
    @endif
    @if($row['verified'] && !$paused)
        <details>
            <summary>{{ $grant?->action === 'activate' ? 'Gérer les autorisations' : 'Préparer les autorisations' }}</summary>
            @if($grant && $grant->action !== 'close')
                <p><strong>{{ $grant->action === 'draft' ? 'Plan sans effet immédiat' : 'Autorisation enregistrée' }}</strong> · {{ implode(' et ', array_filter([$grant->send ? 'envoi' : null, $grant->receive ? 'réception' : null])) }}</p>
            @endif
            @if($row['only'])
                <p>Cette entreprise reste en vérification seule. Un plan ne modifie ni le serveur, ni l’annuaire, ni les droits de connexion.</p>
            @endif
            @if($grant?->action === 'activate' && $grant->monthly_limit)
                <p>Relève automatique {{ $grant->allow_sync ? ($link->auto_sync ? 'active' : 'à activer par le professionnel') : 'fermée' }} · Déclarations programmées {{ $grant->allow_reports ? 'sur accord par dossier' : 'fermées' }}</p>
                <p>{{ \App\Services\EInvoicing\RecurringExchange::usage($link->siren) }} / {{ $grant->monthly_limit }} opérations autonomes ce mois-ci. Pour changer le périmètre, fermez puis renouvelez l’autorisation.</p>
            @endif
            @if($grant?->action !== 'activate')
                <form method="post" action="{{ route('admin.einvoices.grants', $pilot->id) }}">
                    @csrf
                    <input type="hidden" name="action" value="draft">
                    <input type="hidden" name="previous" value="{{ $grant?->id ?? 0 }}">
                    <input type="hidden" name="connection" value="{{ $link->id }}">
                    <input type="hidden" name="siren" value="{{ $row['siren'] }}">
                    <fieldset>
                        <legend class="fs-6">1. Choisir les sens à préparer</legend>
                        <label><input type="checkbox" name="directions[]" value="send" @checked($grant?->send)> Envoi de factures clients</label>
                        <label><input type="checkbox" name="directions[]" value="receive" @checked($grant?->receive)> Réception de factures fournisseurs</label>
                    </fieldset>
                    <label><input type="checkbox" name="confirm" required> Je prépare uniquement le plan du SIREN {{ $row['siren'] }}.</label>
                    <button class="btn btn-outline-primary">Enregistrer le plan</button>
                </form>
            @endif
            @if($grant?->action === 'draft')
                <p class="fw-semibold">2. Confirmer l’ouverture</p>
                @if((!$grant->send || $row['available']['send']) && (!$grant->receive || $row['available']['receive']))
                    <form method="post" action="{{ route('admin.einvoices.grants', $pilot->id) }}">
                        @csrf
                        <input type="hidden" name="action" value="activate">
                        <input type="hidden" name="previous" value="{{ $grant->id }}">
                        <input type="hidden" name="connection" value="{{ $link->id }}">
                        @foreach(['send', 'receive'] as $dir)
                            @if($grant->$dir)<input type="hidden" name="directions[]" value="{{ $dir }}">@endif
                        @endforeach
                        @if(config('einvoicing.controlled'))
                            <fieldset class="border rounded-3 p-3 mb-3">
                                <legend class="h6 fw-bold">Autorisations du SIRET {{ $pilot->siret }}</legend>
                                @if($grant->send)
                                    <label>Factures nationales
                                        <select name="dispatch" class="form-select">
                                            <option value="direct">Envoi direct</option>
                                            <option value="manual">Validation par facture</option>
                                        </select>
                                    </label>
                                    <label>Envois directs par jour<input name="daily_limit" class="form-control" type="number" min="1" max="10000" value="30" required></label>
                                    <small>Envoi direct après confirmation du professionnel, avec vérification de l’adresse du client. Vous pouvez rétablir votre validation à tout moment.</small>
                                    <label><input type="checkbox" name="allow_reports" value="1"> Permettre les déclarations programmées, uniquement pour les dossiers confirmés par le professionnel.</label>
                                @endif
                                <label><input type="checkbox" name="allow_sync" value="1" checked> Permettre la relève automatique des statuts{{ $grant->receive ? ' et des factures reçues' : '' }} après activation par le professionnel.</label>
                                <label>Opérations sans validation individuelle par mois pour ce SIREN
                                    <input type="number" name="monthly_limit" min="1" max="10000" value="50" class="form-control" required>
                                </label>
                                <p>Un dépôt, un import ou une déclaration consomme une unité. Limite globale de {{ \App\Services\EInvoicing\PartnerCommerce::rules()['budget'] }} unités par mois. Au plafond, la validation individuelle reste possible.</p>
                                <label><input type="checkbox" name="consent_costs" value="1"> J’accepte les frais des options choisies dans ces limites. Estimation de 0,01 € HT par unité, hors vérification d’identité et minimum contractuel.</label>
                            </fieldset>
                        @endif
                        <label>Recopiez le SIREN {{ $row['siren'] }} pour confirmer
                            <input class="form-control" name="siren" required inputmode="numeric" pattern="[0-9]{9}" autocomplete="off">
                        </label>
                        <label><input type="checkbox" name="confirm" required> J’autorise les échanges réels pour cette entreprise dans les sens du plan enregistré.</label>
                        <p>Les réponses, la relève automatique et les déclarations restent soumises aux limites du serveur et aux confirmations du professionnel.</p>
                        <button class="btn btn-danger">Confirmer l’ouverture réelle</button>
                    </form>
                @else
                    <p>Ouverture bloquée. Vérifiez la sélection sur le serveur, les fonctions autorisées et l’accord du professionnel pour la réception. Le plan restera inactif jusqu’à une nouvelle confirmation.</p>
                @endif
            @endif
            @if(in_array($grant?->action, ['draft','activate'], true))
                <form method="post" action="{{ route('admin.einvoices.grants', $pilot->id) }}">
                    @csrf
                    <input type="hidden" name="action" value="close">
                    <input type="hidden" name="previous" value="{{ $grant->id }}">
                    <input type="hidden" name="connection" value="{{ $link->id }}">
                    <input type="hidden" name="siren" value="{{ $row['siren'] }}">
                    <button class="btn btn-outline-danger" name="confirm" value="1">{{ $grant->action === 'draft' ? 'Annuler le plan' : 'Fermer les deux sens et arrêter la relève' }}</button>
                </form>
            @endif
        </details>
    @endif
    @if($row['history']->isNotEmpty())
        <details>
            <summary>Dernières décisions</summary>
            @foreach($row['history'] as $entry)
                <p>{{ $when($entry->created_at) }} · {{ ['draft'=>'Plan préparé','activate'=>'Ouverture confirmée','close'=>'Fermeture'][$entry->action] }}
                    {{ $entry->send ? ' · Envoi' : '' }}{{ $entry->receive ? ' · Réception' : '' }}
                    · SIREN {{ $entry->siren }} · Admin n° {{ $entry->actor_id ?? '—' }}</p>
            @endforeach
        </details>
    @endif
    <details>
        <summary class="text-danger">{{ $paused ? 'Lever la suspension' : 'Suspendre l’accès du compte' }}</summary>
        @if($last)
            <small>{{ $paused ? 'Suspendu' : 'Suspension levée' }} le {{ $when($last->created_at) }} (Paris) · Admin n° {{ $last->actor_id }}</small>
        @endif
        <p>La suspension ferme les deux sens, annule le plan et arrête la relève automatique. Lever la suspension ne rétablit aucune autorisation d’échange. Les copies restent accessibles.</p>
        <form method="post" action="{{ route('admin.einvoices.pilot', $pilot->id) }}">
            @csrf
            <input type="hidden" name="previous" value="{{ $last?->id ?? 0 }}">
            <input type="hidden" name="decision" value="{{ $paused ? 'resume' : 'pause' }}">
            <label><input type="checkbox" name="confirm" required> Je confirme pour le compte n° {{ $pilot->id }}.</label>
            <button class="btn {{ $paused ? 'btn-primary' : 'btn-outline-danger' }}">{{ $paused ? 'Lever la suspension' : 'Suspendre l’accès' }}</button>
        </form>
    </details>
</div>
