@extends('admin.layouts.app')

@section('title', 'Comptes supprimés')

@section('content')
<div class="row align-items-center g-3 mb-4">
    <div class="col">
        <h2 class="h4 fw-bold">
            <i class="fas fa-user-slash text-danger me-2"></i>Comptes supprimés
        </h2>
        <p class="text-muted mb-0">Consultez les comptes supprimés et restaurez-les si nécessaire.</p>
    </div>
    @if(auth()->user()->hasAdminPrivilege('manage_users'))
    <div class="col-auto">
        <a href="{{ route('admin.blocked-emails.index') }}" class="btn btn-outline-danger">
            <i class="fas fa-envelope-circle-xmark me-2"></i>Gérer les e-mails bloqués
        </a>
    </div>
    @endif
</div>

@if($deletedUsers->isNotEmpty())
    <div class="deleted-accounts">
        @foreach($deletedUsers as $user)
            @php
                $log = $deletionLogs[$user->id] ?? null;
                $originalName = $log->name ?? $user->name;
                $originalEmail = $log->email ?? $user->email;
                $accountType = $log->account_type ?? $user->account_type;
                $summary = json_decode($log->data_summary ?? 'null', true);
                $blockedEmail = $blockedEmails->get(\App\Models\BlockedEmail::normalize($originalEmail));
            @endphp
            <article class="deleted-account pk-panel" aria-labelledby="deleted-name-{{ $user->id }}">
                <header class="deleted-account__identity">
                    <span class="deleted-account__avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($originalName, 0, 1)) }}</span>
                    <div>
                        <h3 id="deleted-name-{{ $user->id }}">{{ $originalName }}</h3>
                        <div class="deleted-account__email"><span class="visually-hidden">E-mail d’origine </span>{{ $originalEmail }}</div>
                        <div class="deleted-account__type">
                            <span>{{ $accountType === 'professionnel' ? 'Professionnel' : 'Particulier' }}</span>
                            @if(!empty($summary['is_service_provider']))<span>Prestataire</span>@endif
                            <small>Compte nº {{ $user->id }}</small>
                        </div>
                    </div>
                </header>

                @if($summary)
                    <section class="deleted-account__activity">
                        <h4>Activité avant suppression</h4>
                        <dl>
                            <div><dt>Annonces</dt><dd>{{ $summary['ads_count'] ?? 0 }}</dd></div>
                            <div><dt>Messages</dt><dd>{{ $summary['messages_count'] ?? 0 }}</dd></div>
                            <div><dt>Avis reçus</dt><dd>{{ $summary['reviews_received'] ?? 0 }}</dd></div>
                        </dl>
                    </section>
                @endif

                <section class="deleted-account__history">
                    <h4>Historique du compte</h4>
                    <dl>
                        <div>
                            <dt>Inscription</dt>
                            <dd>@if($user->created_at)<time datetime="{{ $user->created_at->toDateString() }}">{{ $user->created_at->format('d/m/Y') }}</time>@else Date inconnue @endif</dd>
                        </div>
                        <div>
                            <dt>Suppression</dt>
                            <dd>
                                <time datetime="{{ $user->deleted_at->toIso8601String() }}">{{ $user->deleted_at->format('d/m/Y à H:i') }}</time>
                                <small>({{ $user->deleted_at->diffForHumans() }})</small>
                            </dd>
                        </div>
                        <div><dt>Motif</dt><dd>{{ $log->reason ?? 'Non spécifié' }}</dd></div>
                    </dl>
                </section>

                <section class="deleted-account__access">
                    <h4>Réinscription</h4>
                    <div>
                        @if($blockedEmail)
                            <span class="text-danger"><i class="fas fa-ban" aria-hidden="true"></i> E-mail bloqué</span>
                            @if(auth()->user()->hasAdminPrivilege('manage_users'))
                            <form action="{{ route('admin.blocked-emails.destroy', $blockedEmail) }}" method="POST"
                                  onsubmit="return confirm(@js('Autoriser à nouveau '.$originalEmail.' à créer un compte ?'));">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-outline-secondary" type="submit">Autoriser l’e-mail</button>
                            </form>
                            @endif
                        @else
                            <span class="text-success"><i class="fas fa-check-circle" aria-hidden="true"></i> Autorisée</span>
                            @if(auth()->user()->hasAdminPrivilege('manage_users'))
                            <form action="{{ route('admin.blocked-emails.from-deleted-account', $user->id) }}" method="POST"
                                  onsubmit="return confirm(@js('Empêcher '.$originalEmail.' de créer un nouveau compte ?'));">
                                @csrf
                                <input type="hidden" name="reason" value="Blocage décidé depuis l’historique du compte supprimé #{{ $user->id }}.">
                                <button class="btn btn-sm btn-outline-secondary" type="submit">Bloquer l’e-mail</button>
                            </form>
                            @endif
                        @endif
                    </div>
                </section>

                @if(auth()->user()->hasAdminPrivilege('restore_accounts'))
                <footer class="deleted-account__actions">
                    <form action="{{ route('admin.accounts.restore', $user->id) }}" method="POST"
                          onsubmit="return confirm(@js('Restaurer le compte de '.$originalName.' ?'));">
                        @csrf
                        <button class="btn btn-sm btn-success" type="submit">Restaurer</button>
                    </form>
                    @if(auth()->user()->isPrincipalAdmin())
                    <form action="{{ route('admin.accounts.force-delete', $user->id) }}" method="POST"
                          onsubmit="return confirm(@js('Supprimer définitivement le compte de '.$originalName.' et toutes ses données ? Cette action est irréversible.'));">
                        @csrf
                        @method('DELETE')
                        @if(in_array($user->id, $documentOwners))
                            <label class="d-flex align-items-start gap-2 mb-2">
                                <input type="checkbox" class="form-check-input flex-shrink-0" name="confirm_archive_loss" value="1" required>
                                <span>J’ai vérifié que les documents professionnels de ce compte peuvent être supprimés.</span>
                            </label>
                        @endif
                        <button class="btn btn-sm btn-outline-danger" type="submit">Supprimer définitivement</button>
                    </form>
                    @endif
                </footer>
                @endif
            </article>
        @endforeach
    </div>
    @if($deletedUsers->hasPages())
        <div class="mt-3">{{ $deletedUsers->links('admin.partials.pagination') }}</div>
    @endif
@else
    <div class="pk-panel text-center py-5">
        <i class="fas fa-user-check fa-3x text-success mb-3" aria-hidden="true"></i>
        <h3 class="h5">Aucun compte supprimé</h3>
        <p class="text-muted mb-0">Tous les comptes utilisateurs sont actifs.</p>
    </div>
@endif

<p class="text-muted small mt-3">Les comptes qui contiennent encore des documents professionnels nécessitent un examen avant la suppression définitive. Une restauration du compte ne récupère pas les fichiers déjà effacés.</p>
@endsection
