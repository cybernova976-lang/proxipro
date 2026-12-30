<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn () => \Illuminate\Support\Facades\DB::table('tool_download_limits')
    ->where('expires_at', '<=', now())->delete())->dailyAt('03:35')->name('tools:expire-download-limits');

Artisan::command('security:refresh-robots', function () {
    $failed = 0;
    foreach (array_keys(\App\Support\RobotOrigins::SOURCES) as $provider) {
        try {
            $count = \App\Support\RobotOrigins::refresh($provider);
            $this->info("$provider · $count");
        } catch (\Throwable) {
            $this->warn("$provider · actualisation indisponible");
            $failed++;
        }
    }

    return $failed > 0 ? 1 : 0;
})->purpose('Actualiser les listes officielles des robots');
Schedule::command('security:refresh-robots')->twiceDaily(2, 14)->withoutOverlapping(10)->runInBackground();

Artisan::command('security:archive-robots', function () {
    $hours = \App\Support\RobotHistory::archive(now('UTC'));
    $this->info("$hours heures complètes consolidées.");
})->purpose('Conserver 90 jours de compteurs anonymes de robots');
Schedule::command('security:archive-robots')->everyFiveMinutes()->withoutOverlapping(5);

Artisan::command('security:check-site', function () {
    if (! app()->isProduction() || ! \App\Support\SiteCheck::run()) {
        $this->error('Contrôle interne non confirmé.');

        return 1;
    }
    $this->info('Page de connexion disponible. Contrôle interne confirmé.');
})->purpose('Contrôler la page publique après une mise en ligne');
Schedule::command('security:check-site')->everyMinute()->when(fn () => \App\Support\SiteCheck::due())
    ->runInBackground();

Artisan::command('security:collect-incidents', function () {
    \App\Services\TrafficIncidentJournal::collect();
})->purpose('Consolider les incidents et le bilan glissant des sept derniers jours');
Schedule::command('security:collect-incidents')->everyMinute()->withoutOverlapping(5)->runInBackground();

Artisan::command('security:sync-cloudflare {--refresh-day : Relire les dernières 24 heures pour compléter les relevés}', function (\App\Services\CloudflareIncidentJournal $journal) {
    $result = $journal->sync((bool) $this->option('refresh-day'));
    $this->line('Cloudflare · '.$result);

    return in_array($result, ['ok', 'partial', 'unconfigured'], true) ? 0 : 1;
})->purpose('Collecter les événements de sécurité Cloudflare et purger les relevés de plus de sept jours');
Schedule::command('security:sync-cloudflare')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();

Artisan::command('security:deliver-alerts', function () {
    \App\Services\SecurityAlertDelivery::run();
})->purpose('Détecter et transmettre les alertes de sécurité au compte principal');
Schedule::command('security:deliver-alerts')->everyMinute()->withoutOverlapping(5)->runInBackground();

Artisan::command('security:deliver-push', function () {
    $actor = \App\Models\User::where('email', config('admin.principal_admin.email'))->first();
    if (\App\Services\SecurityAlertContacts::eligible($actor)) {
        \App\Services\SecurityPush::drain($actor);
    }
})->purpose('Transmettre les notifications de sécurité aux appareils autorisés');
Schedule::command('security:deliver-push')->everyMinute()->withoutOverlapping(5)->runInBackground();

Artisan::command('security:simulate-login-alert {--confirm : Autoriser un e-mail et un SMS réels au compte principal}', function () {
    if (! $this->option('confirm')) {
        $this->error('Ajoutez --confirm pour autoriser un e-mail et un SMS de test sur les crédits existants.');

        return 1;
    }
    try {
        \App\Services\SecurityAlertSimulation::request();
    } catch (\DomainException $e) {
        $this->error($e->getMessage());

        return 1;
    }
    $this->info('Test enregistré. Le planificateur contrôlera quatre refus simulés, puis un cinquième au passage suivant.');
})->purpose('Tester les alertes hors connexion sur un compte fictif isolé');

Artisan::command('einvoices:deliver-alerts', function () {
    \App\Services\EInvoicing\InvoiceAlerts::drain();
})->purpose('Envoyer les alertes et rappels de validation en attente');
Schedule::command('einvoices:deliver-alerts')->everyMinute()->withoutOverlapping(10)->runInBackground();

Artisan::command('documents:preserve {--limit=20}', function () {
    $result = \App\Services\ProfessionalArchive::catchUp(max(1, min(100, (int) $this->option('limit'))));
    $this->line("Copies créées {$result['copied']} · Échecs {$result['failed']}");

    return $result['failed'] > 0 ? 1 : 0;
})->purpose('Conserver les PDF professionnels émis qui n’ont pas encore de copie privée');

Schedule::command('documents:preserve')->hourlyAt(12)->withoutOverlapping(45)->runInBackground();

Artisan::command('documents:check', function () {
    $result = \App\Services\ProfessionalArchive::check();
    $this->line(json_encode($result, JSON_THROW_ON_ERROR));

    return ($result['failed'] || $result['missing']) ? 1 : 0;
})->purpose('Contrôler la lisibilité et les empreintes des copies et des originaux hors essais');

