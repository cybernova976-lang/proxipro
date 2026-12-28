<details class="security-fold" @if(request()->has('presence_page')) open @endif>
    <summary><i class="fas fa-user-group" aria-hidden="true"></i>Membres en ligne <span class="security-fold-count" data-online-count>{{ $onlineProfiles->total() }}</span></summary>
    <section class="security-panel mb-4" aria-labelledby="presence-title">
        <h2 class="visually-hidden" id="presence-title">Membres en ligne</h2>
        <p class="text-muted small">Relevé à <span data-checked-at>{{ $now->copy()->timezone('Indian/Mayotte')->format('H:i:s') }}</span> · heure de Mayotte</p>
        <div data-online-profiles>@include('admin.security.online-profiles')</div>
        @if($guestSessions !== null)
            <p class="small text-muted mt-3 mb-0" data-guest-activity @if(!$guestSessions) hidden @endif>
                <b data-guest-count>{{ $guestSessions }}</b> <span data-guest-label>{{ $guestSessions > 1 ? 'sessions sans connexion' : 'session sans connexion' }}</span> dans les 5 dernières minutes.
            </p>
        @endif
    </section>
</details>
<details class="security-fold" @if(request()->has('login_page') || $account) open @endif>
    <summary><i class="fas fa-user-clock" aria-hidden="true"></i>Connexions par profil</summary>
    @include('admin.security.login-profiles')
</details>
<details class="security-fold" @if(request()->has('recovery_page') || $account) open @endif>
    <summary><i class="fas fa-key" aria-hidden="true"></i>Réinitialisations de mot de passe <span class="security-fold-count">{{ $recoveries->total() }}</span></summary>
    <section class="security-panel mb-4" aria-labelledby="recovery-title">
        <h2 class="h5 fw-bold" id="recovery-title">Réinitialisations de mot de passe par compte</h2>
        <p class="text-muted small">48 dernières heures · heure de Mayotte @if($account) · {{ $account->name }} @endif</p>
        @forelse($recoveries as $recovery)
            <article class="security-recovery">
                <header class="security-recovery-heading">
                    @if($recovery->id)
                        @include('admin.security.profile', ['profile' => $recovery])
                    @else
                        <strong>Tentatives sans compte identifié</strong>
                    @endif
                    <small>Dernière activité le <time datetime="{{ \Carbon\Carbon::parse($recovery->latest_at, 'UTC')->toIso8601String() }}">{{ \Carbon\Carbon::parse($recovery->latest_at, 'UTC')->timezone('Indian/Mayotte')->format('d/m/Y à H:i') }}</time></small>
                </header>
                <dl class="security-steps">
                    @if($recovery->requests)
                        <div>
                            <dt>Demandes de réinitialisation</dt>
                            <dd><b>{{ $recovery->requests }} {{ $recovery->requests > 1 ? 'tentatives' : 'tentative' }}</b>
                                <small>{{ collect([$recovery->email_requests ? $recovery->email_requests.' par e-mail' : null, $recovery->sms_requests ? $recovery->sms_requests.' par SMS' : null])->filter()->implode(' · ') }} · renvois inclus</small>
                            </dd>
                        </div>
                    @endif
                    @if($recovery->code_checks)
                        <div><dt>Vérification du code SMS</dt><dd><b>{{ $recovery->code_checks }} {{ $recovery->code_checks > 1 ? 'essais' : 'essai' }}</b>
                            <small>{{ $recovery->valid_codes ? $recovery->valid_codes.' '.($recovery->valid_codes > 1 ? 'codes acceptés' : 'code accepté') : 'Aucun code accepté' }}</small></dd></div>
                    @endif
                    @if($recovery->submissions)
                        <div><dt>Nouveau mot de passe</dt><dd><b>{{ $recovery->submissions }} {{ $recovery->submissions > 1 ? 'tentatives' : 'tentative' }}</b>
                            <small>{{ $recovery->completions ? $recovery->completions.' '.($recovery->completions > 1 ? 'changements effectués' : 'changement effectué') : 'Aucun changement effectué' }}</small></dd></div>
                    @endif
                </dl>
                @if($recovery->id)
                    <a class="security-history-link" href="{{ route('admin.security-activity', ['account' => $recovery->id, 'action' => 'recovery']) }}#journal-title">Voir le détail des tentatives</a>
                @endif
            </article>
        @empty
            @if($recoveries->total() === 0)
                <p class="security-empty">Aucune tentative de réinitialisation enregistrée dans les dernières 48 heures{{ $account ? ' pour ce compte' : '' }}.</p>
            @else
                <a href="{{ request()->fullUrlWithoutQuery(['recovery_page']) }}#recovery-title">Revenir aux premières tentatives</a>
            @endif
        @endforelse
        @if($recoveries->hasPages())
            {{ $recoveries->links('pagination::simple-bootstrap-5') }}
        @endif
    </section>
</details>
<details class="security-fold" @if($account || request()->hasAny(['action', 'outcome', 'method', 'page']) || session('security_lookup_message') || $errors->has('lookup_email')) open @endif>
    <summary><i class="fas fa-address-book" aria-hidden="true"></i>Journal des comptes et recherche par e-mail</summary>
    @include('admin.security.activity-journal')
</details>
