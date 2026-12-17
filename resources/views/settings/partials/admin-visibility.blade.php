@php($invisible = $user->isInvisibleAdmin())
<form method="post" action="{{ route('settings.admin-visibility') }}" class="d-flex flex-wrap gap-3 justify-content-between align-items-center">
    @csrf
    <input type="hidden" name="visible" value="{{ $invisible ? '1' : '0' }}">
    <div style="flex: 1 1 24rem">
        <strong><i class="fas {{ $invisible ? 'fa-eye-slash' : 'fa-eye' }} me-1" aria-hidden="true"></i> Mode invisible {{ $invisible ? 'activé' : 'désactivé' }}</strong>
        <p class="small mb-1 mt-1">Ce mode masque votre profil, vos annonces et votre présence en ligne. Les échanges privés existants et le journal de sécurité restent accessibles aux personnes autorisées.</p>
        @if(!$user->profile_public)
            <small>Votre profil est aussi réglé sur « privé ». Il le restera si vous désactivez ce mode.</small>
        @endif
    </div>
    <button class="btn {{ $invisible ? 'btn-outline-primary' : 'btn-primary' }}" type="submit">
        {{ $invisible ? 'Désactiver le mode invisible' : 'Rendre mon profil invisible' }}
    </button>
</form>
