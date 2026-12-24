@php
    $invitation = \App\Services\EInvoicing\PilotTrial::find(auth()->user());
    $status = $invitation ? \App\Services\EInvoicing\PilotTrial::state($invitation, auth()->user()) : null;
@endphp
@if(in_array($status, ['invited','active','paused'], true))
    @include('pro.partials.trial-style')
    <a class="pt-invitation" href="{{ route('pro.trial.index') }}">
        <span><small>Facturation électronique · Pilote privé</small>
            <strong>{{ match ($status) {
                'invited' => 'Vous êtes invité à essayer le parcours pendant 30 jours',
                'paused' => 'Votre essai est en pause',
                default => 'Retrouver mon exercice et donner mon avis',
            } }}</strong>
        </span>
        <span>{{ $status === 'invited' ? 'Voir l’invitation' : 'Mon pilote' }} →</span>
    </a>
@endif
