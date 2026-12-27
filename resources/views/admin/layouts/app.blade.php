<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <title>Admin - @yield('title', 'Prokejem')</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('css/form-validation.css') }}?v=20260902">
    <script defer src="{{ asset('js/form-validation.js') }}?v=20260902"></script>
    <script defer src="{{ asset('js/admin-tables.js') }}?v={{ @filemtime(public_path('js/admin-tables.js')) ?: 1 }}"></script>
    <style>
        :root {
            --sidebar-width: 250px;
            --admin-bar-offset: 76px;
            scroll-padding-top: var(--admin-bar-offset);
        }
        
        body {
            background-color: var(--pk-page-canvas);
        }
        
        .sidebar {
            width: var(--sidebar-width);
            height: 100vh;
            position: fixed;
            background: linear-gradient(180deg, #2c3e50, #1a252f);
            color: white;
            /* Le menu est plus haut que l'écran d'un ordinateur portable :
               sans défilement, ses derniers liens restaient inaccessibles. */
            overflow-y: auto;
        }
        
        .main-content {
            margin-left: var(--sidebar-width);
            padding: 20px;
            position: relative;
            /* Ne pas créer de contexte d'empilement : les fonds Bootstrap sont
               ajoutés sous <body> et passeraient sinon devant les modales. */
            z-index: auto;
        }

        .modal {
            z-index: 1060;
        }

        .modal-backdrop {
            z-index: 1050;
        }
        
        .sidebar-header {
            padding: 20px;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }

        .admin-brand-mark {
            width: 42px;
            height: 42px;
            flex: 0 0 42px;
            object-fit: contain;
            padding: 3px;
            border-radius: 12px;
            background: #fff;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.2);
        }
        
        .sidebar-menu {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        
        .sidebar-menu li {
            margin: 5px 0;
        }
        
        .sidebar-menu a {
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            padding: 10px 20px;
            display: block;
            transition: all 0.3s;
        }
        
        .sidebar-menu a:hover, .sidebar-menu a.active {
            color: white;
            background: rgba(255,255,255,0.1);
            border-left: 4px solid #3498db;
        }

        .admin-topbar {
            position: sticky;
            top: 0;
            z-index: 1025;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            padding: 8px 12px;
            margin-bottom: 24px;
            background: #fff;
            border: 1px solid var(--pk-panel-border);
            border-radius: 14px;
            box-shadow: var(--pk-panel-shadow);
        }

        .admin-topbar .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            min-width: 44px;
            min-height: 44px;
            border-radius: 10px;
            font-size: .9rem;
            font-weight: 600;
            white-space: nowrap;
        }

        .admin-topbar .admin-menu-toggle { display: none; }
        .admin-topbar .admin-back { color: #164e98; background: #edf4ff; }
        .admin-topbar .admin-back:hover { background: #dceaff; }
        .admin-feed-link { color: #41556d; }
        .admin-feed-link:hover { background: #f0f4f9; }
        .admin-identity {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
            margin-left: auto;
            padding-right: 8px;
            color: #42556b;
        }
        .admin-identity__name {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .admin-logout { margin: 0; }
        .admin-logout .btn { border-color: #efcdd2; color: #a12335; }
        .admin-logout .btn:hover { color: #fff; background: #a12335; }
        .admin-menu-account { display: none; }

        @media (max-width: 1099px) {
            .admin-identity .badge { display: none; }
        }

        @media (max-width: 479px), (min-width: 769px) and (max-width: 999px) {
            .admin-feed-link-label { display: none; }
        }
        
        .stat-card {
            border-radius: 10px;
            border: none;
            transition: transform 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
        }

        a:focus-visible .stat-card {
            outline: 3px solid rgba(13, 110, 253, 0.45);
            outline-offset: 3px;
        }
        
        @media (max-width: 768px) {
            html,
            body {
                width: 100%;
                max-width: 100%;
                overflow-x: clip;
                -webkit-text-size-adjust: 100%;
            }

            .sidebar {
                top: 0;
                left: 0;
                margin-left: 0;
                z-index: 1050;
                overflow-y: auto;
                width: min(86vw, 280px);
                transform: translateX(-100%);
                visibility: hidden;
                pointer-events: none;
                transition: transform 0.3s ease, visibility 0s linear 0.3s;
            }
            
            .main-content {
                margin-left: 0;
                padding: 12px;
            }
            
            .sidebar.active {
                transform: translateX(0);
                visibility: visible;
                pointer-events: auto;
                transition-delay: 0s;
            }

            .sidebar-close-btn {
                display: block !important;
                flex: 0 0 44px;
                height: 44px;
                margin: -7px -12px 0 0;
            }

            .admin-topbar {
                padding: 6px;
                gap: 6px;
                margin-bottom: 12px;
            }
            .admin-topbar .btn { padding-inline: 9px; }
            .admin-topbar .admin-menu-toggle { display: inline-flex; }
            .admin-identity { display: none; }
            .admin-logout { margin-left: auto; }
            .admin-menu-account {
                display: block;
                padding: 12px 20px 0;
                overflow-wrap: anywhere;
                color: #deebfc;
                font-size: .9rem;
            }

            .main-content .container-fluid {
                padding: 0;
            }

            .main-content .table-responsive {
                width: 100%;
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }

            .main-content .table-responsive > table {
                min-width: 680px;
            }

            .main-content input,
            .main-content select,
            .main-content textarea {
                font-size: 16px !important;
            }

            .main-content .modal-dialog {
                max-width: calc(100vw - 20px);
                margin: 10px auto;
            }
        }

        @media (max-width: 359px) {
            .admin-topbar .btn { padding-inline: 6px; font-size: .85rem; }
            .admin-logout i { display: none; }
        }

        .sidebar-close-btn {
            display: none;
            background: none;
            border: none;
            color: rgba(255,255,255,0.8);
            font-size: 1.2rem;
            cursor: pointer;
            padding: 0;
            line-height: 1;
        }

        .sidebar-close-btn:hover {
            color: white;
        }

        .sidebar-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1040;
        }

        .sidebar-overlay.active {
            display: block;
        }
    </style>
    <link rel="stylesheet" href="{{ asset('css/admin-mobile.css') }}?v={{ @filemtime(public_path('css/admin-mobile.css')) ?: 1 }}">
    @stack('page-styles')
    @include('partials.content-panel-styles')
</head>
<body class="device-{{ $deviceType ?? 'desktop' }}{{ ($isMobile ?? false) ? ' is-mobile' : '' }}">
    <!-- Sidebar -->
    <div class="sidebar" id="adminSidebar">
        <div class="sidebar-header d-flex align-items-start justify-content-between">
            <div class="d-flex align-items-center gap-2">
                <x-brand-mark :size="42" class="admin-brand-mark" :decorative="false" />
                <div>
                    <h4 class="mb-0">Administration</h4>
                    <small class="text-muted">{{ config('app.name', 'Prokejem') }}</small>
                </div>
            </div>
            <button type="button" class="sidebar-close-btn" id="sidebarClose" aria-label="Fermer le menu">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="admin-menu-account"><i class="fas fa-user-shield me-2" aria-hidden="true"></i>{{ auth()->user()->name }}</div>
        
        <ul class="sidebar-menu mt-4">
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.dashboard'))
            <li>
                <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                    <i class="fas fa-tachometer-alt me-2"></i> Tableau de bord
                </a>
            </li>
            <li><a href="{{ route('admin.einvoices') }}" class="{{ request()->routeIs('admin.einvoices') ? 'active' : '' }}">
                <i class="fas fa-file-invoice me-2"></i> Facturation électronique
            </a></li>
            @if(auth()->user()?->isPrincipalAdmin() && \App\Services\EInvoicing\OperationApproval::enforced())
                <li><a href="{{ route('admin.einvoices.approvals') }}" class="{{ request()->routeIs('admin.einvoices.approvals') ? 'active' : '' }}">
                    <i class="fas fa-shield-alt me-2"></i> Validations SUPER PDP
                    @if($pendingInvoices = \App\Services\EInvoicing\OperationApproval::pending())
                        <span class="badge bg-danger">{{ $pendingInvoices }}</span>
                    @endif
                </a></li>
            @endif
            <li><a href="{{ route('admin.regulations.index') }}" class="{{ request()->routeIs('admin.regulations.*') ? 'active' : '' }}">
                <i class="fas fa-scale-balanced me-2" aria-hidden="true"></i> Veille réglementaire
                @if(\App\Services\RegulatoryWatch::needsAttention())
                    <i class="fas fa-circle text-warning ms-1" style="font-size:9px" aria-hidden="true"></i><span class="visually-hidden">À examiner</span>
                @endif
            </a></li>
            @endif
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.users'))
            <li>
                <a href="{{ route('admin.users') }}" class="{{ request()->routeIs('admin.users*') ? 'active' : '' }}">
                    <i class="fas fa-users me-2"></i> Utilisateurs
                </a>
            </li>
            @endif
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.ads'))
            <li>
                <a href="{{ route('admin.ads') }}" class="{{ request()->routeIs('admin.ads*') ? 'active' : '' }}">
                    <i class="fas fa-bullhorn me-2"></i> Annonces
                </a>
            </li>
            @endif
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.operations'))
            <li>
                <a href="{{ route('admin.operations') }}" class="{{ request()->routeIs('admin.operations') ? 'active' : '' }}">
                    <i class="fas fa-list-check me-2" style="color: #dc2626;"></i> À traiter
                </a>
            </li>
            @endif
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.feed-health'))
            <li>
                <a href="{{ route('admin.feed-health') }}" class="{{ request()->routeIs('admin.feed-health') ? 'active' : '' }}">
                    <i class="fas fa-heart-pulse me-2"></i> Santé du feed
                </a>
            </li>
            @endif
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.emails.index'))
            <li>
                @php
                    $pendingEmailCount = \App\Models\ManagedEmail::where('status', 'pending')->count();
                @endphp
                <a href="{{ route('admin.emails.index') }}" class="{{ request()->routeIs('admin.emails.*') ? 'active' : '' }}" style="position:relative;">
                    <i class="fas fa-envelope-open-text me-2" style="color:#60a5fa;"></i> E-mails
                    @if($pendingEmailCount > 0)<span class="badge bg-danger rounded-pill" style="position:absolute;right:15px;top:50%;transform:translateY(-50%);">{{ $pendingEmailCount }}</span>@endif
                </a>
            </li>
            @endif
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.boosts'))
            <li>
                @php
                    $activeBoostsCount = \App\Models\Ad::where('is_boosted', true)->where('boost_end', '>', now())->count()
                        + \App\Models\Ad::where('is_urgent', true)->where(function($q) { $q->whereNull('urgent_until')->orWhere('urgent_until', '>', now()); })->count();
                @endphp
                <a href="{{ route('admin.boosts') }}" class="{{ request()->routeIs('admin.boosts*') ? 'active' : '' }}" style="position: relative;">
                    <i class="fas fa-rocket me-2" style="color: #f59e0b;"></i> Boosts & Urgents
                    @if($activeBoostsCount > 0)
                        <span class="badge bg-warning text-dark rounded-pill" style="position: absolute; right: 15px; top: 50%; transform: translateY(-50%); font-size: 0.7rem;">{{ $activeBoostsCount }}</span>
                    @endif
                </a>
            </li>
            @endif
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.verifications'))
            <li>
                @php
                    $pendingVerifCount = \App\Models\IdentityVerification::whereIn('status', ['pending', 'returned'])->count();
                @endphp
                <a href="{{ route('admin.verifications') }}" class="{{ request()->routeIs('admin.verifications*') ? 'active' : '' }}" style="position: relative;">
                    <i class="fas fa-shield-alt me-2" style="color: #10b981;"></i> Vérifications
                    @if($pendingVerifCount > 0)
                        <span class="badge bg-danger rounded-pill" style="position: absolute; right: 15px; top: 50%; transform: translateY(-50%); font-size: 0.7rem;">{{ $pendingVerifCount }}</span>
                    @endif
                </a>
            </li>
            @endif
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.subscriptions'))
            <li>
                <a href="{{ route('admin.subscriptions') }}" class="{{ request()->routeIs('admin.subscriptions*') ? 'active' : '' }}">
                    <i class="fas fa-crown me-2" style="color: #f59e0b;"></i> Abonnements
                </a>
            </li>
            @endif
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.payments.index'))
            <li>
                <a href="{{ route('admin.payments.index') }}" class="{{ request()->routeIs('admin.payments.*') ? 'active' : '' }}">
                    <i class="fas fa-credit-card me-2" style="color: #2563eb;"></i> Paiements Stripe
                </a>
            </li>
            @endif
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.deleted-accounts'))
            <li>
                <a href="{{ route('admin.deleted-accounts') }}" class="{{ request()->routeIs('admin.deleted-accounts') ? 'active' : '' }}">
                    <i class="fas fa-trash me-2"></i> Comptes supprimés
                </a>
            </li>
            @endif
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.blocked-emails.index'))
            <li>
                <a href="{{ route('admin.blocked-emails.index') }}" class="{{ request()->routeIs('admin.blocked-emails.*') ? 'active' : '' }}">
                    <i class="fas fa-envelope-circle-xmark me-2"></i> E-mails bloqués
                </a>
            </li>
            @endif
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.security-activity'))
            <li>
                <a href="{{ route('admin.security-activity') }}" class="{{ request()->routeIs('admin.security-activity') ? 'active' : '' }}">
                    <i class="fas fa-shield-alt me-2"></i> Activité et sécurité
                    @php
                        $securityBadge = \App\Support\SecurityAlerts::badge();
                    @endphp
                    <span class="badge rounded-pill bg-danger ms-1" data-security-badge @if(!$securityBadge) hidden @endif aria-label="Alertes de sécurité">{{ $securityBadge }}</span>
                </a>
            </li>
            <li>
                <a href="{{ route('admin.security-activity.incidents') }}" class="{{ request()->routeIs('admin.security-activity.incidents') ? 'active' : '' }}">
                    <i class="fas fa-shield-halved me-2" aria-hidden="true"></i> Incidents de sécurité
                </a>
            </li>
            @endif
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.usage'))
            <li>
                <a href="{{ route('admin.usage') }}" class="{{ request()->routeIs('admin.usage') ? 'active' : '' }}">
                    <i class="fas fa-chart-line me-2"></i> Utilisation réelle
                </a>
            </li>
            @endif
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.tools'))
            <li>
                <a href="{{ route('admin.tools') }}" class="{{ request()->routeIs('admin.tools') ? 'active' : '' }}">
                    <i class="fas fa-chart-column me-2"></i> Prokejem Outils
                </a>
            </li>
            @endif
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.visibility'))
            <li>
                <a href="{{ route('admin.visibility') }}" class="{{ request()->routeIs('admin.visibility') ? 'active' : '' }}">
                    <i class="fas fa-magnifying-glass-chart me-2"></i> Visibilité Google et IA
                </a>
            </li>
            @endif
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.campaigns'))
            <li>
                <a href="{{ route('admin.campaigns') }}" class="{{ request()->routeIs('admin.campaigns') ? 'active' : '' }}">
                    <i class="fas fa-bullhorn me-2"></i> Campagnes de publicité
                </a>
            </li>
            @endif
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.stats'))
            <li>
                <a href="{{ route('admin.stats') }}" class="{{ request()->routeIs('admin.stats') ? 'active' : '' }}">
                    <i class="fas fa-chart-bar me-2"></i> Statistiques
                </a>
            </li>
            @endif
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.advertisements'))
            <li>
                <a href="{{ route('admin.advertisements') }}" class="{{ request()->routeIs('admin.advertisements*') ? 'active' : '' }}">
                    <i class="fas fa-ad me-2" style="color: #f59e0b;"></i> Publicités
                </a>
            </li>
            @endif
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.reports'))
            <li>
                @php
                    $pendingReportsCount = \App\Models\Report::where('status', 'pending')->count();
                @endphp
                <a href="{{ route('admin.reports') }}" class="{{ request()->routeIs('admin.reports*') ? 'active' : '' }}" style="position: relative;">
                    <i class="fas fa-flag me-2" style="color: #e41e3f;"></i> Signalements
                    @if($pendingReportsCount > 0)
                        <span class="badge bg-danger rounded-pill" style="position: absolute; right: 15px; top: 50%; transform: translateY(-50%); font-size: 0.7rem;">{{ $pendingReportsCount }}</span>
                    @endif
                </a>
            </li>
            @endif
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.contact-messages'))
            <li>
                @php
                    $pendingContactCount = \App\Models\ContactMessage::where('status', 'pending')->count();
                @endphp
                <a href="{{ route('admin.contact-messages') }}" class="{{ request()->routeIs('admin.contact-messages*') ? 'active' : '' }}" style="position: relative;">
                    <i class="fas fa-envelope me-2" style="color: #3b82f6;"></i> Messages contact
                    @if($pendingContactCount > 0)
                        <span class="badge bg-danger rounded-pill" style="position: absolute; right: 15px; top: 50%; transform: translateY(-50%); font-size: 0.7rem;">{{ $pendingContactCount }}</span>
                    @endif
                </a>
            </li>
            @endif
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.terms.index'))
            <li>
                <a href="{{ route('admin.terms.index') }}" class="{{ request()->routeIs('admin.terms.*') ? 'active' : '' }}">
                    <i class="fas fa-file-signature me-2"></i> Conditions (CGU)
                </a>
            </li>
            @endif
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.settings'))
            <li>
                <a href="{{ route('admin.settings') }}" class="{{ request()->routeIs('admin.settings') ? 'active' : '' }}">
                    <i class="fas fa-cog me-2"></i> Paramètres
                </a>
            </li>
            @endif
            @if(\App\Support\AdminAccess::allows(auth()->user(), 'admin.admins'))
            <li class="mt-3">
                <a href="{{ route('admin.admins') }}" class="{{ request()->routeIs('admin.admins*') ? 'active' : '' }}" style="border-left: 3px solid #f59e0b;">
                    <i class="fas fa-user-shield me-2" style="color: #f59e0b;"></i> Gestion Admins
                </a>
            </li>
            @endif
            @if(auth()->user()->hasAdminPrivilege('grant_premium') && ! auth()->user()->hasAdminPrivilege('manage_subscriptions'))
            <li><a href="{{ route('admin.premium.create') }}"><i class="fas fa-gift me-2"></i>Accorder le Premium</a></li>
            @endif
            <li class="mt-4">
                <a href="{{ route('feed') }}">
                    <i class="fas fa-house me-2"></i> Retour au feed
                </a>
            </li>
        </ul>
    </div>

    <!-- Overlay mobile -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- Main Content -->
    <div class="main-content">
        @php
            // Accès direct ou nouvel onglet sans historique dans cette rubrique.
            $adminHome = \App\Support\AdminAccess::home(auth()->user()) ?? 'feed';
            $adminParent = $__env->yieldContent('adminParent');
            $adminBackUrl = match (true) {
                (bool) $adminParent => route($adminParent),
                request()->query() !== [] => request()->url(),
                request()->routeIs($adminHome) => route('feed'),
                default => route($adminHome),
            };
        @endphp
        <nav class="admin-topbar" aria-label="Navigation de l’administration">
            <button type="button" class="btn btn-outline-primary admin-menu-toggle" id="sidebarToggle"
                    aria-controls="adminSidebar" aria-expanded="false" aria-label="Ouvrir le menu d’administration">
                <i class="fas fa-bars" aria-hidden="true"></i>
            </button>
            <a id="adminBack" href="{{ $adminBackUrl }}" class="btn admin-back" title="Revenir à la page précédente">
                <i class="fas fa-arrow-left" aria-hidden="true"></i> Retour
            </a>
            <a href="{{ route('feed') }}" class="btn admin-feed-link"
               id="adminFeedReturn" aria-label="Retourner à la page d’accueil feed" title="Accueil du site">
                <i class="fas fa-house" aria-hidden="true"></i>
                <span class="admin-feed-link-label">Accueil du site</span>
            </a>
            <div class="admin-identity">
                <span class="admin-identity__name">{{ auth()->user()->name }}</span>
                <span class="badge bg-success">Administrateur</span>
            </div>
            <form class="admin-logout" data-session-logout method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="btn btn-outline-danger">
                    <i class="fas fa-right-from-bracket" aria-hidden="true"></i> Déconnexion
                </button>
            </form>
        </nav>

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                {{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if(session('warning'))
            <div class="alert alert-warning alert-dismissible fade show" role="alert">
                {{ session('warning') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <strong>Impossible d’enregistrer :</strong>
                <ul class="mb-0 mt-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        <!-- Contenu de la page -->
        <div class="container-fluid">
            @yield('content')
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Plusieurs anciennes vues déclarent leurs modales dans un tableau ou
        // dans .main-content. Les placer directement sous <body> garantit que
        // leur z-index est comparé au même niveau que le fond Bootstrap.
        document.querySelectorAll('.main-content .modal').forEach(function (modal) {
            document.body.appendChild(modal);
        });

        // L'historique de cet onglet conserve les filtres, la pagination et le défilement.
        // En entrée directe, le lien HTML pointe déjà vers la rubrique parente.
        document.getElementById('adminBack').addEventListener('click', function (event) {
            if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

            const nav = window.navigation;
            const previous = nav?.currentEntry
                ? nav.entries()[nav.currentEntry.index - 1]?.url
                : (history.length > 1 ? document.referrer : '');
            const target = previous && new URL(previous);
            event.preventDefault();
            if (target && target.origin === location.origin && target.href !== location.href
                && !/^\/(login|logout|register)(\/|$)/.test(target.pathname)) {
                history.back();
            } else {
                // Ne pas remettre la fiche dans l’historique quand on rejoint sa liste.
                location.replace(this.href);
            }
        });

        // Toggle sidebar sur mobile
        const sidebar = document.querySelector('.sidebar');
        const overlay = document.getElementById('sidebarOverlay');
        const toggleBtn = document.getElementById('sidebarToggle');
        const closeBtn = document.getElementById('sidebarClose');

        function openSidebar() {
            sidebar.classList.add('active');
            overlay.classList.add('active');
            toggleBtn?.setAttribute('aria-expanded', 'true');
            document.body.style.overflow = 'hidden';
        }

        function closeSidebar() {
            sidebar.classList.remove('active');
            overlay.classList.remove('active');
            toggleBtn?.setAttribute('aria-expanded', 'false');
            document.body.style.overflow = '';
        }

        window.addEventListener('pageshow', function (event) {
            if (event.persisted) closeSidebar();
        });

        if (toggleBtn) {
            toggleBtn.addEventListener('click', function() {
                if (sidebar.classList.contains('active')) {
                    closeSidebar();
                } else {
                    openSidebar();
                }
            });
        }

        if (closeBtn) {
            closeBtn.addEventListener('click', closeSidebar);
        }

        if (overlay) {
            overlay.addEventListener('click', closeSidebar);
        }

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && sidebar.classList.contains('active')) {
                closeSidebar();
                toggleBtn?.focus();
            }
        });

        const desktopSidebarMedia = window.matchMedia('(min-width: 769px)');
        const handleSidebarBreakpoint = function (event) {
            if (event.matches) closeSidebar();
        };

        if (desktopSidebarMedia.addEventListener) {
            desktopSidebarMedia.addEventListener('change', handleSidebarBreakpoint);
        } else {
            desktopSidebarMedia.addListener(handleSidebarBreakpoint);
        }
    </script>
    @include('partials.user-presence')
</body>
</html>
