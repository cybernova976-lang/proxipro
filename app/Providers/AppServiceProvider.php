<?php

namespace App\Providers;

use App\Models\Setting;
use App\Services\UsageAnalytics;
use App\Support\AccountSecurityActivity;
use App\Support\PlatformFeatures;
use Carbon\Carbon;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoApiTransport;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Mémoire des réglages (App\Models\Setting::get) : remise à zéro par Laravel
        // à chaque requête et à chaque tâche de file d'attente.
        $this->app->scoped('settings.memo', fn () => new \ArrayObject());

        $this->app->afterResolving('mail.manager', function ($manager) {
            $manager->extend('brevo', function (array $config = []) {
                return new BrevoApiTransport($config['key'] ?? '');
            });
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Ces paramètres d'adresse désignent un enregistrement par son numéro. Sans cette
        // règle, /ads/mine interrogeait PostgreSQL avec « mine » et répondait par une
        // erreur 500 au lieu de « Page introuvable » (constaté le 24/11/2026).
        \Illuminate\Support\Facades\Route::patterns(array_fill_keys([
            'ad', 'serviceOrder', 'proSubscription', 'managedEmail', 'user', 'proposal', 'serviceReminder',
            'professionalRealization', 'blockedEmail', 'stripeWebhookEvent', 'comment', 'transaction', 'savedSearch',
        ], '[0-9]+'));

        // Cloche de l'en-tête : une notification d'une catégorie que le membre a coupée
        // n'y entre pas (App\Support\BellNotifications). Les autres canaux ne changent pas.
        Event::listen(\Illuminate\Notifications\Events\NotificationSending::class, function ($event) {
            if ($event->channel === 'database' && ! \App\Support\BellNotifications::allows($event->notifiable, $event->notification)) {
                return false;
            }

            return null;
        });

        // Sessions en base : un signal d'arrière-plan qui n'a rien changé ne
        // réécrit pas la session (sinon il efface ce qu'une action vient d'y écrire).
        \Illuminate\Support\Facades\Session::extend('database', fn ($app) => new \App\Session\SignalAwareDatabaseSessionHandler(
            $app['db']->connection($app['config']->get('session.connection')),
            $app['config']->get('session.table'),
            $app['config']->get('session.lifetime'),
            $app,
        ));

        foreach (['password-email' => 3, 'password-update' => 5] as $name => $attempts) {
            \Illuminate\Support\Facades\RateLimiter::for($name, function (\Illuminate\Http\Request $request) use ($name, $attempts) {
                return \Illuminate\Cache\RateLimiting\Limit::perMinute($attempts)
                    ->by($name.'|'.$request->ip())
                    ->response(function (\Illuminate\Http\Request $request, array $headers) use ($name) {
                        AccountSecurityActivity::recordStoppedRequest($request, 'limited');
                        $seconds = max(1, (int) ($headers['Retry-After'] ?? 60));
                        $message = "Trop de tentatives. Veuillez patienter {$seconds} secondes avant de réessayer.";
                        if ($request->expectsJson()) {
                            return response()->json(['message' => $message], 429, $headers);
                        }
                        // Page du code reçu par SMS : on y reste, le message s'affiche sous le code.
                        if ($request->routeIs('password.sms.*')) {
                            return redirect()->route('password.sms.show')
                                ->withErrors(['code' => $message])->withHeaders($headers);
                        }
                        $url = $name === 'password-email'
                            ? route('password.request')
                            : route('password.reset', ['token' => (string) $request->input('token'), 'email' => $request->input('email')]);
                        return redirect()->to($url)->withInput($request->only('email'))
                            ->withErrors(['email' => $message])->withHeaders($headers);
                    });
            });
        }

        Event::listen(\Illuminate\Foundation\Http\Events\RequestHandled::class, function ($event) {
            $error = $event->response->exception ?? null;
            // Manually raised errors for rejected credentials are already journaled.
            if ($error instanceof \Illuminate\Validation\ValidationException && $error->validator->failed()) {
                AccountSecurityActivity::recordStoppedRequest($event->request, 'incomplete');
            }
        });
        Event::listen(\Illuminate\Auth\Events\Login::class, function ($event) {
            if ($event->guard === 'web' && request()->hasSession()) {
                $admin = $event->user->isAdmin();
                // A failed audience cleanup must never block authentication.
                rescue(fn () => \App\Services\GuestPresence::forget(request()));
                UsageAnalytics::resolveGuestCounts(request(), $admin);
                if ($admin) {
                    UsageAnalytics::pauseGuestMeasurement(request());
                }
            }
        });
        Event::listen([\Illuminate\Auth\Events\Logout::class, \Illuminate\Auth\Events\CurrentDeviceLogout::class], function ($event) {
            if ($event->user && request()->routeIs('logout')) {
                AccountSecurityActivity::record('logout', 'session', 'success', $event->user->id);
            }
            if ($event->user && request()->hasSession()) {
                if ($event->user->isAdmin()) {
                    UsageAnalytics::pauseGuestMeasurement(request());
                }
                app(\App\Services\UserPresence::class)->forgetSession($event->user->id, request()->session()->getId());
            }
        });
        $this->applyDynamicMailSettings();
        Event::listen(\Illuminate\Mail\Events\MessageSending::class, [\App\Support\TransactionalEmail::class, 'prepare']);
        // Résolution au moment du rendu : les commandes Artisan et les migrations
        // ne doivent pas dépendre de la disponibilité de la table settings.
        View::composer('*', function ($view) {
            $view->with('proSubscriptionsEnabled', PlatformFeatures::proSubscriptionsEnabled());
        });

        $publicUrl = $this->resolvePublicUrl();

        // Force HTTPS in production (Railway reverse proxy)
        if (app()->environment('production') && $publicUrl !== null) {
            URL::forceRootUrl($publicUrl);
            URL::forceScheme('https');
        }

        ResetPassword::toMailUsing(function ($notifiable, string $token) {
            $url = $this->makeAbsoluteRoute('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ]);

            $supportEmail = config('mail.reply_to.address')
                ?: config('mail.admin_email')
                ?: config('mail.from.address');

            return (new MailMessage)
                ->subject('Réinitialisation de votre mot de passe Prokejem')
                ->view('emails.auth.reset-password', [
                    'resetUrl' => $url,
                    'userName' => $notifiable->name ?? null,
                    'supportEmail' => $supportEmail,
                    'appName' => config('app.name', 'Prokejem'),
                ]);
        });

        VerifyEmail::toMailUsing(function ($notifiable, string $url) {
            $supportEmail = config('mail.reply_to.address')
                ?: config('mail.admin_email')
                ?: config('mail.from.address');

            return (new MailMessage)
                ->subject('Vérification de votre adresse e-mail Prokejem')
                ->view('emails.auth.verify-email', [
                    'verificationUrl' => $url,
                    'userName' => $notifiable->name ?? null,
                    'supportEmail' => $supportEmail,
                    'appName' => config('app.name', 'Prokejem'),
                ]);
        });

        // Configurer Carbon en français pour les dates
        Carbon::setLocale('fr');
        setlocale(LC_TIME, 'fr_FR.UTF-8', 'fra_fra', 'fra');

        // storage_url() helper — autoloaded via composer.json "files" (app/helpers.php).
        // Generates public URLs for files stored on Cloudflare R2 (S3) or local disk.
        // Uses FILESYSTEM_DISK to select the correct URL strategy:
        //   - 's3'    → AWS_URL + file path (Cloudflare R2 public bucket URL)
        //   - 'public' → asset('storage/' . path) (local symlinked storage)

        // Enregistrer les fonctions mathématiques manquantes pour SQLite (Haversine).
        // Check the configured driver first (no live connection needed) to avoid
        // attempting a DB connection during build-time commands like config:cache.
        if (config('database.default') === 'sqlite') {
            try {
                $pdo = DB::connection()->getPdo();
                $pdo->sqliteCreateFunction('acos', 'acos', 1);
                $pdo->sqliteCreateFunction('cos', 'cos', 1);
                $pdo->sqliteCreateFunction('sin', 'sin', 1);
                $pdo->sqliteCreateFunction('radians', 'deg2rad', 1);
            } catch (\Exception $e) {
                // Silently ignore if the database is not available (e.g. during build).
            }
        }
    }

    protected function applyDynamicMailSettings(): void
    {
        $mailDriver = Setting::get('mail_driver', config('mail.default'));
        $fromAddress = Setting::get('mail_from_address', config('mail.from.address'));
        $fromName = $this->normalizeBrandName(
            Setting::get('mail_from_name', config('mail.from.name')),
            config('mail.from.name')
        );
        $adminEmail = Setting::get(
            'mail_admin_address',
            Setting::get('contact_email', config('mail.admin_email'))
        );
        $replyToAddress = Setting::get('mail_reply_to_address', config('mail.reply_to.address')) ?: $adminEmail;
        $replyToName = $this->normalizeBrandName(
            Setting::get('mail_reply_to_name', config('mail.reply_to.name')),
            $fromName
        );

        config([
            'mail.default' => $mailDriver,
            'mail.from.address' => $fromAddress,
            'mail.from.name' => $fromName,
            'mail.reply_to.address' => $replyToAddress,
            'mail.reply_to.name' => $replyToName,
            'mail.admin_email' => $adminEmail,
        ]);
    }

    protected function normalizeBrandName(mixed $value, mixed $fallback): string
    {
        $value = trim((string) $value);
        $previousBrandName = 'luna'.'mars';

        if ($value === '' || strtolower($value) === $previousBrandName) {
            return trim((string) $fallback) ?: 'Prokejem';
        }

        return $value;
    }

    protected function makeAbsoluteRoute(string $name, array $parameters = []): string
    {
        $path = route($name, $parameters, false);
        $publicUrl = $this->resolvePublicUrl();

        if ($publicUrl !== null) {
            return $publicUrl.$path;
        }

        return url($path);
    }

    protected function resolvePublicUrl(): ?string
    {
        // APP_URL is the canonical public address. It must take precedence over
        // the request host so links cannot fall back to Railway's technical URL.
        $candidates = [config('app.url')];

        if ($this->app->bound('request')) {
            $candidates[] = request()->getSchemeAndHttpHost();
        }

        $railwayPublicDomain = env('RAILWAY_PUBLIC_DOMAIN');
        if (is_string($railwayPublicDomain) && trim($railwayPublicDomain) !== '') {
            $candidates[] = 'https://'.ltrim(trim($railwayPublicDomain), '/');
        }

        foreach ($candidates as $candidate) {
            $normalized = $this->normalizePublicUrl($candidate);

            if ($normalized !== null) {
                return $normalized;
            }
        }

        return null;
    }

    protected function normalizePublicUrl(mixed $candidate): ?string
    {
        if (! is_string($candidate)) {
            return null;
        }

        $candidate = trim($candidate);
        if ($candidate === '') {
            return null;
        }

        if (! Str::startsWith($candidate, ['http://', 'https://'])) {
            $candidate = 'https://'.ltrim($candidate, '/');
        }

        if (filter_var($candidate, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $host = (string) parse_url($candidate, PHP_URL_HOST);
        if ($host === '') {
            return null;
        }

        $isIpAddress = filter_var($host, FILTER_VALIDATE_IP) !== false;
        $isLocalhost = $host === 'localhost';
        $looksLikeHash = preg_match('/^[a-f0-9]{32,}$/i', $host) === 1;

        if ($looksLikeHash || (! $isIpAddress && ! $isLocalhost && ! str_contains($host, '.'))) {
            return null;
        }

        $scheme = (string) (parse_url($candidate, PHP_URL_SCHEME) ?: 'https');
        $port = parse_url($candidate, PHP_URL_PORT);
        $path = trim((string) parse_url($candidate, PHP_URL_PATH));

        $normalized = $scheme.'://'.$host;
        if ($port !== false && $port !== null) {
            $normalized .= ':'.$port;
        }

        if ($path !== '' && $path !== '/') {
            $normalized .= '/'.trim($path, '/');
        }

        return rtrim($normalized, '/');
    }
}
