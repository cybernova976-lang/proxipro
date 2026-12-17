@extends('pro.layout')
@section('title', 'Me faire connaître - Prokejem')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/pro-share-kit.css') }}?v={{ @filemtime(public_path('css/pro-share-kit.css')) ?: 1 }}">
@endpush

@section('content')
<div class="pro-content-header">
    <div>
        <h1>Me faire connaître</h1>
        <p class="mb-0">Vos clients vous font déjà confiance : envoyez-les sur votre profil Prokejem.</p>
    </div>
</div>

@if(! $kit)
    <div class="pro-card pk-kit-locked" data-share-kit-locked>
        @if($user->isInvisibleAdmin())
        <h2 class="pk-kit-title">Mode invisible activé</h2>
        <p>Pour partager votre profil, désactivez le mode invisible et vérifiez que votre profil est public.</p>
        <a href="{{ route('settings.index') }}#privacy" class="btn btn-pro-primary">Gérer ma visibilité</a>
        @else
        <h2 class="pk-kit-title">Votre profil n’est pas encore public</h2>
        <p>Tant qu’il est privé, personne ne peut l’ouvrir : ni lien ni QR code à partager. Rendez-le public, puis revenez ici.</p>
        <a href="{{ route('settings.index') }}" class="btn btn-pro-primary">Rendre mon profil public</a>
        @endif
    </div>
@else
    <div class="pk-kit" data-share-kit>
        {{-- Affichette : l'action principale de la page. --}}
        <section class="pro-card pk-kit-poster" aria-labelledby="pkKitPosterTitle">
            <div class="pk-kit-sheet" aria-hidden="true">
                <div class="pk-kit-sheet__brand">PROKEJEM</div>
                <div class="pk-kit-sheet__name">{{ $kit['name'] }}</div>
                @if($kit['trade'] || $kit['city'])
                    <div class="pk-kit-sheet__trade">{{ collect([$kit['trade'], $kit['city']])->filter()->implode(' · ') }}</div>
                @endif
                <div class="pk-kit-sheet__qr">{!! $kit['qrSvg'] !!}</div>
                <div class="pk-kit-sheet__call">Scannez pour voir mon profil et me contacter</div>
                <div class="pk-kit-sheet__url">{{ $kit['shortUrl'] }}</div>
            </div>
            <div class="pk-kit-poster__text">
                <h2 class="pk-kit-title" id="pkKitPosterTitle">Votre affichette</h2>
                <p>À imprimer et à poser là où vos clients vous voient : véhicule, vitrine, comptoir, chantier.</p>
                <a href="{{ route('pro.share-kit.poster') }}" class="btn btn-pro-primary" data-share-kit-poster>
                    <i class="fas fa-download" aria-hidden="true"></i>Télécharger l’affichette
                </a>
                @if(($qrVisits ?? 0) > 0)
                    <p class="pk-kit-visits" data-share-kit-visits>
                        <strong>{{ $qrVisits }}</strong> {{ $qrVisits > 1 ? 'visiteurs sont arrivés' : 'visiteur est arrivé' }} sur votre profil par votre QR code.
                    </p>
                @endif
            </div>
        </section>

        <div class="pk-kit-side">
            <section class="pro-card" aria-labelledby="pkKitQrTitle">
                <h2 class="pk-kit-title" id="pkKitQrTitle">Votre QR code seul</h2>
                <p>Pour vos cartes de visite, vos devis et vos factures.</p>
                <div class="pk-kit-qr">
                    <div class="pk-kit-qr__code" data-share-kit-qr>{!! $kit['qrSvg'] !!}</div>
                    <button type="button" class="btn btn-pro-outline" data-share-kit-download="QR-code-Prokejem.png">
                        <i class="fas fa-image" aria-hidden="true"></i>Télécharger l’image
                    </button>
                </div>
            </section>

            <section class="pro-card" aria-labelledby="pkKitLinkTitle">
                <h2 class="pk-kit-title" id="pkKitLinkTitle">Votre lien</h2>
                <p>À coller dans votre statut WhatsApp, sur votre page Facebook ou dans votre signature.</p>
                <div class="pk-kit-copy">
                    <label for="pkKitUrl" class="visually-hidden">Adresse de votre profil</label>
                    <input type="text" id="pkKitUrl" class="form-control" value="{{ $kit['url'] }}" readonly>
                    <button type="button" class="btn btn-pro-outline" data-pk-copy="#pkKitUrl" data-pk-copied="Lien copié">Copier</button>
                </div>
            </section>

            <section class="pro-card" aria-labelledby="pkKitMessageTitle">
                <h2 class="pk-kit-title" id="pkKitMessageTitle">Un message prêt à envoyer</h2>
                <label for="pkKitMessage" class="visually-hidden">Message pour vos clients</label>
                <textarea id="pkKitMessage" class="form-control pk-kit-message" rows="4" readonly>{{ $kit['message'] }}</textarea>
                <div class="pk-kit-actions">
                    <button type="button" class="btn btn-pro-outline" data-pk-copy="#pkKitMessage" data-pk-copied="Message copié">Copier</button>
                    <a class="btn btn-pro-outline" href="https://wa.me/?text={{ urlencode($kit['message']) }}" target="_blank" rel="noopener noreferrer">
                        <i class="fab fa-whatsapp" aria-hidden="true"></i>WhatsApp
                    </a>
                </div>
            </section>
        </div>
    </div>
@endif
@endsection

@section('scripts')
    <script src="{{ asset('js/copy-field.js') }}?v={{ @filemtime(public_path('js/copy-field.js')) ?: 1 }}" defer></script>
    <script src="{{ asset('js/pro-share-kit.js') }}?v={{ @filemtime(public_path('js/pro-share-kit.js')) ?: 1 }}" defer></script>
@endsection
