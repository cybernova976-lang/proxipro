@if($delivery)
    <details class="security-fold" @if($errors->has('factor') || session('factor_message')) open @endif>
        <summary><i class="fas fa-shield-halved" aria-hidden="true"></i>Double authentification et appareils</summary>
        <section class="security-panel mb-3">
            @php
                $ownerFactor = \App\Services\PrincipalFactor::state(auth()->user());
            @endphp
            @include('principal.toggle', ['enabled' => $ownerFactor->secret !== null, 'smart' => (bool) $ownerFactor->smart])
            @if($ownerFactor->secret)
                <a class="btn btn-primary" href="{{ route('principal.devices') }}#cles">Empreinte et clés d’accès</a>
            @endif
            <a class="btn btn-outline-primary" href="{{ route('principal.devices') }}">Gérer mes appareils et sessions</a>
        </section>
    </details>
    <details class="security-fold">
        <summary><i class="fas fa-bell" aria-hidden="true"></i>Notifications de sécurité</summary>
        @include('admin.security.push')
    </details>
    @include('admin.security.notifications')
    <details class="security-fold" id="inc-import" @if($errors->has('export')) open @endif>
        <summary><i class="fas fa-cloud-arrow-up" aria-hidden="true"></i>Importer des événements Cloudflare</summary>
        <form class="security-panel mb-0" method="post" action="{{ route('admin.security-activity.cloudflare.import') }}" enctype="multipart/form-data">
            @csrf
            <label for="inc-file">Export JSON des événements de sécurité de prokejem.fr</label>
            <input id="inc-file" type="file" class="form-control" name="export" accept=".json,application/json" required>
            <p class="small text-muted mt-2">7 jours · 4 Mo et 2 000 événements maximum. Les doublons sont ignorés. Le fichier n’est pas conservé.</p>
            <button class="btn btn-outline-primary" type="submit">Importer les événements</button>
        </form>
    </details>
@endif
<section class="security-panel security-visibility mb-4" aria-label="Visibilité de mon profil administrateur">
    @include('settings.partials.admin-visibility', ['user' => auth()->user()])
</section>