Schedule::command('documents:check')->dailyAt('03:45')->timezone('Europe/Paris')->withoutOverlapping(300)->runInBackground();

Schedule::command('documents:restore-check')->dailyAt('05:30')->timezone('Europe/Paris')
    ->when(fn () => config('document_backup.enabled') === true)
    ->withoutOverlapping(360)->runInBackground();

Schedule::command('documents:backup')->dailyAt('04:30')->timezone('Europe/Paris')
    ->when(fn () => config('document_backup.enabled') === true)
    ->withoutOverlapping(360)->runInBackground();

// Premier passage à 06 h 20 à Mayotte. Rattrapage après redémarrage et reprise des sources indisponibles.
Schedule::command('regulations:check --due')->hourlyAt(20)->timezone('Indian/Mayotte')
    ->between('06:00', '23:59')->withoutOverlapping(15)->runInBackground();

if (array_filter(config('einvoicing.partner.pilot_ids', [])) || \App\Services\EInvoicing\PartnerAccess::configured()) {
    Schedule::command('einvoices:monitor-pilot')->everyFiveMinutes()->withoutOverlapping(10);
}

Artisan::command('einvoices:scheduled-reports', function () {
    $failures = \App\Services\EInvoicing\ReportSchedule::run(app(\App\Services\EInvoicing\PartnerReporting::class));
    $this->info("Déclarations mises en pause pour contrôle : $failures.");

    return $failures ? 1 : 0;
})->purpose('Traiter les déclarations individuellement autorisées');

if (config('einvoicing.partner.auto_sync') === true) {
    if (config('einvoicing.controlled') && config('einvoicing.partner.report')) {
        Schedule::command('einvoices:scheduled-reports')->everyFiveMinutes()->withoutOverlapping(30)->runInBackground();
    }
    Schedule::command('einvoices:sync-partners')->everyFiveMinutes()->withoutOverlapping(30)->runInBackground();
}

if (config('einvoicing.auto_sync') === true) {
    Schedule::command('einvoices:sync-sandbox')->dailyAt('06:20')->timezone('Indian/Mayotte')->withoutOverlapping();
}

Schedule::call(fn () => \App\Models\PdfFormDraft::pruneExpired())
    ->name('pdf-form-drafts:prune')->hourly()->withoutOverlapping();

Schedule::call(fn () => \App\Models\ToolDocument::whereNull('paid_at')
    ->whereNull('user_id')
    ->where('updated_at', '<', now()->subDays(\App\Models\ToolDocument::DAYS))->delete())
    ->name('tool-documents:prune')->hourly()->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(fn () => DB::table('account_security_events')->where('occurred_at', '<', now('UTC')->subHours(48))->delete())
    ->name('account-security:prune')->hourly()->withoutOverlapping();

Schedule::call(fn () => \App\Services\MemberSignals::prune())
    ->name('member-signals:prune')->hourly()->withoutOverlapping();

// Ces signaux éphémères ne constituent pas un historique de connexions.
Schedule::call(fn () => DB::table('session_user_activity')->where('last_interaction_at', '<', now()->subDays(3)->timestamp)->delete())
    ->name('session-activity:prune')->daily()->withoutOverlapping();

// Keep sequence numbers for late signals, never retain a browsing log.
Schedule::call(fn () => DB::table('user_presence_leases')->where('expires_at', '<=', now()->subSeconds(5))
    ->whereNotNull('online_since')->update(['page_key' => null, 'page_state' => null, 'activated_ms' => null, 'online_since' => null]))
    ->name('presence:clear-expired-pages')->everyMinute()->withoutOverlapping();

Schedule::call(fn () => DB::table('user_presence_leases')->where('expires_at', '<', now()->subDay())->delete())
    ->name('presence:prune')->hourly()->withoutOverlapping();

Schedule::call(fn () => DB::table('guest_presence_leases')->where('expires_ms', '<=', now()->getTimestampMs())->delete())
    ->name('guest-presence:prune')->everyMinute()->withoutOverlapping();

Artisan::command('mail:test {to?}', function () {
    $to = $this->argument('to') ?: config('mail.from.address');

    Mail::raw('Email de test depuis Prokejem.', function ($message) use ($to) {
        $message->to($to)->subject('Email de test Prokejem');
    });

    $this->info("Mail sent to {$to}");
})->purpose('Send a test email via SMTP');

// ─── Nettoyage automatique des utilisateurs soft-deleted ───
// Exécuté tous les jours à 3h du matin
// Désactivé par défaut (config marketplace.purge_deleted_accounts) : la purge
// est définitive, sans délai de grâce, et emporte les commandes du compte.
Schedule::command('cleanup:orphaned-data --force')
    ->when(fn () => (bool) config('marketplace.purge_deleted_accounts'))
    ->daily()
    ->at('03:00')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/cleanup.log'))
    ->onSuccess(function () {
        \Log::info('Nettoyage automatique des utilisateurs supprimés terminé avec succès.');
    })
    ->onFailure(function () {
        \Log::error('Échec du nettoyage automatique des utilisateurs supprimés.');
    });

