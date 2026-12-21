@if($access['state'] !== 'premium')
    <aside class="dt-panel dt-{{ $access['state'] }}" aria-label="Accès aux devis et factures">
        @if($access['state'] === 'available')
            <div>
                <span class="dt-badge">Essai gratuit · Sans carte bancaire</span>
                <h2>7 jours pour gérer vos devis et factures</h2>
                <p>Un seul essai pour Prokejem Outils et votre espace pro. Créez autant de documents que nécessaire.</p>
                <form method="post" action="{{ isset($issue) ? route('tool-documents.activate', $issue) : route('tool-documents.trial') }}">
                    @csrf
                    @if(isset($resume))<input type="hidden" name="document" value="{{ $resume->id }}">@endif
                    <button class="dt-button" type="submit">{{ isset($issue) ? 'Démarrer mes 7 jours et créer le PDF' : 'Démarrer mes 7 jours gratuits' }}</button>
                </form>
                <small>Sans engagement ni prélèvement automatique. Le premier enregistrement d’un document dans votre compte démarre aussi l’essai.</small>
            </div>
            <div class="dt-steps">
                <strong>{{ auth()->user()->company_name ?: auth()->user()->name }}</strong>
                <p>Si vous commencez aujourd’hui</p>
                <div><b>Accès immédiat</b><br>Aucun SIRET requis pour activer l’essai.</div>
                <div><b>Le {{ now()->addDays(\App\Services\DocumentAccess::DAYS)->format('d/m/Y') }}</b><br>Choisissez un abonnement Prokejem ou conservez vos documents en lecture seule.</div>
                <footer>À payer aujourd’hui <strong>0 €</strong></footer>
            </div>
        @elseif($access['readonly'])
            <div>
                <h2>Essai terminé · Lecture seule</h2>
                <p>Vos documents restent consultables et les PDF déjà émis restent téléchargeables. Vous pouvez encore enregistrer les règlements et établir des avoirs sur les factures émises. Un abonnement permet de reprendre la création et les modifications.</p>
            </div>
            @if(\App\Support\PlatformFeatures::proSubscriptionsEnabled())
                <a class="dt-button" href="{{ route('pro.subscription') }}">Choisir mon abonnement</a>
            @else
                <small>{{ \App\Services\CommercialDocumentAllowance::SUBSCRIPTIONS_CLOSED }}</small>
            @endif
        @else
            <div>
                <h2>Essai en cours jusqu’au {{ $access['end']->format('d/m/Y à H:i') }}</h2>
                <p>Ensuite, choisissez un abonnement Prokejem ou gardez vos documents en lecture seule. Aucun prélèvement automatique.</p>
            </div>
        @endif
    </aside>
@endif
