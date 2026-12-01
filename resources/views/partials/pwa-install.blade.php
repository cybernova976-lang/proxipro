<style>
    .pwa-install-button {
        position: fixed;
        right: 1rem;
        bottom: calc(1rem + env(safe-area-inset-bottom));
        z-index: 10020;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0;
        min-height: 48px;
        padding: 0;
        border: 0;
        border-radius: 999px;
        color: #fff;
        background: linear-gradient(135deg, #4f46e5, #7c3aed);
        box-shadow: 0 12px 30px rgba(79, 70, 229, .32);
        font: 700 .9rem/1.2 Inter, ui-sans-serif, system-ui, -apple-system, sans-serif;
        transition: transform .2s ease, box-shadow .2s ease;
    }

    /* Le bouton porte deux actions : installer, ou ne plus proposer. */
    .pwa-install-action,
    .pwa-install-dismiss {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 48px;
        border: 0;
        color: inherit;
        background: transparent;
        font: inherit;
        cursor: pointer;
    }

    .pwa-install-action {
        gap: .6rem;
        padding: .75rem .6rem .75rem 1rem;
        border-radius: 999px 0 0 999px;
    }

    .pwa-install-dismiss {
        min-width: 44px;
        padding: 0 .85rem 0 .6rem;
        border-left: 1px solid rgba(255, 255, 255, .28);
        border-radius: 0 999px 999px 0;
    }

    .pwa-install-dismiss:hover { background: rgba(255, 255, 255, .14); }

    .pwa-install-action:focus-visible,
    .pwa-install-dismiss:focus-visible {
        outline: 3px solid rgba(255, 255, 255, .75);
        outline-offset: -4px;
    }

    .pwa-install-button .pwa-install-dismiss svg {
        width: 16px;
        height: 16px;
    }

    .pwa-install-button:hover {
        transform: translateY(-2px);
        box-shadow: 0 16px 36px rgba(79, 70, 229, .4);
    }

    .pwa-install-button:focus-visible,
    .pwa-ios-close:focus-visible {
        outline: 3px solid rgba(99, 102, 241, .35);
        outline-offset: 3px;
    }

    .pwa-install-button[hidden],
    body:has(.push-notification-prompt:not([hidden])) .pwa-install-button,
    .pwa-ios-dialog[hidden] {
        display: none !important;
    }

    .pwa-install-button svg {
        width: 20px;
        height: 20px;
        flex: 0 0 auto;
    }

    .pwa-ios-dialog {
        position: fixed;
        inset: 0;
        z-index: 10030;
        display: grid;
        place-items: end center;
        padding: 1rem;
        padding-bottom: calc(1rem + env(safe-area-inset-bottom));
        background: rgba(15, 23, 42, .52);
        backdrop-filter: blur(4px);
        -webkit-backdrop-filter: blur(4px);
    }

    .pwa-ios-dialog-card {
        width: min(100%, 430px);
        padding: 1.25rem;
        border-radius: 22px;
        color: #1e293b;
        background: #fff;
        box-shadow: 0 24px 60px rgba(15, 23, 42, .28);
        font-family: Inter, ui-sans-serif, system-ui, -apple-system, sans-serif;
    }

    .pwa-ios-dialog-card h2 {
        margin: 0 0 .65rem;
        color: #0f172a;
        font-size: 1.15rem;
        font-weight: 800;
    }

    .pwa-ios-dialog-card p {
        margin: 0 0 .85rem;
        color: #475569;
        line-height: 1.55;
    }

    .pwa-ios-steps {
        margin: 0 0 1rem;
        padding-left: 1.3rem;
        color: #334155;
        line-height: 1.55;
    }

    .pwa-ios-close {
        width: 100%;
        min-height: 44px;
        border: 0;
        border-radius: 12px;
        color: #fff;
        background: #4f46e5;
        font: 700 .95rem/1 Inter, ui-sans-serif, system-ui, -apple-system, sans-serif;
        cursor: pointer;
    }

    @media (max-width: 480px) {
        .pwa-install-button {
            right: .75rem;
            bottom: calc(.75rem + env(safe-area-inset-bottom));
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .pwa-install-button { transition: none; }
    }

    @media (max-width: 900px) {
        body:has(.pk-tabbar) .pwa-install-button {
            bottom: calc(90px + env(safe-area-inset-bottom));
        }
    }
</style>

<div id="pwaInstallButton" class="pwa-install-button" hidden>
    <button type="button" id="pwaInstallAction" class="pwa-install-action" aria-label="Installer l’application Prokejem">
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M12 3v11m0 0 4-4m-4 4-4-4M5 17v2a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-2" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        <span>Installer Prokejem</span>
    </button>
    <button type="button" id="pwaInstallDismiss" class="pwa-install-dismiss" aria-label="Ne plus proposer l’installation de l’application" title="Ne plus proposer">
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M6 6l12 12M18 6 6 18" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/>
        </svg>
    </button>
</div>

<div
    id="pwaIosDialog"
    class="pwa-ios-dialog"
    role="dialog"
    aria-modal="true"
    aria-labelledby="pwaIosDialogTitle"
    hidden
>
    <div class="pwa-ios-dialog-card">
        <h2 id="pwaIosDialogTitle">Installer Prokejem</h2>
        <div data-pwa-help="ios">
            <p>Sur l’iPhone, l’installation se fait depuis le menu de partage du navigateur.</p>
            <ol class="pwa-ios-steps">
                <li>Touchez l’icône <strong>Partager</strong>.</li>
                <li>Choisissez <strong>Sur l’écran d’accueil</strong>.</li>
                <li>Confirmez avec <strong>Ajouter</strong>.</li>
            </ol>
        </div>
        <div data-pwa-help="other" hidden>
            <p>L’installation se fait depuis le menu de votre navigateur.</p>
            <ol class="pwa-ios-steps">
                <li>Ouvrez le menu du navigateur (les trois points, en haut ou en bas de l’écran).</li>
                <li>Choisissez <strong>Installer l’application</strong> ou <strong>Ajouter à l’écran d’accueil</strong>.</li>
                <li>Confirmez avec <strong>Installer</strong>.</li>
            </ol>
            <p>Si Prokejem est déjà installée, vous la trouverez sur votre écran d’accueil.</p>
        </div>
        <button type="button" id="pwaIosDialogClose" class="pwa-ios-close">J’ai compris</button>
    </div>
</div>

<script>
(() => {
    'use strict';

    if ('serviceWorker' in navigator && window.isSecureContext) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('/service-worker.js', { scope: '/' }).catch(() => {});
        });
    }

    const installButton = document.getElementById('pwaInstallButton');
    const installAction = document.getElementById('pwaInstallAction');
    const installDismiss = document.getElementById('pwaInstallDismiss');
    const iosDialog = document.getElementById('pwaIosDialog');
    const iosDialogClose = document.getElementById('pwaIosDialogClose');
    @php
        // Pas de bouton flottant sur les écrans de saisie : il recouvrirait le bouton
        // d'enregistrement. L'espace Pro (devis, factures, statut) en fait partie.
        $installSurfaceAllowed = !request()->routeIs('messages.*', 'demand.*', 'ads.create', 'ads.edit', 'login', 'register', 'pro.*');
    @endphp
    const installSurfaceAllowed = @json($installSurfaceAllowed);

    if (!installButton || !installAction || !installDismiss || !iosDialog || !iosDialogClose) return;

    // « Ne plus proposer » : le refus est retenu sur cet appareil pendant 30 jours.
    const DISMISS_KEY = 'pkInstallDismissedUntil';
    const DISMISS_DAYS = 30;
    const installDismissed = () => {
        try {
            return Number(window.localStorage.getItem(DISMISS_KEY) || 0) > Date.now();
        } catch (error) {
            return false;
        }
    };

    const standalone = window.matchMedia('(display-mode: standalone)').matches
        || window.navigator.standalone === true;
    const iosDevice = /iphone|ipad|ipod/i.test(window.navigator.userAgent)
        || (window.navigator.platform === 'MacIntel' && window.navigator.maxTouchPoints > 1);

    // Boutons permanents « Installer l'application » (pied de page, menu mobile) : toujours visibles
    // dans un navigateur, même si la pastille flottante a été refusée. Ils ne sont masqués que
    // dans l'application déjà installée.
    const installTriggers = document.querySelectorAll('[data-pwa-install-trigger]');
    if (standalone) {
        installTriggers.forEach((trigger) => { trigger.hidden = true; });
        return;
    }

    const floatingAllowed = installSurfaceAllowed && !installDismissed();
    if (!floatingAllowed && !installTriggers.length) return;

    let deferredInstallPrompt = null;

    const showInstallButton = () => {
        if (!floatingAllowed) return;
        installButton.hidden = false;
        document.documentElement.classList.add('pwa-install-available');
    };

    const hideFloatingButton = () => {
        installButton.hidden = true;
        document.documentElement.classList.remove('pwa-install-available');
    };

    const hideInstallButton = () => {
        installTriggers.forEach((trigger) => { trigger.hidden = true; });
        hideFloatingButton();
    };

    const hideIosDialog = () => {
        iosDialog.hidden = true;
        document.body.style.overflow = '';
        if (!installButton.hidden) installAction.focus();
    };

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredInstallPrompt = event;
        showInstallButton();
    });

    if (iosDevice) showInstallButton();

    installDismiss.addEventListener('click', () => {
        try {
            window.localStorage.setItem(DISMISS_KEY, String(Date.now() + DISMISS_DAYS * 24 * 60 * 60 * 1000));
        } catch (error) {
            // Stockage indisponible (navigation privée) : le bouton disparaît au moins pour cette page.
        }
        hideFloatingButton();
    });

    const startInstall = async () => {
        if (deferredInstallPrompt) {
            const installPrompt = deferredInstallPrompt;
            deferredInstallPrompt = null;
            hideFloatingButton();
            try {
                // prompt() renvoie une promesse : l'attendre fait remonter un refus du navigateur.
                await installPrompt.prompt();
                await installPrompt.userChoice;

                return;
            } catch (error) {
                // Le navigateur a refusé d'ouvrir sa fenêtre : on montre le mode d'emploi.
            }
        }

        iosDialog.querySelectorAll('[data-pwa-help]').forEach((help) => {
            help.hidden = help.dataset.pwaHelp !== (iosDevice ? 'ios' : 'other');
        });
        iosDialog.hidden = false;
        document.body.style.overflow = 'hidden';
        iosDialogClose.focus();
    };

    installAction.addEventListener('click', startInstall);
    installTriggers.forEach((trigger) => trigger.addEventListener('click', startInstall));

    iosDialogClose.addEventListener('click', hideIosDialog);
    iosDialog.addEventListener('click', (event) => {
        if (event.target === iosDialog) hideIosDialog();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !iosDialog.hidden) hideIosDialog();
    });

    window.addEventListener('appinstalled', () => {
        deferredInstallPrompt = null;
        hideInstallButton();
        iosDialog.hidden = true;
        window.prokejemUsage?.track('pwa_install');
    });
})();
</script>