// ─── Nettoyage des boosts/urgents expirés ───
// Exécuté toutes les heures pour désactiver les boosts/urgents expirés
Schedule::command('boosts:cleanup')
    ->hourly()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/boosts-cleanup.log'));

// ─── Remontée automatique des offres ───
// Toutes les heures : remontées achetées arrivées à échéance et remontée
// hebdomadaire incluse dans l'abonnement Premium. Sans effet tant que les
// nouvelles règles de mise en avant ne sont pas en vigueur.
Schedule::command('ads:bump')
    ->hourly()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/ads-bump.log'));

// ─── Alertes d'expiration boost/urgent ───
// Exécuté toutes les 6 heures pour notifier les utilisateurs dont les boosts/urgents expirent bientôt
Schedule::command('boosts:send-expiring-alerts')
    ->everySixHours()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/boosts-alerts.log'));

// Les abonnements récurrents sont synchronisés par webhook Stripe. Ce nettoyage
// concerne les accès sans abonnement Stripe : accès manuels accordés par un
// administrateur et accès à paiement unique, qui s'arrêtent seuls à leur date de fin.
Schedule::command('subscriptions:expire-pro')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/pro-subscriptions-cleanup.log'));

// Accès Premium à paiement unique : rien ne se renouvelle, le membre est prévenu
// quelques jours avant la fin, une seule fois par accès. Jamais la nuit.
Schedule::command('subscriptions:remind-one-time-ending')
    ->hourly()
    ->timezone('Indian/Mayotte')
    ->between('8:00', '20:00')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/pro-subscriptions-one-time-reminders.log'));

// Paiements d'abonnement refusés : rappels pendant le délai de régularisation,
// puis résiliation et retour au compte gratuit quand le délai est écoulé.
Schedule::command('subscriptions:enforce-payment-grace')
    ->hourly()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/pro-subscriptions-payment-grace.log'));

// Retire chaque nuit les annonces arrivées au terme de leur durée de publication.
Schedule::command('ads:expire')
    ->dailyAt('00:15')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/ads-expire.log'));

// Les compteurs d'audience sont uniquement agrégés et conservés au maximum 25 mois.
Schedule::command('usage:prune --months=25')
    ->dailyAt('02:30')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/usage-prune.log'));

// Les vues de profil detaillees sont conservees 13 mois : de quoi comparer un
// mois a celui de l'annee precedente, sans garder d'historique inutile.
Schedule::command('profile-views:prune --months=13')
    ->dailyAt('02:45')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/profile-views-prune.log'));

// Envoie uniquement les rappels volontairement programmés par les clients.
// Cette tâche ne republie jamais une annonce et ne déclenche aucun paiement.
Schedule::command('service-reminders:send')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/service-reminders.log'));

// Un seul rappel par brouillon de demande, envoyé automatiquement à un compte
// vérifié qui l'accepte. Jamais la nuit : entre 8 h et 20 h, heure de Mayotte
// (6 h–18 h à Paris en hiver, 9 h–21 h à La Réunion).
Schedule::command('demand-drafts:send-reminders')
    ->everyFifteenMinutes()
    ->timezone('Indian/Mayotte')
    ->between('8:00', '20:00')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/demand-draft-reminders.log'));

// Rapport d'activité du mois écoulé pour les abonnés Premium. La commande passe
// chaque matin mais n'envoie qu'une fois par mois et par abonné : un passage
// manqué (redémarrage) est rattrapé le lendemain, et un nouvel abonné reçoit
// son rapport dès le matin suivant sa souscription.
Schedule::command('pro:send-activity-reports')
    ->timezone('Indian/Mayotte')
    ->dailyAt('08:30')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/pro-activity-reports.log'));

// Rappelle au client de confirmer la fin d'une prestation payée : sans cela le
// prestataire n'est pas versé. La tâche ne verse rien elle-même. Jamais la nuit.
Schedule::command('service-orders:remind-release')
    ->hourly()
    ->timezone('Indian/Mayotte')
    ->between('8:00', '20:00')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/release-reminders.log'));

// Relance unique des devis Premium restés sans réponse depuis 7 jours, à la
// demande du prestataire. Elle écrit à ses clients : jamais la nuit.
Schedule::command('pro-quotes:send-reminders')
    ->hourly()
    ->timezone('Indian/Mayotte')
    ->between('8:00', '20:00')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/pro-quote-reminders.log'));

// Rappels fournisseurs privés dans la cloche du professionnel.
Schedule::call(fn () => app(\App\Services\PurchaseAlerts::class)->run())
    ->name('pro-purchases:alerts')->hourly()->timezone('Europe/Paris')->between('08:00', '19:00')->withoutOverlapping(30);

// Factures échues et relances des clients ayant une facture impayée.
Schedule::command('pro-invoices:follow-up')
    ->hourly()
    ->timezone('Indian/Mayotte')
    ->between('8:00', '20:00')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/pro-invoice-follow-up.log'));
