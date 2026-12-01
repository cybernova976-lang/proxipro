@extends('layouts.app')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/password-reset.css') }}?v={{ filemtime(public_path('css/password-reset.css')) }}">
@endpush

@push('scripts')
<script src="{{ asset('js/password-reset.js') }}?v={{ filemtime(public_path('js/password-reset.js')) }}" defer></script>
@endpush

@section('content')
@php
    // Le choix « par SMS » n'est proposé que si un service d'envoi est configuré.
    $smsEnabled = \App\Services\PasswordResetSms::enabled();
    $smsChosen = $smsEnabled && old('channel') === 'sms';
@endphp
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-7 col-xl-6">
            <div class="card border-0 shadow-lg overflow-hidden" style="border-radius: 24px;">
                <div class="pk-reset-head" style="background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%); padding: 2rem; color: white;">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <div class="pk-reset-head__icon" style="width: 58px; height: 58px; border-radius: 18px; background: rgba(255,255,255,0.18); display: flex; align-items: center; justify-content: center; font-size: 1.4rem; flex-shrink: 0;">
                            <i class="fas fa-key"></i>
                        </div>
                        <div>
                            <h1 class="h3 fw-bold mb-1">Mot de passe oublié ?</h1>
                            <p class="mb-0" style="opacity: 0.92;">
                                {{ $smsEnabled ? 'Recevez un lien par e-mail ou un code par SMS.' : 'Recevez un lien sécurisé pour définir un nouveau mot de passe.' }}
                            </p>
                        </div>
                    </div>
                </div>

                <div class="card-body p-4 p-md-5" style="background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);">
                    @if (session('status'))
                        @include('auth.passwords.partials.link-sent')
                    @else
                        <p class="text-muted mb-4" style="font-size: 0.98rem; line-height: 1.65;">
                            @if ($smsEnabled)
                                Saisissez l'adresse e-mail de votre compte. Nous vous enverrons un lien par e-mail, ou un code par SMS au numéro enregistré sur votre compte.
                            @else
                                Saisissez l'adresse e-mail associée à votre compte. Nous vous enverrons un lien de réinitialisation valable pendant une durée limitée.
                            @endif
                        </p>

                        @if ($errors->has('email'))
                            <div class="alert border-0 mb-4" role="alert" style="background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%); color: #991b1b; border-radius: 18px; padding: 1rem 1.1rem;">
                                <div class="d-flex align-items-start gap-3">
                                    <div style="width: 42px; height: 42px; border-radius: 14px; background: rgba(153, 27, 27, 0.08); display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                        <i class="fas fa-triangle-exclamation"></i>
                                    </div>
                                    <div>
                                        <div class="fw-bold mb-1">Envoi impossible</div>
                                        <div>{{ $errors->first('email') }}</div>
                                    </div>
                                </div>
                            </div>
                        @endif

                        <form method="POST" action="{{ route('password.email') }}" class="d-grid gap-4">
                            @csrf

                            <div>
                                <label for="email" class="form-label fw-semibold text-dark">Adresse e-mail</label>
                                <div class="input-group input-group-lg">
                                    <span class="input-group-text bg-white border-end-0" style="border-radius: 14px 0 0 14px;">
                                        <i class="fas fa-envelope text-muted"></i>
                                    </span>
                                    <input id="email" type="email" class="form-control border-start-0 @error('email') is-invalid @enderror" name="email" value="{{ old('email') }}" required autocomplete="email" autofocus placeholder="exemple@domaine.com" style="border-radius: 0 14px 14px 0;">
                                </div>
                            </div>

                            @if ($smsEnabled)
                                <fieldset class="pk-reset-channel" data-reset-channel>
                                    <legend>Recevoir</legend>
                                    <div class="pk-reset-channel__options">
                                        <label class="pk-reset-channel__option">
                                            <input type="radio" name="channel" value="email" {{ $smsChosen ? '' : 'checked' }}>
                                            <i class="fas fa-envelope pk-reset-channel__icon" aria-hidden="true"></i>
                                            <span><span class="pk-reset-channel__title">Par e-mail</span><span class="pk-reset-channel__hint">un lien à ouvrir</span></span>
                                        </label>
                                        <label class="pk-reset-channel__option">
                                            <input type="radio" name="channel" value="sms" {{ $smsChosen ? 'checked' : '' }}>
                                            <i class="fas fa-comment-sms pk-reset-channel__icon" aria-hidden="true"></i>
                                            <span><span class="pk-reset-channel__title">Par SMS</span><span class="pk-reset-channel__hint">un code à 6 chiffres</span></span>
                                        </label>
                                    </div>
                                </fieldset>
                            @endif

                            <button type="submit" class="btn btn-lg text-white fw-semibold" style="background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%); border: none; border-radius: 14px; padding: 0.95rem 1.2rem;"
                                    data-reset-submit data-label-email="Envoyer le lien" data-label-sms="Envoyer le code">
                                <i class="fas fa-paper-plane me-2"></i><span data-reset-submit-label>{{ $smsChosen ? 'Envoyer le code' : 'Envoyer le lien' }}</span>
                            </button>
                        </form>
                    @endif

                    {{-- Une seule proposition, sans préambule interrogatif : c'est l'action qui est mise en avant. --}}
                    <div class="pk-reset-links mt-4">
                        <a href="{{ route('login') }}"><i class="fas fa-arrow-left"></i>Revenir à la page de connexion</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
