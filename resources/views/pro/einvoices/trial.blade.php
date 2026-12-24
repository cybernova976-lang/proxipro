@extends('pro.einvoices.layout')
@section('workspace')
@include('pro.partials.trial-style')
@php
    $started = $trial?->accepted_at;
    $until = $trial ? \Carbon\Carbon::parse($trial->ends_at ?: $trial->invited_at)->addDays($started ? 0 : 14)->tz('Europe/Paris')->format('d/m/Y à H:i') : null;
@endphp
<div class="pt-work">
    <div class="pt-banner">
        <div>
            <small>Facturation électronique · Programme sur invitation</small>
            <h1>{{ match ($state) {
                'invited' => 'Testez le parcours pendant 30 jours',
                'active' => 'Votre atelier de facturation',
                null => 'Découvrir le pilote Prokejem',
                default => \App\Services\EInvoicing\PilotTrial::STATES[$state],
            } }}</h1>
            @if($state === 'active' || $state === 'invited')
                <p>{{ auth()->user()->company_name }} · SIRET {{ $trial->siret }}</p>
                <p>{{ $started ? 'Fin de l’essai' : 'Invitation valable' }} le {{ $until }} (Paris).</p>
            @endif
        </div>
        <strong>Simulation uniquement</strong>
    </div>
    @if($errors->any())<p class="fx-notice" role="alert">{{ $errors->first() }}</p>@endif
    @if($state === 'invited' || ! $state)
        <ol class="pt-steps">
            <li><b>01 · Préparez</b>Choisissez une prestation et vérifiez les totaux de votre facture fictive.</li>
            <li><b>02 · Changez de rôle</b>Recevez-la côté client, essayez un refus ou un premier versement.</li>
            <li><b>03 · Faites le bilan</b>Contrôlez l’encaissement, puis racontez-nous ce qui vous a ralenti.</li>
        </ol>
        @if($state === 'invited')
            <section class="fx-card">
                <h2>30 jours offerts, sans carte ni renouvellement</h2>
                <p>L’essai commence à votre accord. Il inclut la création de devis et factures dans votre espace habituel. À la fin, vos documents restent consultables. Votre abonnement éventuel reste inchangé.</p>
                <p>L’atelier est fictif et n’envoie rien à SUPER PDP. Gardez vos vraies factures dans votre espace habituel. Prokejem enregistre votre progression et les choix de l’exercice pour vous permettre de reprendre sur un autre appareil. L’administrateur principal suit les étapes, les difficultés et vos avis.</p>
                <form method="post" action="{{ route('pro.trial.decide') }}">@csrf
                    <input type="hidden" name="revision" value="{{ $trial->revision }}">
                    <label class="pt-agree"><input type="checkbox" name="confirm" required> Je participe pour cette entreprise et j’accepte l’enregistrement de ma progression.</label>
                    <div class="fx-actions">
                        <button class="fx-btn" name="action" value="accept">Démarrer mes 30 jours</button>
                        <button class="fx-btn alt" name="action" value="decline" formnovalidate>Décliner</button>
                    </div>
                </form>
            </section>
        @else
            <p>Aucune invitation en attente pour ce compte. Vous pouvez essayer un exemple sans inscription au pilote ou demander un accompagnement depuis votre espace professionnel.</p>
            <div class="fx-actions">
                <a class="fx-btn" href="{{ route('pro.einvoices.simulator') }}">Essayer sans enregistrer</a>
                <a class="fx-btn alt" href="{{ route('pro.einvoices.partner.index') }}">Voir mon entreprise</a>
            </div>
        @endif
    @elseif($state === 'active')
        <nav class="pt-nav">
            <span>Exercices terminés <b data-count>{{ $trial->completed }}</b></span>
            <a href="#avis">Donner mon avis ↓</a>
            <a href="{{ route('pro.einvoices.index', ['tab' => 'demo']) }}">Autres exemples →</a>
        </nav>
        @include('components.invoice-lab', ['public' => false, 'savedTrial' => $trial])
    @else
        <p>Votre progression est arrêtée. Votre abonnement éventuel et vos documents restent dans votre espace habituel.</p>
        <a class="fx-btn alt" href="{{ route('pro.einvoices.simulator') }}">Essayer un exemple sans sauvegarde</a>
    @endif
    @if(in_array($state, ['active','expired'], true))
        <section class="fx-card" id="avis">
            <h2>Que faudrait-il simplifier ?</h2>
            <form method="post" action="{{ route('pro.trial.feedback') }}">@csrf
                <input type="hidden" name="revision" value="{{ $trial->revision }}">
                <fieldset><legend>Facilité d’utilisation · de 1 (difficile) à 5 (très facile)</legend>
                    @foreach(range(1,5) as $score)
                        <label class="pt-score"><input type="radio" name="rating" value="{{ $score }}" @checked($score == $trial->rating) required> {{ $score }}</label>
                    @endforeach
                </fieldset>
                <label for="pt-comment">Votre suggestion, sans données personnelles ni coordonnées de clients</label>
                <textarea id="pt-comment" name="feedback" rows="3" maxlength="800">{{ $trial->feedback ? \Illuminate\Support\Facades\Crypt::decryptString($trial->feedback) : '' }}</textarea>
                <button class="fx-btn">{{ $trial->feedback_at ? 'Mettre à jour mon avis' : 'Envoyer mon avis' }}</button>
            </form>
        </section>
    @endif
    @if(in_array($state, ['active','paused','changed'], true))
        <details class="fx-card"><summary>Quitter le pilote</summary>
            <form method="post" action="{{ route('pro.trial.decide') }}">@csrf
                <input type="hidden" name="revision" value="{{ $trial->revision }}">
                <label class="pt-agree"><input name="confirm" type="checkbox" required> Je renonce au reste du pilote. Cela ne résilie aucun abonnement.</label>
                <button class="fx-btn alt" name="action" value="leave">Arrêter ma participation</button>
            </form>
        </details>
    @endif
</div>
@endsection
