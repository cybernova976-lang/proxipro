@php
    $localTime = fn ($stamp) => \Illuminate\Support\Carbon::parse($stamp, 'UTC')->timezone('Indian/Mayotte')->format('d/m/Y à H:i');
    $level = fn ($count) => $count >= 2 ? 'Automatisation possible' : ($count ? 'Signal isolé' : 'Aucun signal');
@endphp
<section class="security-panel guard-panel" id="member-guard" aria-labelledby="guard-title">
    @if (session('guard_message'))<p class="alert alert-success" role="status">{{ session('guard_message') }}</p>@endif
    <div class="guard-heading">
        <h2 class="h5 fw-bold mb-0" id="guard-title">{{ $account ? 'Suivi de '.$account->name : 'Détection des automatismes' }}</h2>
        <small>48 dernières heures · Mayotte</small>
    </div>
    @if ($account)
        <div class="guard-facts">
            <span class="guard-level" data-level="{{ min(2, $guard['signals']) }}">{{ $level($guard['signals']) }}</span>
            @if ($guard['watch'])
                <strong>Observation jusqu’au {{ $localTime($guard['watch']->expires_at) }}</strong>
            @else
                <span>Observation inactive</span>
            @endif
        </div>
        @if (auth()->user()->isPrincipalAdmin() && ! $account->deleted_at && ! $account->isAdmin())
            <form method="post" action="{{ route('admin.security-activity.observe', $account->id) }}">
                @csrf
                <button class="btn btn-sm btn-outline-primary" type="submit" name="observe" value="{{ $guard['watch'] ? 0 : 1 }}">
                    {{ $guard['watch'] ? 'Arrêter l’observation' : 'Observer pendant 30 jours' }}
                </button>
            </form>
        @endif
        <p class="guard-note">L’observation ajoute des compteurs par minute sans modifier les droits du membre. Aucun contenu, destinataire, terme recherché ou adresse de page n’est enregistré dans ce suivi.</p>
        <ul class="guard-list">
            @forelse ($guard['activity'] as $entry)
                <li>
                    <span>{{ \App\Services\MemberSignals::LABELS[$entry->kind] }}</span>
                    <span class="guard-right"><strong>× {{ $entry->hits }}</strong><time>{{ $localTime($entry->last_at) }}</time></span>
                </li>
            @empty
                <li>Aucun événement de protection récent pour ce compte.</li>
            @endforelse
        </ul>
        {{ $guard['activity']->links('pagination::simple-bootstrap-5') }}
        <a class="d-inline-block mt-2" href="{{ route('admin.security-activity') }}#member-guard">Voir les comptes à examiner</a>
    @else
        <div class="guard-facts">
            <span><b>{{ $guard['counts']->watched }}</b> sous observation</span>
            <span><b>{{ $guard['counts']->isolated }}</b> avec signal isolé</span>
            <span><b>{{ $guard['counts']->multiple }}</b> avec indices concordants</span>
            <span>Inscriptions freinées <b>{{ $guard['blocked'] }}</b></span>
        </div>
        <ul class="guard-list">
            @forelse ($guard['profiles'] as $profile)
                <li>
                    <a href="{{ route('admin.security-activity', ['account' => $profile->id]) }}#member-guard">
                        <span><strong>{{ $profile->name }}</strong>
                            @if ($profile->expires_at)<small>Sous observation</small>@endif
                            @if ($profile->latest_signal)<small>Dernier signal le {{ $localTime($profile->latest_signal) }}</small>@endif
                        </span>
                        <span class="guard-right">
                            <span class="guard-level" data-level="{{ min(2, (int) $profile->indicators) }}">{{ $level((int) $profile->indicators) }}</span>
                            <i class="fas fa-chevron-right" aria-hidden="true"></i>
                        </span>
                    </a>
                </li>
            @empty
                <li>Aucun compte sous observation ou signalé sur cette période.</li>
            @endforelse
        </ul>
        {{ $guard['profiles']->links('pagination::simple-bootstrap-5') }}
    @endif
    <details class="guest-help mt-3">
        <summary>Comment interpréter ces chiffres ?</summary>
        <p>Un signal indique une fréquence inhabituelle, un logiciel déclarant être un robot ou plusieurs inscriptions rapides. Deux types de signaux différents suggèrent une automatisation possible. Aucun de ces indices ne prouve un abus.</p>
        <p>Chaque compte apparaît une seule fois dans sa catégorie. Le suivi manuel est indépendant du classement. Les robots anonymes sont comptés séparément. Les inscriptions freinées mesurent des tentatives, sans identifier de personne.</p>
    </details>
</section>
