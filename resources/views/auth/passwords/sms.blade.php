@extends('layouts.app')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/password-reset.css') }}?v={{ filemtime(public_path('css/password-reset.css')) }}">
@endpush

@push('scripts')
<script src="{{ asset('js/password-reset.js') }}?v={{ filemtime(public_path('js/password-reset.js')) }}" defer></script>
@endpush

@section('content')
@php
    // Compte à rebours affiché tant qu'un nouveau code ne peut pas être demandé (une minute).
    $waitLabel = intdiv($secondsBeforeResend, 60).':'.str_pad((string) ($secondsBeforeResend % 60), 2, '0', STR_PAD_LEFT);
@endphp
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-7 col-xl-6">
            <div class="card border-0 shadow-lg overflow-hidden" style="border-radius: 24px;">
                <div class="pk-reset-head" style="background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%); padding: 2rem; color: white;">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <div class="pk-reset-head__icon" style="width: 58px; height: 58px; border-radius: 18px; background: rgba(255,255,255,0.18); display: flex; align-items: center; justify-content: center; font-size: 1.4rem; flex-shrink: 0;">
                            <i class="fas fa-comment-sms"></i>
                        </div>
                        <div>
                            <h1 class="h3 fw-bold mb-1">Saisissez le code reçu</h1>
                            <p class="mb-0" style="opacity: 0.92;" data-sms-last-digits>Envoyé par SMS au numéro se terminant par&nbsp;{{ $lastDigits }}.</p>
                        </div>
                    </div>
                </div>

                <div class="card-body p-4 p-md-5" style="background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);">
                    @if (session('status'))
                        <div class="alert border-0 mb-4" role="status" style="background: #ecfdf5; color: #166534; border-radius: 14px;">
                            <i class="fas fa-circle-check me-2"></i>{{ session('status') }}
                        </div>
                    @endif

                    @error('code')
                        <div class="alert border-0 mb-4" role="alert" style="background: #fef2f2; color: #991b1b; border-radius: 14px;">
                            <i class="fas fa-triangle-exclamation me-2"></i>{{ $message }}
                        </div>
                    @enderror

                    <form method="POST" action="{{ route('password.sms.verify') }}" class="d-grid gap-4">
                        @csrf
                        <div>
                            <label for="code" class="form-label fw-semibold text-dark">Code à 6 chiffres</label>
                            <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus
                                   class="form-control form-control-lg pk-reset-code @error('code') is-invalid @enderror" placeholder="000000">
                            <div class="small text-muted mt-2">Le code est valable {{ \App\Services\PasswordResetSms::CODE_MINUTES }} minutes.</div>
                        </div>

                        <button type="submit" class="btn btn-lg text-white fw-semibold" style="background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%); border: none; border-radius: 14px; padding: 0.95rem 1.2rem;">
                            Valider le code
                        </button>
                    </form>

                    <form method="POST" action="{{ route('password.sms.resend') }}" class="text-center mt-4">
                        @csrf
                        <button type="submit" class="pk-reset-resend" data-resend-countdown data-seconds="{{ $secondsBeforeResend }}" {{ $secondsBeforeResend > 0 ? 'disabled' : '' }}>
                            Renvoyer un code<span class="pk-reset-resend__wait" data-resend-wait {{ $secondsBeforeResend > 0 ? '' : 'hidden' }}> dans <span data-resend-timer>{{ $waitLabel }}</span></span>
                        </button>
                    </form>

                    <div class="pk-reset-links mt-4">
                        <a href="{{ route('password.request') }}"><i class="fas fa-envelope"></i>Recevoir plutôt un lien par e-mail</a>
                        <a href="{{ route('login') }}"><i class="fas fa-arrow-left"></i>Revenir à la page de connexion</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
