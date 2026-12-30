<?php

use App\Http\Controllers\AdController;
use App\Http\Controllers\Admin\AdminServiceOrderController;
use App\Http\Controllers\Admin\BlockedEmailController;
use App\Http\Controllers\Admin\OperationsQueueController;
use App\Http\Controllers\Admin\PaymentReconciliationController;
use App\Http\Controllers\Admin\UsageDashboardController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\BoostController;
use App\Http\Controllers\ClientActivityController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DemandTrackingController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\HomePageController;
use App\Http\Controllers\LostItemController;
use App\Http\Controllers\MarketplaceGuideController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PointController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PurchaseInvoiceController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\QuoteToolController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SavedAdController;
use App\Http\Controllers\SavedSearchController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\ServiceOrderController;
use App\Http\Controllers\ServiceProposalController;
use App\Http\Controllers\ServiceProviderController;
use App\Http\Controllers\ServiceReminderController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\StripeCheckoutController;
use App\Http\Controllers\ToolController;
use App\Http\Controllers\UsageAnalyticsController;
use App\Http\Controllers\VerificationController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

// Page d'accueil publique
Route::get('/', [HomePageController::class, 'index'])->name('homepage');
Route::get('/prestataires', [FeedController::class, 'publicDirectory'])->name('providers.index');
Route::view('/qui-sommes-nous', 'pages.about')->name('about');
Route::view('/presse', 'pages.press')->name('press');
Route::get('/offres-prestataires', [\App\Http\Controllers\PublicProviderOffersController::class, 'index'])->name('public.provider-offers');
Route::match(['get', 'post'], '/communications/offres/{user}', [\App\Http\Controllers\NewsletterPreferenceController::class, 'offers'])
    ->middleware(['signed', 'throttle:30,1,offers.unsubscribe:'])->name('offers.unsubscribe');
Route::get('/communications/newsletter/{user}', [\App\Http\Controllers\NewsletterPreferenceController::class, 'show'])
    ->middleware(['signed', 'throttle:30,1,newsletter.unsubscribe:'])->name('newsletter.unsubscribe');
Route::post('/communications/newsletter/{user}', [\App\Http\Controllers\NewsletterPreferenceController::class, 'unsubscribe'])
    ->middleware(['signed', 'throttle:30,1,newsletter.unsubscribe.store:'])->name('newsletter.unsubscribe.store');
Route::get('/communications/rappels-brouillon/{user}', [\App\Http\Controllers\NewsletterPreferenceController::class, 'showDraftReminders'])
    ->middleware(['signed', 'throttle:30,1,draft-reminders.unsubscribe:'])->name('draft-reminders.unsubscribe');
Route::post('/communications/rappels-brouillon/{user}', [\App\Http\Controllers\NewsletterPreferenceController::class, 'unsubscribeDraftReminders'])
    ->middleware(['signed', 'throttle:30,1,draft-reminders.unsubscribe.store:'])->name('draft-reminders.unsubscribe.store');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
Route::get('/conseils', [MarketplaceGuideController::class, 'index'])->name('guides.index');
Route::get('/conseils/{slug}', [MarketplaceGuideController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')
    ->name('guides.show');

// Pages publiques « Services » : catégorie, métier, puis métier + ville.
// Une page métier + ville n'existe que si un prestataire ou une offre y figure.
// Pages d'arrivée des campagnes de publicité (particuliers, puis prestataires).
Route::get('/alternative', [\App\Http\Controllers\AlternativeLandingController::class, 'client'])->name('landing.alternative');
Route::get('/alternative/prestataires', [\App\Http\Controllers\AlternativeLandingController::class, 'provider'])->name('landing.alternative.providers');

Route::get('/services', [\App\Http\Controllers\ServicePageController::class, 'index'])->name('services.index');
Route::get('/services/{category}', [\App\Http\Controllers\ServicePageController::class, 'category'])
    ->where('category', '[a-z0-9-]+')
    ->name('services.category');
Route::get('/services/{category}/{trade}', [\App\Http\Controllers\ServicePageController::class, 'trade'])
    ->where(['category' => '[a-z0-9-]+', 'trade' => '[a-z0-9-]+'])
    ->name('services.trade');
Route::get('/services/{category}/{trade}/{city}', [\App\Http\Controllers\ServicePageController::class, 'trade'])
    ->where(['category' => '[a-z0-9-]+', 'trade' => '[a-z0-9-]+', 'city' => '[a-z0-9-]+'])
    ->name('services.city');

Route::post('/presence/visiteur', \App\Http\Controllers\GuestPresenceController::class)
    ->middleware([\App\Http\Middleware\BackgroundSignal::class, 'throttle:120,1,guest.presence:'])
    ->name('guest-presence.store');

Route::post('/usage/outils', \App\Http\Controllers\ToolUsageController::class)
    ->middleware([\App\Http\Middleware\BackgroundSignal::class, 'throttle:120,1,tool-usage:'])
    ->name('tool-usage.store');

Route::post('/usage/events', UsageAnalyticsController::class)
    ->middleware([\App\Http\Middleware\BackgroundSignal::class, 'throttle:120,1,usage.store:'])
    ->name('usage.store');

if (app()->environment('local')) {
    // Routes de test visibles uniquement en développement local.
    Route::get('/test-card', function () {
        return view('feed.test-card');
    })->name('test-card');

    Route::get('/test-provider', function () {
        return view('test-provider-button');
    })->middleware('auth')->name('test-provider');

    Route::get('/test-mail', function () {
        $to = request('to', config('mail.from.address'));

        Mail::raw('Email de test depuis Prokejem.', function ($message) use ($to) {
            $message->to($to)->subject('Email de test Prokejem');
        });

        return "Mail sent to {$to}";
    })->middleware('throttle:5,1,test-mail:')->name('test-mail');
}

// Authentication Routes...
Route::get('/activation/verification/{reservation}', [App\Http\Controllers\Auth\PublisherActivationController::class, 'show'])
    ->whereUuid('reservation')->name('auth.pilot.show');
Route::post('/activation/verification/{reservation}', [App\Http\Controllers\Auth\PublisherActivationController::class, 'activate'])
    ->whereUuid('reservation')->middleware('throttle:6,10,pilot-activation:')->name('auth.pilot.activate');
Route::get('/activation/espace-professionnel', [App\Http\Controllers\Auth\PublisherActivationController::class, 'show'])
    ->name('auth.publisher.show');
Route::post('/activation/espace-professionnel', [App\Http\Controllers\Auth\PublisherActivationController::class, 'activate'])
    ->middleware('throttle:6,10,publisher-activation:')->name('auth.publisher.activate');
Route::get('login', function () {
    \App\Support\DemandPublicationContinuation::remember(request());
    if (Auth::check()) {
        return redirect()->to(\App\Support\DemandPublicationContinuation::destination(request()));
    }

    return view('auth.login');
})->name('login');
Route::post('login', [App\Http\Controllers\Auth\LoginController::class, 'login'])->name('login.attempt');
Route::post('logout', [App\Http\Controllers\Auth\LoginController::class, 'logout'])->name('logout');

Route::controller(\App\Http\Controllers\PrincipalSecurityController::class)->prefix('securite')->name('principal.')->group(function () {
    Route::post('/cle/options', [\App\Http\Controllers\PrincipalPasskeyController::class, 'options'])->middleware('throttle:10,1,principal-key-start:')->name('key.options');
    Route::post('/cle/verification', [\App\Http\Controllers\PrincipalPasskeyController::class, 'verify'])->middleware('throttle:10,1,principal-key-end:')->name('key.verify');
    Route::get('/verification', 'challenge')->name('challenge');
    Route::post('/verification', 'verify')->middleware('throttle:15,1,principal-check:')->name('verify');
    Route::get('/proteger/{notice}', 'report')->whereUuid('notice')->middleware('signed:relative')->name('report');
    Route::post('/proteger/{notice}', 'block')->whereUuid('notice')->middleware(['signed:relative', 'throttle:6,1,principal-block:'])->name('block');
    Route::get('/appareils', 'devices')->middleware('auth')->name('devices');
    Route::post('/appareils', 'manage')->middleware(['auth', 'throttle:15,1,principal-device:'])->name('manage');
});
Route::match(['get', 'post'], '/auth/session-activity', \App\Http\Controllers\SessionActivityController::class)
    ->middleware([\App\Http\Middleware\BackgroundSignal::class, 'auth', 'throttle:30,1,auth.session-activity:'])->name('auth.session-activity');

// Registration Routes...
Route::get('register', function () {
    \App\Support\DemandPublicationContinuation::remember(request());
    if (Auth::check()) {
        return redirect()->to(\App\Support\DemandPublicationContinuation::destination(request()));
    }

    return view('auth.register');
})->name('register');
Route::post('register', [App\Http\Controllers\Auth\RegisterController::class, 'register'])
    ->middleware('throttle:5,1,register:');  // Max 5 attempts/minute

// Password Reset Routes...
Route::get('password/reset', [App\Http\Controllers\Auth\ForgotPasswordController::class, 'showLinkRequestForm'])->name('password.request');
Route::post('password/email', [App\Http\Controllers\Auth\ForgotPasswordController::class, 'sendResetLinkEmail'])
    ->middleware('throttle:password-email')
    ->name('password.email');
// Mot de passe oublié « par SMS » : saisie du code reçu, puis nouveau code au plus une fois par minute.
Route::get('password/sms', [App\Http\Controllers\Auth\PasswordSmsController::class, 'show'])->name('password.sms.show');
Route::post('password/sms', [App\Http\Controllers\Auth\PasswordSmsController::class, 'verify'])
    ->middleware('throttle:password-update')
    ->name('password.sms.verify');
Route::post('password/sms/nouveau-code', [App\Http\Controllers\Auth\PasswordSmsController::class, 'resend'])
    ->middleware('throttle:password-email')
    ->name('password.sms.resend');
Route::get('password/reset/{token}', [App\Http\Controllers\Auth\ResetPasswordController::class, 'showResetForm'])->name('password.reset');
Route::post('password/reset', [App\Http\Controllers\Auth\ResetPasswordController::class, 'reset'])
    ->middleware('throttle:password-update')
    ->name('password.update');

// Password Confirmation Routes
Route::get('password/confirm', [App\Http\Controllers\Auth\ConfirmPasswordController::class, 'showConfirmForm'])->name('password.confirm');
Route::post('password/confirm', [App\Http\Controllers\Auth\ConfirmPasswordController::class, 'confirm']);

// Renouvelle le jeton d'un formulaire resté ouvert ou restauré par le navigateur mobile.
Route::get('/auth/csrf-token', function () {
    return response()
        ->json(['token' => csrf_token()])
        ->header('Cache-Control', 'no-store, private');
})->middleware('throttle:30,1,auth.csrf.refresh:')->name('auth.csrf.refresh');

// Connexion sociale : Google uniquement (la connexion Facebook a été retirée)
Route::get('/auth/{provider}', [App\Http\Controllers\Auth\SocialAuthController::class, 'redirect'])
    ->whereIn('provider', ['google'])
    ->name('social.redirect');
Route::get('/auth/{provider}/callback', [App\Http\Controllers\Auth\SocialAuthController::class, 'callback'])
    ->whereIn('provider', ['google'])
    ->name('social.callback');

// Email Verification Code Routes (code-based, before login)
Route::get('/email/verify-code', [App\Http\Controllers\Auth\EmailVerificationCodeController::class, 'show'])
    ->name('verification.code.show');
Route::post('/email/verify-code', [App\Http\Controllers\Auth\EmailVerificationCodeController::class, 'verify'])
    ->middleware('throttle:5,1,verification.code.verify:')
    ->name('verification.code.verify');
Route::post('/email/resend-code', [App\Http\Controllers\Auth\EmailVerificationCodeController::class, 'resend'])
    ->middleware('throttle:3,1,verification.code.resend:')
    ->name('verification.code.resend');
Route::post('/email/update-address', [App\Http\Controllers\Auth\EmailVerificationCodeController::class, 'updateEmail'])
    ->middleware('throttle:3,1,verification.code.email.update:')
    ->name('verification.code.email.update');

// Email Verification Routes (legacy link-based)
Route::middleware('auth')->group(function () {
    Route::get('/email/verify', function () {
        return view('auth.verify');
    })->name('verification.notice');

    Route::get('/email/verify/{id}/{hash}', [App\Http\Controllers\Auth\VerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1,verification.verify:'])
        ->name('verification.verify');

    Route::post('/email/verification-notification', [App\Http\Controllers\Auth\VerificationController::class, 'resend'])
        ->middleware('throttle:3,1,verification.resend:')
        ->name('verification.resend');
});

// Routes pour les annonces
Route::middleware(['auth'])->group(function () {
    // Tableau de bord du particulier : demandes, messages, favoris, emploi, alertes, compte.
    Route::get('/tableau-de-bord', \App\Http\Controllers\ClientDashboardController::class)->name('client.dashboard');
    Route::get('/mes-demandes', DemandTrackingController::class)->name('demands.tracking');
    Route::get('/mes-demandes-et-missions', [ClientActivityController::class, 'index'])->name('client-activity.index');
    Route::get('/feed/client-activity', [ClientActivityController::class, 'refresh'])->name('client-activity.refresh');
    Route::get('/ads/my-ads', [AdController::class, 'myAds'])->name('ads.myads');
    Route::patch('/ads/{ad}/archive', [AdController::class, 'archive'])->name('ads.archive');
    Route::post('/ads/{ad}/republish', [AdController::class, 'republish'])->name('ads.republish');
    Route::post('/ads/store-from-popup', [AdController::class, 'storeFromPopup'])->middleware('throttle:10,60,ads.storefrompopup:')->name('ads.storeFromPopup');
    Route::post('/ads', [AdController::class, 'store'])->middleware('throttle:10,60,ads.store:')->name('ads.store');
    Route::resource('ads', AdController::class)->except(['index', 'show', 'store']);
    Route::delete('/ads/{ad}/photos/{index}', [AdController::class, 'deletePhoto'])->name('ads.photos.delete');
});
// Adresse française de la liste des annonces : on la garde lisible et partageable,
// en conservant les filtres de la requête.
Route::get('/annonces', fn (\Illuminate\Http\Request $request) => redirect()->to(
    route('ads.index').($request->getQueryString() ? '?'.$request->getQueryString() : ''), 301
))->name('ads.index.fr');
Route::resource('ads', AdController::class)->only(['index', 'show'])
    ->missing(function (\Illuminate\Http\Request $request) {
        // Les notifications et les messages gardent des liens vers des annonces
        // qui ont pu etre supprimees depuis. Un membre connecte est ramene au fil
        // avec une explication plutot que sur un 404 brut.
        if (\Illuminate\Support\Facades\Auth::check()) {
            return redirect()
                ->route('feed')
                ->with('info', 'Cette annonce n’existe plus.');
        }

        abort(404);
    });

Route::get('/home', [App\Http\Controllers\HomeController::class, 'index'])->name('home');
Route::get('/home/export-transactions-pdf', [App\Http\Controllers\HomeController::class, 'exportTransactionsPdf'])->middleware('auth')->name('home.export-transactions-pdf');

// Dashboard AJAX sections (SPA navigation)
Route::middleware(['auth'])->prefix('dashboard')->name('dashboard.')->group(function () {
    Route::get('/overview', [DashboardController::class, 'overview'])->name('overview');
    Route::get('/account', [DashboardController::class, 'account'])->name('account');
    Route::get('/profile', [DashboardController::class, 'profile'])->name('profile');
    Route::get('/profile-edit', [DashboardController::class, 'profileEdit'])->name('profile-edit');
    Route::get('/settings', [DashboardController::class, 'settings'])->name('settings');
    Route::get('/points', [DashboardController::class, 'points'])->name('points');
    Route::get('/my-ads', [DashboardController::class, 'myAds'])->name('my-ads');
    Route::get('/messages', [DashboardController::class, 'messages'])->name('messages');
    Route::get('/transactions', [DashboardController::class, 'transactions'])->name('transactions');
    Route::get('/create-ad', [DashboardController::class, 'createAd'])->name('create-ad');
});

// Factures d'achat (points & abonnements)
Route::get('/purchase/invoice', [PurchaseInvoiceController::class, 'download'])->middleware('auth')->name('purchase.invoice');

// Pages emploi publiques : elles renvoient vers la recherche France Travail
// du territoire. Hors du groupe « auth » pour être accessibles aux visiteurs.
Route::get('/emploi', [\App\Http\Controllers\EmploymentController::class, 'index'])->name('employment.index');
Route::get('/emploi/{territoire}', [\App\Http\Controllers\EmploymentController::class, 'show'])
    ->where('territoire', '[a-z0-9-]+')
    ->name('employment.territory');

// Routes pour le feed (page d'accueil après connexion)
Route::middleware(['auth', 'geo'])->group(function () {
    Route::get('/feed', [FeedController::class, 'index'])->name('feed');
    // La maquette a ete fusionnee dans la page d'accueil : ces deux adresses
    // ne servent plus qu'a ne pas casser les liens deja partages.
    Route::get('/nouveau-feed', fn () => redirect()->route('feed'))->name('feed.mockup');
    Route::get('/feed-maquette', fn () => redirect()->route('feed'))
        ->name('feed.mockup.legacy');

    // AJAX endpoints for category filtering
    Route::get('/feed/filter-ads', [FeedController::class, 'filterAds'])->name('feed.filter-ads');
    Route::get('/feed/subcategories', [FeedController::class, 'getSubcategories'])->name('feed.subcategories');
    Route::get('/feed/professionals', [FeedController::class, 'getProfessionalsByCategory'])->name('feed.professionals');

    // AJAX endpoint pour stocker la position du navigateur
    Route::post('/feed/store-browser-location', [FeedController::class, 'storeBrowserLocation'])->name('feed.store-browser-location');
    // AJAX endpoint pour mettre à jour le rayon
    Route::post('/feed/update-radius', [FeedController::class, 'updateRadius'])->name('feed.update-radius');
});

// Aperçu de développement sans session. Cette route n'existe jamais en production.
if (app()->environment('local')) {
    Route::get('/feed-maquette-apercu', [FeedController::class, 'previewMockup'])
        ->name('feed.mockup.preview');
}

// Routes pour les annonces sauvegardées
Route::middleware(['auth'])->group(function () {
    Route::get('/saved-ads', [SavedAdController::class, 'index'])->name('saved-ads.index');
    Route::post('/ads/{ad}/toggle-save', [SavedAdController::class, 'toggle'])->name('ads.toggle-save');
    Route::delete('/saved-ads/{ad}', [SavedAdController::class, 'destroy'])->name('saved-ads.destroy');
    Route::get('/ads/{ad}/check-saved', [SavedAdController::class, 'check'])->name('ads.check-saved');
    Route::get('/saved-searches', [SavedSearchController::class, 'index'])->name('saved-searches.index');
    Route::post('/saved-searches', [SavedSearchController::class, 'store'])->name('saved-searches.store');
    Route::delete('/saved-searches/{savedSearch}', [SavedSearchController::class, 'destroy'])->name('saved-searches.destroy');
    Route::get('/service-orders', [ServiceOrderController::class, 'index'])->name('service-orders.index');
    Route::post('/ads/{ad}/service-orders', [ServiceOrderController::class, 'store'])->name('service-orders.store');
    Route::post('/service-orders/{serviceOrder}/accept', [ServiceOrderController::class, 'accept'])->name('service-orders.accept');
    Route::post('/service-orders/{serviceOrder}/refuse', [ServiceOrderController::class, 'refuse'])->name('service-orders.refuse');
    Route::post('/service-orders/{serviceOrder}/checkout', [ServiceOrderController::class, 'checkout'])->name('service-orders.checkout');
    Route::post('/service-orders/{serviceOrder}/cancel', [ServiceOrderController::class, 'cancel'])->name('service-orders.cancel');
    Route::post('/service-orders/{serviceOrder}/release', [ServiceOrderController::class, 'release'])->name('service-orders.release');
    Route::post('/service-orders/{serviceOrder}/dispute', [ServiceOrderController::class, 'dispute'])->name('service-orders.dispute');
    Route::post('/service-orders/{serviceOrder}/reminder', [ServiceReminderController::class, 'store'])->name('service-reminders.store');
    Route::put('/service-reminders/{serviceReminder}', [ServiceReminderController::class, 'update'])->name('service-reminders.update');
    Route::post('/service-reminders/{serviceReminder}/toggle', [ServiceReminderController::class, 'toggle'])->name('service-reminders.toggle');
    Route::delete('/service-reminders/{serviceReminder}', [ServiceReminderController::class, 'destroy'])->name('service-reminders.destroy');
    Route::get('/service-orders/connect/onboarding', [ServiceOrderController::class, 'connectOnboarding'])->name('service-orders.connect.onboarding');
    Route::get('/service-orders/connect/return', [ServiceOrderController::class, 'connectReturn'])->name('service-orders.connect.return');
    Route::get('/propositions', [ServiceProposalController::class, 'index'])->name('proposals.index');
    Route::get('/ads/{ad}/propositions/comparer', [ServiceProposalController::class, 'compare'])->name('proposals.compare');
    Route::post('/ads/{ad}/propositions', [ServiceProposalController::class, 'store'])->name('proposals.store');
    Route::post('/propositions/{proposal}/accepter', [ServiceProposalController::class, 'accept'])->name('proposals.accept');
    Route::post('/propositions/{proposal}/refuser', [ServiceProposalController::class, 'refuse'])->name('proposals.refuse');
    Route::post('/propositions/{proposal}/retirer', [ServiceProposalController::class, 'withdraw'])->name('proposals.withdraw');
});

// Routes pour les commentaires
Route::get('/ads/{ad}/comments', [CommentController::class, 'index'])->name('comments.index');
Route::middleware(['auth'])->group(function () {
    Route::post('/ads/{ad}/comments', [CommentController::class, 'store'])->name('comments.store');
    Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');
});

// Routes pour devenir prestataire (Particulier → Particulier Prestataire)
Route::middleware(['auth'])->prefix('service-provider')->name('service-provider.')->group(function () {
    Route::get('/start', [ServiceProviderController::class, 'start'])->name('start');
    Route::get('/form', [ServiceProviderController::class, 'start'])->name('form');
    Route::get('/categories', [ServiceProviderController::class, 'getCategories'])->name('categories');
    Route::get('/my-services', [ServiceProviderController::class, 'getMyServices'])->name('my-services');
    Route::get('/mes-services', [ServiceProviderController::class, 'mesServices'])->name('mes-services');
    Route::post('/register', [ServiceProviderController::class, 'store'])->name('register');
    Route::post('/deactivate', [ServiceProviderController::class, 'deactivate'])->name('deactivate');
    Route::put('/service/{id}', [ServiceProviderController::class, 'updateService'])->name('update-service');
    Route::delete('/service/{id}', [ServiceProviderController::class, 'deleteService'])->name('delete-service');
    Route::post('/update-profile-fields', [ServiceProviderController::class, 'updateProfileFields'])->name('update-profile-fields');
    Route::get('/payment/success', [ServiceProviderController::class, 'paymentSuccess'])->name('payment.success');
    Route::get('/payment/cancel', [ServiceProviderController::class, 'paymentCancel'])->name('payment.cancel');
});

// Routes pour devenir prestataire (Utilisateurs OAuth)
Route::middleware(['auth'])->prefix('become-provider')->name('become-provider.')->group(function () {
    Route::get('/data', [\App\Http\Controllers\BecomeProviderController::class, 'getFormData'])->name('data');
    Route::post('/store', [\App\Http\Controllers\BecomeProviderController::class, 'store'])->name('store');
    Route::get('/payment/success', [\App\Http\Controllers\BecomeProviderController::class, 'paymentSuccess'])->name('payment.success');
    Route::get('/payment/cancel', [\App\Http\Controllers\BecomeProviderController::class, 'paymentCancel'])->name('payment.cancel');
});

// Routes pour publier une demande simplifiée + matching
Route::get('/demande', [\App\Http\Controllers\DemandController::class, 'create'])->name('demand.create');
Route::middleware(['auth'])->prefix('demande')->name('demand.')->group(function () {
    Route::put('/brouillon', [\App\Http\Controllers\DemandController::class, 'saveDraft'])
        ->middleware('throttle:30,1,draft.save:')
        ->name('draft.save');
    Route::delete('/brouillon', [\App\Http\Controllers\DemandController::class, 'destroyDraft'])->name('draft.destroy');
    Route::post('/', [\App\Http\Controllers\DemandController::class, 'store'])->name('store');
    Route::get('/{ad}/professionnels', [\App\Http\Controllers\DemandController::class, 'matching'])->name('matching');
    Route::get('/{ad}/matching-api', [\App\Http\Controllers\DemandController::class, 'matchingApi'])->name('matching.api');
});

// Routes de profil
Route::middleware(['auth'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::get('/profile/edit', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile/avatar', [ProfileController::class, 'destroyAvatar'])->name('profile.avatar.destroy');
    Route::delete('/profile/realizations/{professionalRealization}', [ProfileController::class, 'destroyProfessionalRealization'])
        ->name('profile.realizations.destroy');
    Route::post('/profile/realizations/{professionalRealization}/replace', [ProfileController::class, 'replaceProfessionalRealization'])
        ->name('profile.realizations.replace');
    Route::post('/profile/save-categories', [ProfileController::class, 'saveCategories'])->name('profile.save-categories');
});
Route::get('/user/{id}', [ProfileController::class, 'publicProfile'])->name('profile.public');
Route::post('/user/{id}/share', [ProfileController::class, 'recordShare'])
    ->middleware('throttle:30,1,profile.share.record:')
    ->name('profile.share.record');
Route::middleware(['auth'])->group(function () {
    Route::post('/user/{id}/reviews', [ReviewController::class, 'store'])->name('reviews.store');
});

// Routes de paramètres
Route::middleware(['auth'])->group(function () {
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::post('/settings/password', [SettingsController::class, 'updatePassword'])->name('settings.password');
    Route::post('/settings/notifications', [SettingsController::class, 'updateNotifications'])->name('settings.notifications');
    Route::post('/settings/cloche', [SettingsController::class, 'updateBell'])->name('settings.bell');
    Route::post('/settings/privacy', [SettingsController::class, 'updatePrivacy'])->name('settings.privacy');
    Route::post('/settings/admin-visibility', [SettingsController::class, 'updateAdminVisibility'])->name('settings.admin-visibility');
    Route::post('/settings/delete-account', [SettingsController::class, 'deleteAccount'])->name('settings.delete-account');

    // Facturation : abonnements du membre, moyen de paiement, résiliation.
    Route::get('/facturation', [\App\Http\Controllers\BillingController::class, 'index'])->name('billing.index');
    Route::get('/facturation/factures/{transaction}', [\App\Http\Controllers\BillingController::class, 'invoice'])
        ->middleware('throttle:20,1,billing.invoice:')
        ->name('billing.invoice');
    Route::post('/facturation/moyen-de-paiement', [\App\Http\Controllers\BillingController::class, 'changePaymentMethod'])
        ->middleware('throttle:10,1,billing.payment-method:')
        ->name('billing.payment-method');
    Route::get('/facturation/moyen-de-paiement/retour', [\App\Http\Controllers\BillingController::class, 'paymentMethodReturn'])
        ->name('billing.payment-method.return');
    // Accès Premium à paiement unique : un paiement par carte, sans abonnement ni prélèvement.
    Route::post('/facturation/acces-unique', [\App\Http\Controllers\BillingController::class, 'buyOneTimeAccess'])
        ->middleware('throttle:10,1,billing.one-time:')
        ->name('billing.one-time');
    Route::get('/facturation/acces-unique/retour', [\App\Http\Controllers\BillingController::class, 'oneTimeAccessReturn'])
        ->name('billing.one-time.return');

    Route::post('/push-notifications/subscriptions', [PushSubscriptionController::class, 'store'])
        ->middleware('throttle:30,1,push-subscriptions.store:')
        ->name('push-subscriptions.store');
    Route::delete('/push-notifications/subscriptions', [PushSubscriptionController::class, 'destroy'])
        ->middleware('throttle:30,1,push-subscriptions.destroy:')
        ->name('push-subscriptions.destroy');
    Route::post('/push-notifications/test', [PushSubscriptionController::class, 'test'])
        ->middleware('throttle:5,1,push-subscriptions.test:')
        ->name('push-subscriptions.test');
});

// Routes objets perdus/trouvés
Route::middleware(['auth'])->group(function () {
    Route::get('/lost-items', [LostItemController::class, 'index'])->name('lost-items.index');
    Route::get('/lost-items/create', [LostItemController::class, 'create'])->name('lost-items.create');
    Route::post('/lost-items', [LostItemController::class, 'store'])->name('lost-items.store');
    Route::get('/lost-items/{id}', [LostItemController::class, 'show'])->name('lost-items.show');
    Route::get('/lost-items/{id}/edit', [LostItemController::class, 'edit'])->name('lost-items.edit');
    Route::put('/lost-items/{id}', [LostItemController::class, 'update'])->name('lost-items.update');
    Route::delete('/lost-items/{id}', [LostItemController::class, 'destroy'])->name('lost-items.destroy');
});

// Les brouillons synchronisés passent par des routes privées distinctes des outils publics.
foreach (['form-drafts.' => 'outils/formulaires/brouillons', 'editor-drafts.' => 'outils/modifier-pdf/brouillons'] as $name => $prefix) {
    Route::middleware(['auth', 'throttle:180,1,form-drafts:'])->prefix($prefix)
        ->name($name)->controller(\App\Http\Controllers\PdfFormDraftController::class)
        ->where(['draft' => '[a-f0-9-]{36}', 'asset' => 'source|[a-f0-9-]{36}'])
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'create')->name('create');
            Route::get('/{draft}', 'show')->name('show');
            Route::get('/{draft}/apercu', 'thumbnail')->name('thumbnail');
            Route::post('/{draft}/pieces', 'upload')->name('upload');
            Route::get('/{draft}/pieces/{asset}', 'download')->name('download');
            Route::post('/{draft}', 'save')->name('save');
            Route::delete('/{draft}', 'destroy')->name('destroy');
        });
}

Route::get('/outils/telechargement/session', [\App\Http\Controllers\ToolDownloadController::class, 'session'])
    ->middleware('throttle:60,1,tools.session:')->name('tool-download.session');
Route::post('/outils/telechargement', [\App\Http\Controllers\ToolDownloadController::class, 'store'])
    ->middleware('throttle:60,1,tools.download:')->name('tool-download.store');

foreach (\App\Support\ToolCatalog::PAGES as $key => $page) {
    $controller = isset($page['kind'])
        ? [\App\Http\Controllers\ToolDocumentController::class, 'create']
        : [ToolController::class, 'show'];
    Route::get($page['path'], $controller)->defaults('tool', $key)->name('tools.'.$key);
}
Route::prefix('outils/documents')->name('tool-documents.')->middleware(\App\Http\Middleware\DocumentWriteAccess::class)
    ->controller(\App\Http\Controllers\ToolDocumentController::class)->group(function () {
        Route::get('/entreprise', 'companies')->middleware('throttle:10,1,document.company-name:')->name('companies');
        Route::get('/entreprise/{siret}', 'company')->where('siret', '[0-9]{9}(?:[0-9]{5})?')
            ->middleware('throttle:10,1,document.siret:')->name('company');
        Route::post('/brouillon/{kind}/{action}', 'draft')->whereIn('kind', ['quote', 'invoice'])
            ->whereIn('action', ['login', 'register'])->middleware('throttle:10,1,document.draft:')->name('draft');
        Route::post('/{document}/suivre', 'track')->whereUuid('document')->middleware('auth')->name('track');
        Route::post('/preparer/{kind}', 'store')->whereIn('kind', ['quote', 'invoice'])
            ->middleware('throttle:20,1,document.store:')->name('store');
        Route::get('/{document}', 'show')->whereUuid('document')->name('show');
        Route::get('/{document}/modifier', 'edit')->whereUuid('document')->name('edit');
        Route::post('/{document}/continuer/{action}', 'continue')->whereUuid('document')
            ->whereIn('action', ['login', 'register'])->name('continue');
        Route::get('/{document}/pdf', 'download')->whereUuid('document')
            ->middleware('throttle:15,1,document.pdf:')->name('download');
        Route::post('/essai', 'trial')->middleware(['auth','throttle:10,1,document.trial:'])->name('trial');
        Route::post('/{document}/emettre', 'activate')->whereUuid('document')
            ->middleware(['auth','throttle:15,1,document.issue:'])->name('activate');
        Route::get('/{document}/retour', 'success')->whereUuid('document')
            ->middleware('throttle:12,1,document.return:')->name('success');
    });
Route::get('/tools/pdf-converter', fn () => redirect()->route('tools.pdf-converter', [], 301));
Route::get('/tools/image-compressor', fn () => redirect()->route('tools.image-compressor', [], 301));

Route::middleware(['auth'])->group(function () {
    Route::get('/tools/qr-generator', [ToolController::class, 'qrGenerator'])->name('tools.qr-generator');
    Route::post('/tools/qr-generator', [ToolController::class, 'generateQr'])->name('tools.generate-qr');
});

// Devis et factures : page publique de présentation de l'espace Pro (ancienne adresse conservée).
Route::get('/creer-devis-facture-gratuit', [QuoteToolController::class, 'landing'])->name('quote-tool.landing');

// Réponse du client à un devis, par son lien personnel, sans compte.
Route::controller(\App\Http\Controllers\QuoteResponseController::class)->prefix('devis/reponse')->name('quotes.respond')->group(function () {
    Route::get('/{token}', 'show')->middleware('throttle:60,1,quotes.respond.show:');
    Route::get('/{token}/pdf', 'download')->middleware('throttle:20,1,quotes.respond.pdf:')->name('.pdf');
    Route::post('/{token}', 'store')->middleware('throttle:10,1,quotes.respond.store:')->name('.store');
});

// Outil Devis/Facture - Routes protégées
Route::middleware(['auth'])->prefix('outils')->name('quote-tool.')->group(function () {
    // Outil à crédits retiré le 20/11/2026 : la création et l'achat renvoient vers
    // l'espace Pro. Seul le téléchargement des documents déjà créés subsiste.
    Route::get('/devis/creer', [QuoteToolController::class, 'retired'])->name('quote.create');
    Route::get('/facture/creer', [QuoteToolController::class, 'retired'])->name('invoice.create');
    Route::get('/acheter-credits', [QuoteToolController::class, 'retired'])->name('credits');
    Route::get('/achat-succes', [QuoteToolController::class, 'retired'])->name('credits.success');
    Route::get('/achat-annule', [QuoteToolController::class, 'retired'])->name('credits.cancel');
    Route::get('/document/{token}/telecharger', [QuoteToolController::class, 'downloadDocument'])->name('download');
});

// Routes de contact
Route::get('/contact', [ContactController::class, 'index'])->name('contact.index');
Route::post('/contact', [ContactController::class, 'store'])
    ->middleware('throttle:5,1,contact.store:')
    ->name('contact.store');
Route::middleware(['auth'])->group(function () {
    Route::get('/contact/mes-messages', [ContactController::class, 'myMessages'])->name('contact.my-messages');
});

// Routes de vérification d'identité
Route::middleware(['auth'])->group(function () {
    Route::get('/verification', [VerificationController::class, 'index'])->name('verification.index');
    Route::post('/verification', [VerificationController::class, 'store'])->name('verification.store');
    Route::get('/verification/documents/{document}', [VerificationController::class, 'showDocument'])
        ->whereUuid('document')
        ->name('verification.documents.show');
    Route::post('/verification/cancel', [VerificationController::class, 'cancel'])->name('verification.cancel');
    Route::post('/verification/resubmit', [VerificationController::class, 'resubmit'])->name('verification.resubmit');

    // Routes AJAX pour vérification avec paiement
    Route::get('/verification/status', [VerificationController::class, 'getStatus'])->name('verification.status');
    Route::post('/verification/submit-ajax', [VerificationController::class, 'storeAjax'])->name('verification.submit.ajax');
    Route::post('/verification/submit', [VerificationController::class, 'submitAwaiting'])->name('verification.submit');
    Route::post('/verification/pay-with-points', [VerificationController::class, 'payWithPoints'])->name('verification.pay.points');
    Route::get('/verification/payment/success/{id}', [VerificationController::class, 'paymentSuccess'])->name('verification.payment.success');
    Route::get('/verification/payment/cancel/{id}', [VerificationController::class, 'paymentCancel'])->name('verification.payment.cancel');

    // Notifications : la page qui les liste toutes, et l'ouverture de l'une d'elles.
    Route::get('/notifications', [\App\Http\Controllers\NotificationCenterController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/{id}/ouvrir', [\App\Http\Controllers\NotificationCenterController::class, 'open'])->name('notifications.open');
    Route::post('/notifications/tout-lire', [\App\Http\Controllers\NotificationCenterController::class, 'markAllRead'])->name('notifications.read-all');

    Route::post('/notifications/{id}/mark-read', function ($id) {
        $notification = Auth::user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        return response()->json(['success' => true]);
    })->name('notifications.mark-read');

    Route::post('/notifications/mark-all-read', function () {
        Auth::user()->unreadNotifications->markAsRead();

        return response()->json(['success' => true]);
    })->name('notifications.mark-all-read');
});

// Routes de messagerie
Route::middleware(['auth'])->group(function () {
    Route::post('/presence/heartbeat', \App\Http\Controllers\UserPresenceController::class)
        ->middleware([\App\Http\Middleware\BackgroundSignal::class, 'throttle:120,1,presence.heartbeat:'])->name('presence.heartbeat');
    Route::post('/presence/assistance', [\App\Http\Controllers\UserPresenceController::class, 'assistance'])
        ->middleware('throttle:20,1,presence.assistance:')->name('presence.assistance');
    Route::get('/messages', [MessageController::class, 'index'])->name('messages.index');
    Route::get('/messages/{conversation}', [MessageController::class, 'show'])->name('messages.show');
    Route::post('/messages', [MessageController::class, 'store'])->name('messages.store');
    Route::post('/messages/conversation', [MessageController::class, 'createConversation'])->name('messages.create.conversation');
    Route::post('/messages/{conversation}/block', [MessageController::class, 'block'])->name('messages.block');
    Route::post('/messages/{conversation}/unblock', [MessageController::class, 'unblock'])->name('messages.unblock');
    Route::delete('/messages/{conversation}', [MessageController::class, 'destroy'])->name('messages.destroy');
    Route::put('/messages/item/{message}', [MessageController::class, 'update'])->name('messages.update');
    Route::delete('/messages/item/{message}', [MessageController::class, 'deleteMessage'])->name('messages.delete');
    Route::post('/messages/mark-all-read', [MessageController::class, 'markAllAsRead'])->name('messages.markAllRead');
    Route::get('/messages/{conversation}/poll', [MessageController::class, 'poll'])->name('messages.poll');
});

// Recherche d'utilisateurs (AJAX)
Route::middleware('auth')->get('/api/users/search', function (\Illuminate\Http\Request $request) {
    $q = trim($request->validate(['q' => 'nullable|string|max:80'])['q'] ?? '');
    if (mb_strlen(str_replace(['%', '_'], '', $q)) < 2) {
        return response()->json([]);
    }

    $users = \App\Models\User::withoutInvisibleAdmins()->where('id', '!=', auth()->id())
        ->where('is_active', true)->where('profile_public', true)
        ->where(function ($query) use ($q) {
            $query->where('name', 'LIKE', '%'.$q.'%')
                ->orWhere('profession', 'LIKE', '%'.$q.'%');
        })
        ->select('id', 'name', 'avatar', 'profession', 'city', 'is_verified')
        ->limit(10)
        ->get();

    return response()->json($users)->header('Cache-Control', 'private, no-store');
})->name('users.search');

// Routes de tarification (page unifiée)
Route::middleware(['auth'])->group(function () {
    Route::get('/pricing', [PricingController::class, 'index'])->name('pricing.index');
    Route::post('/pricing/subscribe', [PricingController::class, 'subscribe'])->name('pricing.subscribe');
    Route::post('/pricing/cancel', [PricingController::class, 'cancel'])->name('pricing.cancel');
    Route::post('/pricing/resume', [PricingController::class, 'resume'])->name('pricing.resume');
    Route::post('/pricing/purchase-points', [PricingController::class, 'purchasePoints'])->name('pricing.purchase-points');
});

// Routes Stripe Checkout (style ServicePro)
Route::middleware(['auth'])->group(function () {
    Route::post('/stripe/create-checkout', [StripeCheckoutController::class, 'createCheckout'])->name('stripe.create-checkout');
    Route::get('/stripe/success', [StripeCheckoutController::class, 'success'])->name('stripe.success');
    Route::get('/stripe/transactions', [StripeCheckoutController::class, 'transactions'])->name('stripe.transactions');
});
Route::post('/stripe/webhook', [StripeCheckoutController::class, 'webhook'])->name('stripe.webhook');

// Routes de Boost d'annonces
Route::middleware(['auth'])->group(function () {
    Route::get('/ads/{ad}/boost', [BoostController::class, 'show'])->name('boost.show');
    Route::post('/ads/{ad}/boost/points', [BoostController::class, 'purchaseWithPoints'])->name('boost.purchase.points');
    Route::post('/ads/{ad}/boost/stripe', [BoostController::class, 'purchaseWithStripe'])->name('boost.purchase.stripe');
    Route::get('/boost/success', [BoostController::class, 'success'])->name('boost.success');
    Route::get('/ads/{ad}/boost/after-creation', [BoostController::class, 'afterCreation'])->name('boost.after-creation');
    Route::post('/ads/{ad}/refresh', [BoostController::class, 'refreshAd'])->name('ads.refresh');
    Route::post('/ads/{ad}/refresh/stripe', [BoostController::class, 'refreshAdStripe'])->name('ads.refresh.stripe');
    Route::get('/refresh/success', [BoostController::class, 'refreshAdSuccess'])->name('ads.refresh.success');
    Route::post('/ads/{ad}/make-urgent', [BoostController::class, 'makeUrgent'])->name('ads.make-urgent');
    Route::post('/ads/{ad}/make-urgent/stripe', [BoostController::class, 'makeUrgentStripe'])->name('ads.make-urgent.stripe');
    Route::get('/urgent/success', [BoostController::class, 'urgentSuccess'])->name('boost.urgent.success');
    Route::post('/ads/{ad}/report', [ReportController::class, 'store'])->name('ads.report');
});

// Routes d'abonnement (supprimées - redirigent vers la page Tarifs)
Route::middleware(['auth'])->group(function () {
    Route::get('/subscriptions', function () {
        return redirect()->route('pricing.index');
    })->name('subscriptions.index');
});

// Routes d'achat de points
Route::middleware(['auth'])->group(function () {
    Route::get('/buy-points', [PaymentController::class, 'buyPoints'])->name('buy-points');
    Route::post('/purchase-points', [PaymentController::class, 'purchasePoints'])->name('purchase-points');
    Route::get('/payment/points/success', [PaymentController::class, 'pointsSuccess'])->name('payment.points.success');
    Route::get('/payment/points/cancel', [PaymentController::class, 'pointsCancel'])->name('payment.points.cancel');
    Route::get('/points/history', [PaymentController::class, 'pointsHistory'])->name('points.history');
});

// Routes pour les points (protégées par auth)
Route::middleware('auth')->group(function () {
    Route::get('/points', [PointController::class, 'dashboard'])->name('points.dashboard');
    Route::get('/points/index', [PointController::class, 'dashboard'])->name('points.index');
    Route::get('/points/transactions', [PointController::class, 'transactions'])->name('points.transactions');
});

// ==========================================
// Routes Espace Pro (Dashboard Professionnel)
// ==========================================
Route::middleware(['auth', \App\Http\Middleware\DocumentWriteAccess::class])->prefix('pro')->name('pro.')->group(function () {
    $ctrl = \App\Http\Controllers\ProDashboardController::class;

    // Onboarding page (full-page wizard)
    Route::get('/onboarding', [$ctrl, 'onboarding'])->name('onboarding');

    // Dashboard
    Route::get('/', [$ctrl, 'dashboard'])->name('dashboard');
    Route::get('/opportunities', [$ctrl, 'opportunities'])->name('opportunities');
    Route::get('/finances', [\App\Http\Controllers\FinanceController::class, 'index'])->name('finance.index');
    Route::get('/finances/rappels', [\App\Http\Controllers\FinanceController::class, 'reminders'])->name('finance.reminders');
    Route::put('/finances/rappels/{id}', [\App\Http\Controllers\FinanceController::class, 'plan'])->whereNumber('id')->name('finance.plan');
    Route::prefix('comptabilite')->name('accounts.')->controller(\App\Http\Controllers\AccountantController::class)
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/inviter', 'invite')->middleware('throttle:5,60,account.invite:')->name('invite');
            Route::post('/accepter', 'accept')->middleware('throttle:8,5,account.accept:')->name('accept');
            Route::delete('/{id}', 'revoke')->whereNumber('id')->name('revoke');
            Route::get('/{id}', 'show')->whereNumber('id')->name('show');
            Route::get('/{id}/{kind}/{piece}/piece','download')->whereNumber(['id','piece'])->whereIn('kind',['sales','purchases'])
                ->middleware('throttle:30,1,account.files:')->name('download');
            Route::post('/{id}/{kind}/{piece}/question','ask')->whereNumber(['id','piece'])->whereIn('kind',['sales','purchases'])
                ->middleware('throttle:15,1,account.ask:')->name('ask');
            Route::post('/{id}/reponse/{question}','answer')->whereNumber(['id','question'])
                ->middleware('throttle:15,1,account.answer:')->name('answer');
        });

    Route::prefix('reprise')->name('einvoices.')->controller(\App\Http\Controllers\ProTransferController::class)->group(function () {
        Route::get('/', 'index')->name('transfer');
        Route::post('/apercu', 'preview')->middleware('throttle:10,1,fx.preview:')->name('preview');
        Route::post('/import', 'store')->middleware('throttle:10,1,fx.import:')->name('import');
        Route::get('/csv/{type}', 'csv')->whereIn('type', ['clients', 'catalog'])->name('export');
        Route::post('/pdf', 'archive')->middleware('throttle:12,1,fx.legacy:')->name('legacy');
        Route::get('/pdf/{id}', 'download')->whereNumber('id')->name('legacyFile');
    });

    Route::prefix('facturation-electronique/pilote')->name('trial.')->controller(\App\Http\Controllers\InvoiceTrialController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/participation', 'decide')->middleware('throttle:10,1,fx.trial:')->name('decide');
        Route::post('/exercice', 'play')->middleware('throttle:90,1,fx.play:')->name('play');
        Route::post('/avis', 'feedback')->middleware('throttle:5,1,fx.feedback:')->name('feedback');
    });
    Route::prefix('facturation-electronique')->name('einvoices.partner.')
        ->controller(\App\Http\Controllers\SuperPdpController::class)->group(function () {
            Route::get('/entreprise', 'index')->name('index');
            Route::post('/entreprise/alertes', 'alerts')->middleware('throttle:12,1,pdp.alerts:')->name('alerts');
            Route::post('/entreprise/production', 'consent')->middleware('throttle:6,1,pdp.consent:')->name('consent');
            Route::get('/dossiers/{id}/etat', 'status')->whereNumber('id')->middleware('throttle:30,1,pdp.status:')->name('status');
            Route::post('/entreprise/participation', 'application')->middleware('throttle:5,1,pdp.apply:')->name('application');
            Route::post('/entreprise/connexion', 'start')->middleware('throttle:6,1,pdp.connect:')->name('start');
            Route::get('/entreprise/retour', 'callback')->middleware('throttle:12,1,pdp.return:')->name('callback');
            Route::post('/entreprise/verifier', 'check')->middleware('throttle:8,1,pdp.check:')->name('check');
            Route::post('/entreprise/echanges/verifier', 'checkExchanges')->middleware('throttle:4,1,pdp.proofs:')->name('proofs');
            Route::post('/entreprise/deconnexion', 'disconnect')->middleware('throttle:6,1,pdp.revoke:')->name('disconnect');
            Route::post('/entreprise/synchroniser', 'sync')->middleware('throttle:8,1,pdp.sync:')->name('sync');
            Route::post('/entreprise/automatique', 'automatic')->middleware('throttle:6,1,pdp.auto:')->name('automatic');
            Route::post('/dossier/{id}/reponse', 'reply')->whereNumber('id')->middleware('throttle:6,1,pdp.reply:')->name('reply');
            Route::post('/dossier/{id}/actualiser', 'refresh')->whereNumber('id')->middleware('throttle:10,1,pdp.refresh:')->name('refresh');
            Route::post('/dossier/{id}/declaration/programmer', 'scheduleReport')->whereNumber('id')->middleware('throttle:6,1,pdp.scheduleReport:')->name('scheduleReport');
            Route::post('/dossier/{id}/declarer', 'report')->whereNumber('id')->middleware('throttle:6,1,pdp.report:')->name('report');
            Route::post('/dossier/{id}/declaration/verifier', 'checkReport')->whereNumber('id')->middleware('throttle:8,1,pdp.checkReport:')->name('checkReport');
            Route::post('/preparer/{id}/annuaire', 'lookupRecipient')->whereNumber('id')->middleware('throttle:12,1,pdp.lookup:')->name('directory');
            Route::post('/dossier/{id}/verifier', 'review')->whereNumber('id')->middleware('throttle:12,1,pdp.review:')->name('review');
            Route::post('/dossier/{id}/adresse', 'reroute')->whereNumber('id')->middleware('throttle:6,1,pdp.address:')->name('reroute');
            Route::post('/dossier/{id}/envoyer', 'send')->whereNumber('id')->middleware('throttle:8,1,pdp.send:')->name('send');
            Route::post('/dossier/{id}/rapprocher', 'reconcile')->whereNumber('id')->middleware('throttle:6,1,pdp.verify:')->name('reconcile');
        });

    Route::prefix('facturation-electronique')->name('einvoices.')
        ->controller(\App\Http\Controllers\PurchaseController::class)->group(function () {
            Route::get('/depenses', 'index')->name('purchases');
            Route::get('/depenses.csv', 'csv')->middleware('throttle:10,1,fx.csv:')->name('csv');
            Route::post('/depenses', 'store')->middleware('throttle:8,1,fx.purchase:')->name('purchase');
            Route::patch('/depenses/{id}', 'update')->whereNumber('id')->middleware('throttle:40,1,fx.classify:')->name('classify');
            Route::get('/archives', 'archives')->name('archives');
            Route::get('/archives/pdf/{kind}/{first}', 'copies')->whereIn('kind', ['invoice', 'quote', 'tools'])
                ->middleware('throttle:12,1,fx.copies:')->name('copies');
            Route::get('/archives/{batch}', 'download')->whereNumber('batch')->middleware('throttle:12,1,fx.archive:')->name('zip');
        });

    Route::prefix('facturation-electronique')->name('einvoices.')
        ->controller(\App\Http\Controllers\EInvoiceController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/simulateur', 'simulator')->name('simulator');
            Route::get('/orientation', 'orientation')->name('orientation');
            Route::get('/preparer/{id}', 'prepare')->whereNumber('id')->name('prepare');
            Route::post('/preparer/{id}', 'generate')->whereNumber('id')->middleware('throttle:10,1,fx.generate:')->name('generate');
            Route::post('/exemple', 'sample')->middleware('throttle:10,1,fx.sample:')->name('sample');
            Route::post('/annuaire', 'directoryLookup')->middleware('throttle:8,1,fx.directory:')->name('directory');
            Route::post('/reception', 'receive')->middleware('throttle:5,1,fx.receive:')->name('receive');
            Route::get('/dossier/{id}', 'show')->whereNumber('id')->name('show');
            Route::post('/dossier/{id}/suivi', 'followUp')->whereNumber('id')->middleware('throttle:15,1,fx.follow:')->name('follow');
            Route::post('/dossier/{id}', 'act')->whereNumber('id')->middleware('throttle:15,1,fx.action:')->name('act');
            Route::get('/dossier/{id}/{file}', 'download')->whereNumber('id')->where('file', 'original|xml|journal|reporting')
                ->middleware('throttle:40,1,fx.download:')->name('download');
        });

    Route::prefix('creations')->name('creations.')->controller(\App\Http\Controllers\PhotoProjectController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/session', 'session')->name('session');
        Route::get('/{project}', 'show')->whereNumber('project')->name('show');
        Route::get('/{project}/{revision}/{asset}', 'asset')->whereNumber(['project', 'revision'])
            ->where('asset', 'base|render|layer[0-9]+')->name('asset');
        Route::post('/{project?}', 'save')->whereNumber('project')->middleware('throttle:30,1,creations.save:')->name('save');
        Route::post('/{project}/publish', 'publish')->whereNumber('project')->middleware('throttle:12,1,creations.publish:')->name('publish');
        Route::delete('/{project}', 'destroy')->whereNumber('project')->name('destroy');
    });

    // Kit de partage du prestataire : lien, QR code, affichette à imprimer
    Route::get('/me-faire-connaitre', [\App\Http\Controllers\ProShareKitController::class, 'show'])->name('share-kit');
    Route::get('/me-faire-connaitre/affichette', [\App\Http\Controllers\ProShareKitController::class, 'poster'])->name('share-kit.poster');

    // Profil
    Route::get('/profile', [$ctrl, 'profile'])->name('profile');
    Route::get('/profile/edit', [$ctrl, 'editProfile'])->name('profile.edit');
    Route::put('/profile', [$ctrl, 'updateProfile'])->name('profile.update');

    // Clients
    Route::get('/clients', [$ctrl, 'clients'])->name('clients');
    Route::post('/clients/rattacher/{kind}/{id}', [$ctrl, 'attachDocumentClient'])
        ->whereIn('kind', ['quote', 'invoice'])->whereNumber('id')->name('clients.attach-document');
    Route::post('/clients', [$ctrl, 'storeClient'])->name('clients.store');
    Route::put('/clients/{id}', [$ctrl, 'updateClient'])->name('clients.update');
    Route::delete('/clients/{id}', [$ctrl, 'deleteClient'])->name('clients.delete');

    // Devis
    Route::get('/quotes', [$ctrl, 'quotes'])->name('quotes');
    Route::get('/quotes/create', [$ctrl, 'createQuote'])->name('quotes.create');
    Route::post('/quotes', [$ctrl, 'storeQuote'])->name('quotes.store');
    Route::get('/quotes/{id}', [$ctrl, 'showQuote'])->name('quotes.show');
    Route::get('/quotes/{id}/edit', [$ctrl, 'editQuote'])->name('quotes.edit');
    Route::put('/quotes/{id}', [$ctrl, 'updateQuote'])->name('quotes.update');
    Route::put('/quotes/{id}/status', [$ctrl, 'updateQuoteStatus'])->name('quotes.status');
    Route::delete('/quotes/{id}', [$ctrl, 'deleteQuote'])->name('quotes.delete');
    Route::post('/quotes/{id}/duplicate', [$ctrl, 'duplicateQuote'])->whereNumber('id')->name('quotes.duplicate');
    Route::get('/quotes/{id}/download', [$ctrl, 'downloadQuote'])->name('quotes.download');
    Route::post('/quotes/{id}/send-email', [$ctrl, 'sendQuoteEmail'])->name('quotes.sendEmail');
    Route::post('/quotes/{id}/send-message', [$ctrl, 'sendQuoteMessage'])->name('quotes.sendMessage');
    Route::get('/quotes/{id}/shared-download', [$ctrl, 'downloadSharedQuote'])
        ->middleware('signed')->name('quotes.shared-download');

    // Services Premium des devis : modèles réutilisables et relance automatique
    Route::post('/quotes/{id}/template', [\App\Http\Controllers\ProQuoteToolsController::class, 'storeTemplate'])
        ->whereNumber('id')->name('quotes.template.store');
    Route::put('/quotes/{id}/reminder', [\App\Http\Controllers\ProQuoteToolsController::class, 'updateReminder'])
        ->whereNumber('id')->name('quotes.reminder');
    Route::delete('/quote-templates/{id}', [\App\Http\Controllers\ProQuoteToolsController::class, 'destroyTemplate'])
        ->whereNumber('id')->name('quote-templates.destroy');

    // Factures
    Route::get('/invoices', [$ctrl, 'invoices'])->name('invoices');
    Route::get('/invoices/create/{quoteId?}', [$ctrl, 'createInvoice'])->name('invoices.create');
    Route::post('/invoices', [$ctrl, 'storeInvoice'])->name('invoices.store');
    Route::get('/invoices/{id}', [$ctrl, 'showInvoice'])->name('invoices.show');
    Route::get('/invoices/{id}/edit', [$ctrl, 'editInvoice'])->name('invoices.edit');
    Route::put('/invoices/{id}', [$ctrl, 'updateInvoice'])->name('invoices.update');
    Route::put('/invoices/{id}/status', [$ctrl, 'updateInvoiceStatus'])->name('invoices.status');
    Route::get('/invoices/{id}/download', [$ctrl, 'downloadInvoice'])->name('invoices.download');
    Route::post('/invoices/{id}/send-email', [$ctrl, 'sendInvoiceEmail'])->name('invoices.sendEmail');
    Route::delete('/invoices/{id}', [$ctrl, 'destroyInvoice'])->name('invoices.destroy');
    // Avoirs et factures d'acompte.
    Route::post('/invoices/{id}/credit-note', [\App\Http\Controllers\ProInvoiceAdjustmentsController::class, 'storeCreditNote'])
        ->whereNumber('id')->name('invoices.credit-note');
    Route::post('/quotes/{id}/deposit-invoice', [\App\Http\Controllers\ProInvoiceAdjustmentsController::class, 'storeDepositInvoice'])
        ->whereNumber('id')->name('quotes.deposit-invoice');
    Route::put('/invoices/{id}/reminder', [\App\Http\Controllers\ProQuoteToolsController::class, 'updateInvoiceReminder'])
        ->whereNumber('id')->name('invoices.reminder');

    // Documents
    Route::get('/documents', [$ctrl, 'documents'])->name('documents');
    Route::get('/documents/{id}/fichier', [$ctrl, 'downloadDocument'])->whereNumber('id')
        ->middleware('throttle:30,1,pro.files:')->name('documents.download');
    Route::post('/documents', [$ctrl, 'storeDocument'])->name('documents.store');
    Route::delete('/documents/{id}', [$ctrl, 'deleteDocument'])->name('documents.delete');

    // Statut du compte
    Route::get('/account-status', [$ctrl, 'accountStatus'])->name('account-status');
    Route::put('/account-status', [$ctrl, 'updateAccountStatus'])->name('account-status.update');
    Route::get('/compliance', [$ctrl, 'compliance'])->name('compliance');
    Route::post('/compliance/accept', [$ctrl, 'acceptProTerms'])->name('compliance.accept');

    // Abonnement
    Route::get('/subscription', [$ctrl, 'subscription'])->name('subscription');
    Route::post('/subscription/cancel-renewal', [$ctrl, 'cancelSubscriptionRenewal'])->name('subscription.cancel-renewal');
    Route::post('/subscription/resume-renewal', [$ctrl, 'resumeSubscriptionRenewal'])->name('subscription.resume-renewal');
    Route::post('/subscription/billing-portal', [$ctrl, 'openSubscriptionBillingPortal'])->name('subscription.billing-portal');

    // Onboarding / Subscribe
    Route::get('/onboarding/data', [$ctrl, 'getOnboardingData'])->name('onboarding.data');
    Route::post('/onboarding/subscribe', [$ctrl, 'subscribeOnboarding'])->name('onboarding.subscribe');
    Route::get('/onboarding/payment/success', [$ctrl, 'onboardingPaymentSuccess'])->name('onboarding.payment.success');
    Route::get('/onboarding/payment/cancel', [$ctrl, 'onboardingPaymentCancel'])->name('onboarding.payment.cancel');

    // Statistiques (page complète)
    Route::get('/analytics', [$ctrl, 'analytics'])->name('analytics');

    // Rapport d'activité mensuel (Premium)
    Route::get('/rapport/{mois?}', [\App\Http\Controllers\ProActivityReportController::class, 'show'])
        ->where('mois', '\d{4}-\d{2}')->name('report');

    // Agenda / Planning
    Route::get('/agenda', [$ctrl, 'agenda'])->name('agenda');

    // Stats API (AJAX)
    Route::get('/stats', [$ctrl, 'getStats'])->name('stats');
});

// Routes Admin (protégées par middleware admin)
Route::middleware(['auth', 'admin'])->prefix('admin')->group(function () {
    Route::get('/', [AdminController::class, 'dashboard'])->name('admin.dashboard');
    Route::get('/facturation-electronique', \App\Http\Controllers\PartnerStatusController::class)->name('admin.einvoices');
    Route::prefix('facturation-electronique/validations')->controller(\App\Http\Controllers\InvoiceApprovalController::class)->group(function () {
        Route::get('/', 'index')->name('admin.einvoices.approvals');
        Route::get('/alertes', 'alerts')->name('admin.einvoices.alerts');
        Route::post('/alertes', 'settings')->middleware('throttle:12,1,fx.settings:')->name('admin.einvoices.settings');
        Route::post('/{id}', 'decide')->whereNumber('id')->middleware('throttle:40,1,fx.decision:')->name('admin.einvoices.decide');
        Route::post('/entreprise/{id}', 'trust')->whereNumber('id')->middleware('throttle:12,1,fx.trust:')->name('admin.einvoices.trust');
    });
    Route::match(['get','post'], '/facturation-electronique/invitations', [\App\Http\Controllers\InvoiceTrialController::class, 'overview'])
        ->middleware('throttle:40,1,admin.einvoice.search:')->name('admin.einvoices.trials');
    Route::post('/facturation-electronique/invitations/{id}', [\App\Http\Controllers\InvoiceTrialController::class, 'manage'])
        ->whereNumber('id')->middleware('throttle:15,1,admin.einvoice.trials:')->name('admin.einvoices.manage');
    Route::post('/facturation-electronique/pilotes/{id}/selection', [\App\Http\Controllers\PartnerStatusController::class, 'admission'])
        ->whereNumber('id')->middleware('throttle:10,1,admin.einvoice.admission:')->name('admin.einvoices.admission');
    Route::post('/facturation-electronique/formules', [\App\Http\Controllers\PartnerStatusController::class, 'commerce'])
        ->middleware('throttle:10,1,admin.einvoice.commerce:')->name('admin.einvoices.commerce');
    Route::post('/facturation-electronique/releve', [\App\Http\Controllers\PartnerStatusController::class, 'usage'])
        ->middleware('throttle:5,1,admin.einvoice.usage:')->name('admin.einvoices.usage');
    Route::post('/facturation-electronique/pilotes/{id}/autorisations', [\App\Http\Controllers\PartnerStatusController::class, 'grants'])
        ->whereNumber('id')->middleware('throttle:10,1,admin.einvoice.grants:')->name('admin.einvoices.grants');
    Route::match(['get', 'post'], '/facturation-electronique/preparation', [\App\Http\Controllers\PartnerStatusController::class, 'preparation'])
        ->middleware('throttle:10,1,fx.candidate:')->name('admin.einvoices.preparation');
    Route::post('/facturation-electronique/connexion/verifier', [\App\Http\Controllers\PartnerStatusController::class, 'verifyProduction'])
        ->middleware('throttle:3,1,admin.einvoice.verify:')->name('admin.einvoices.verify');
    Route::get('/facturation-electronique/economie', \App\Http\Controllers\InvoiceEconomicsController::class)->name('admin.einvoices.economics');
    Route::post('/facturation-electronique/pilotes/{id}', [\App\Http\Controllers\PartnerStatusController::class, 'pilot'])
        ->whereNumber('id')->middleware('throttle:10,1,admin.einvoice.pilot:')->name('admin.einvoices.pilot');
    Route::prefix('veille-reglementaire')->name('admin.regulations.')
        ->controller(\App\Http\Controllers\Admin\RegulatoryWatchController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/verifier/{topic}', 'check')->middleware('throttle:12,1,regulatory-check:')->name('check');
            Route::post('/taux', 'propose')->name('propose');
            Route::post('/decision/{id}', 'decide')->whereNumber('id')->name('decide');
        });
    Route::get('/export', [AdminController::class, 'exportData'])->name('admin.export');
    Route::get('/operations', OperationsQueueController::class)->name('admin.operations');
    Route::get('/activite-securite', \App\Http\Controllers\Admin\AccountSecurityController::class)->name('admin.security-activity');
    // Principal only. No delegation through either account management or security read access.
    Route::post('/activite-securite/comptes/{member}/observation', [\App\Http\Controllers\Admin\AccountSecurityController::class, 'observe'])
        ->whereNumber('member')->middleware('throttle:10,1,admin.member-observation:')->name('admin.security-activity.observe');
    Route::get('/activite-securite/journal', \App\Http\Controllers\Admin\AccountSecurityController::class)->name('admin.security-activity.journal');
    Route::get('/activite-securite/incidents', [\App\Http\Controllers\Admin\TrafficIncidentController::class, 'index'])
        ->name('admin.security-activity.incidents');
    Route::post('/activite-securite/incidents/cloudflare/importer', [\App\Http\Controllers\Admin\TrafficIncidentController::class, 'import'])
        ->middleware('throttle:5,1,admin.cloudflare.import:')->name('admin.security-activity.cloudflare.import');
    Route::post('/activite-securite/incidents/cloudflare/{event}/examiner', [\App\Http\Controllers\Admin\TrafficIncidentController::class, 'reviewCloudflare'])
        ->whereNumber('event')->middleware('throttle:30,1,admin.cloudflare.review:')->name('admin.security-activity.cloudflare.review');
    Route::post('/activite-securite/incidents/{window}/examiner', [\App\Http\Controllers\Admin\TrafficIncidentController::class, 'review'])
        ->whereNumber('window')->middleware('throttle:30,1,admin.incident.review:')->name('admin.security-activity.review');
    Route::post('/activite-securite/alertes', [\App\Http\Controllers\Admin\AccountSecurityController::class, 'notifications'])
        ->middleware('throttle:15,1,admin.security-activity.notifications:')->name('admin.security-activity.notifications');
    Route::post('/activite-securite/notifications', \App\Http\Controllers\Admin\SecurityPushController::class)
        ->middleware('throttle:8,1,admin.security-activity.push:')->name('admin.security-activity.push');
    Route::post('/activite-securite/rechercher-compte', [\App\Http\Controllers\Admin\AccountSecurityController::class, 'lookup'])
        ->middleware('throttle:30,1,admin.security-activity.lookup:')->name('admin.security-activity.lookup');
    // Santé du flux par territoire, en lecture seule.
    Route::get('/feed-sante', \App\Http\Controllers\Admin\FeedHealthController::class)->name('admin.feed-health');
    Route::get('/emails', [\App\Http\Controllers\Admin\ManagedEmailController::class, 'index'])->name('admin.emails.index');
    Route::get('/emails/create', [\App\Http\Controllers\Admin\ManagedEmailController::class, 'create'])->name('admin.emails.create');
    Route::post('/emails', [\App\Http\Controllers\Admin\ManagedEmailController::class, 'store'])->name('admin.emails.store');
    Route::post('/emails/send-draft-reminders', [\App\Http\Controllers\Admin\ManagedEmailController::class, 'sendDraftReminders'])
        ->name('admin.emails.send-draft-reminders');
    Route::get('/emails/{managedEmail}', [\App\Http\Controllers\Admin\ManagedEmailController::class, 'show'])->name('admin.emails.show');
    Route::get('/emails/{managedEmail}/preview', [\App\Http\Controllers\Admin\ManagedEmailController::class, 'preview'])->name('admin.emails.preview');
    Route::put('/emails/{managedEmail}', [\App\Http\Controllers\Admin\ManagedEmailController::class, 'update'])->name('admin.emails.update');
    Route::post('/emails/{managedEmail}/approve', [\App\Http\Controllers\Admin\ManagedEmailController::class, 'approve'])->name('admin.emails.approve');
    Route::post('/emails/{managedEmail}/cancel', [\App\Http\Controllers\Admin\ManagedEmailController::class, 'cancel'])->name('admin.emails.cancel');
    Route::post('/emails/lots/{batch}/approve', [\App\Http\Controllers\Admin\ManagedEmailController::class, 'approveBatch'])
        ->whereUuid('batch')->name('admin.emails.batch.approve');
    Route::post('/emails/lots/{batch}/cancel', [\App\Http\Controllers\Admin\ManagedEmailController::class, 'cancelBatch'])
        ->whereUuid('batch')->name('admin.emails.batch.cancel');

    // Gestion des utilisateurs
    Route::get('/users', [AdminController::class, 'users'])->name('admin.users');
    Route::get('/users/{id}', [AdminController::class, 'showUser'])->name('admin.users.show');
    Route::put('/users/{id}', [AdminController::class, 'updateUser'])->name('admin.users.update');
    Route::delete('/users/{id}', [AdminController::class, 'deleteUser'])->name('admin.users.delete');

    // Gestion des annonces
    Route::get('/ads', [AdminController::class, 'ads'])->name('admin.ads');
    Route::get('/ads/{id}', [AdminController::class, 'showAd'])->name('admin.ads.show');
    Route::put('/ads/{id}', [AdminController::class, 'updateAd'])->name('admin.ads.update');
    Route::delete('/ads/{id}', [AdminController::class, 'deleteAd'])->name('admin.ads.delete');

    // Gestion des boosts / urgents
    Route::get('/boosts', [AdminController::class, 'boosts'])->name('admin.boosts');
    Route::post('/ads/{id}/grant-boost', [AdminController::class, 'grantBoost'])->name('admin.ads.grant-boost');
    Route::post('/ads/{id}/grant-urgent', [AdminController::class, 'grantUrgent'])->name('admin.ads.grant-urgent');
    Route::post('/ads/{id}/revoke-boost', [AdminController::class, 'revokeBoost'])->name('admin.ads.revoke-boost');
    Route::post('/ads/{id}/revoke-urgent', [AdminController::class, 'revokeUrgent'])->name('admin.ads.revoke-urgent');

    // Comptes supprimés
    Route::get('/deleted-accounts', [AdminController::class, 'deletedAccounts'])->name('admin.deleted-accounts');
    Route::post('/deleted-accounts/{id}/restore', [AdminController::class, 'restoreAccount'])->name('admin.accounts.restore');
    Route::delete('/deleted-accounts/{id}/force', [AdminController::class, 'forceDeleteAccount'])->name('admin.accounts.force-delete');

    // Adresses interdites de réinscription
    Route::get('/blocked-emails', [BlockedEmailController::class, 'index'])->name('admin.blocked-emails.index');
    Route::post('/blocked-emails', [BlockedEmailController::class, 'store'])->name('admin.blocked-emails.store');
    Route::post('/deleted-accounts/{id}/block-email', [BlockedEmailController::class, 'storeFromDeletedAccount'])->name('admin.blocked-emails.from-deleted-account');
    Route::delete('/blocked-emails/{blockedEmail}', [BlockedEmailController::class, 'destroy'])->name('admin.blocked-emails.destroy');

    // Gestion des abonnements
    Route::view('/premium/accorder', 'admin.subscriptions.grant')->name('admin.premium.create');
    Route::get('/subscriptions', [AdminController::class, 'subscriptions'])->name('admin.subscriptions');
    Route::put('/subscriptions/provider-plans', [AdminController::class, 'updateProviderSubscriptionPlans'])->name('admin.subscriptions.provider-plans.update');
    Route::post('/subscriptions/provider/grant', [AdminController::class, 'grantProviderSubscription'])->name('admin.subscriptions.provider.grant');
    Route::post('/subscriptions/provider/{proSubscription}/suspend', [AdminController::class, 'suspendProviderSubscription'])->name('admin.subscriptions.provider.suspend');
    Route::post('/subscriptions/provider/{proSubscription}/resume', [AdminController::class, 'resumeProviderSubscription'])->name('admin.subscriptions.provider.resume');
    Route::post('/subscriptions/provider/{proSubscription}/cancel', [AdminController::class, 'cancelProviderSubscription'])->name('admin.subscriptions.provider.cancel');
    Route::post('/subscriptions/provider/{proSubscription}/end-at-period-end', [AdminController::class, 'endProviderSubscriptionAtPeriodEnd'])->name('admin.subscriptions.provider.end-at-period-end');
    Route::post('/subscriptions/provider/{proSubscription}/resume-renewal', [AdminController::class, 'resumeProviderSubscriptionRenewal'])->name('admin.subscriptions.provider.resume-renewal');
    Route::post('/subscriptions/provider/{proSubscription}/extend-grace', [AdminController::class, 'extendProviderSubscriptionGrace'])->name('admin.subscriptions.provider.extend-grace');
    Route::post('/subscriptions/provider/{proSubscription}/retry-payment', [AdminController::class, 'retryProviderSubscriptionPayment'])->name('admin.subscriptions.provider.retry-payment');
    Route::put('/subscriptions/{id}', [AdminController::class, 'updateSubscription'])->name('admin.subscriptions.update');
    Route::post('/subscriptions/{id}/suspend', [AdminController::class, 'suspendSubscription'])->name('admin.subscriptions.suspend');
    Route::post('/subscriptions/{id}/cancel', [AdminController::class, 'cancelSubscription'])->name('admin.subscriptions.cancel');

    // Suivi et réconciliation des paiements Stripe
    Route::get('/payments', [PaymentReconciliationController::class, 'index'])->name('admin.payments.index');
    Route::post('/payments/webhooks/{stripeWebhookEvent}/retry', [PaymentReconciliationController::class, 'retry'])
        ->name('admin.payments.webhooks.retry');

    // Statistiques
    Route::get('/stats', [AdminController::class, 'stats'])->name('admin.stats');
    Route::get('/usage', UsageDashboardController::class)->name('admin.usage');
    Route::get('/outils', \App\Http\Controllers\Admin\ToolUsageReportController::class)->name('admin.tools');
    Route::post('/outils/reinitialiser', [\App\Http\Controllers\Admin\ToolUsageReportController::class, 'reset'])
        ->middleware('throttle:6,1,admin-tools-reset:')->name('admin.tools.reset');
    Route::get('/campagnes', \App\Http\Controllers\Admin\CampaignReportController::class)->name('admin.campaigns');
    Route::get('/visibilite', \App\Http\Controllers\Admin\VisibilityReportController::class)->name('admin.visibility');

    // Paramètres
    Route::get('/settings', [AdminController::class, 'settings'])->name('admin.settings');
    Route::post('/settings/general', [AdminController::class, 'updateSettingsGeneral'])->name('admin.settings.general');
    Route::post('/settings/catalog', [AdminController::class, 'updateSettingsCatalog'])->name('admin.settings.catalog');
    Route::post('/settings/legal', [AdminController::class, 'updateSettingsLegal'])->name('admin.settings.legal');
    Route::post('/settings/pro-subscriptions', [AdminController::class, 'updateSettingsProSubscriptions'])->name('admin.settings.pro-subscriptions');
    Route::post('/settings/points', [AdminController::class, 'updateSettingsPoints'])->name('admin.settings.points');
    Route::post('/settings/email', [AdminController::class, 'updateSettingsEmail'])->name('admin.settings.email');
    Route::post('/settings/email/test', [AdminController::class, 'sendTestEmail'])->name('admin.settings.email.test');
    Route::post('/settings/security', [AdminController::class, 'updateSettingsSecurity'])->name('admin.settings.security');
    Route::post('/settings/system', [AdminController::class, 'updateSettingsSystem'])->name('admin.settings.system');

    // Gestion des administrateurs (réservé à l'admin principal)
    Route::get('/admins', [AdminController::class, 'admins'])->name('admin.admins');
    Route::post('/admins/{id}/promote', [AdminController::class, 'promoteToAdmin'])->name('admin.admins.promote');
    Route::post('/admins/{id}/revoke', [AdminController::class, 'revokeAdmin'])->name('admin.admins.revoke');
    Route::put('/admins/{id}/privileges', [AdminController::class, 'updateAdminPrivileges'])->name('admin.admins.privileges');

    // Gestion des vérifications de profil
    Route::get('/verifications', [AdminController::class, 'verifications'])->name('admin.verifications');
    Route::get('/verifications/{id}', [AdminController::class, 'showVerification'])->name('admin.verifications.show');
    Route::post('/verifications/{id}/approve', [AdminController::class, 'approveVerification'])->name('admin.verifications.approve');
    Route::post('/verifications/{id}/reject', [AdminController::class, 'rejectVerification'])->name('admin.verifications.reject');
    Route::post('/verifications/{id}/review-documents', [AdminController::class, 'reviewDocuments'])->name('admin.verifications.review-documents');
    Route::post('/verifications/{id}/return', [AdminController::class, 'returnVerification'])->name('admin.verifications.return');

    // Gestion des publicités
    Route::get('/advertisements', [AdminController::class, 'advertisements'])->name('admin.advertisements');
    Route::get('/advertisements/create', [AdminController::class, 'createAdvertisement'])->name('admin.advertisements.create');
    Route::post('/advertisements', [AdminController::class, 'storeAdvertisement'])->name('admin.advertisements.store');
    Route::get('/advertisements/{id}/edit', [AdminController::class, 'editAdvertisement'])->name('admin.advertisements.edit');
    Route::put('/advertisements/{id}', [AdminController::class, 'updateAdvertisement'])->name('admin.advertisements.update');
    Route::delete('/advertisements/{id}', [AdminController::class, 'deleteAdvertisement'])->name('admin.advertisements.delete');
    Route::post('/advertisements/{id}/toggle', [AdminController::class, 'toggleAdvertisement'])->name('admin.advertisements.toggle');

    // Gestion des signalements
    Route::get('/reports', [AdminController::class, 'reports'])->name('admin.reports');
    Route::get('/reports/{id}', [AdminController::class, 'showReport'])->name('admin.reports.show');
    Route::post('/reports/{id}/resolve', [AdminController::class, 'resolveReport'])->name('admin.reports.resolve');
    Route::post('/reports/{id}/dismiss', [AdminController::class, 'dismissReport'])->name('admin.reports.dismiss');
    Route::delete('/reports/{id}', [AdminController::class, 'deleteReport'])->name('admin.reports.delete');

    // Gestion des messages de contact
    Route::get('/contact-messages', [AdminController::class, 'contactMessages'])->name('admin.contact-messages');
    Route::get('/contact-messages/{id}', [AdminController::class, 'showContactMessage'])->name('admin.contact-messages.show');
    Route::post('/contact-messages/{id}/reply', [AdminController::class, 'replyContactMessage'])->name('admin.contact-messages.reply');
    Route::post('/contact-messages/{id}/status', [AdminController::class, 'updateContactMessageStatus'])->name('admin.contact-messages.status');
    Route::delete('/contact-messages/{id}', [AdminController::class, 'deleteContactMessage'])->name('admin.contact-messages.delete');

    // Gestion des commandes securisees / litiges
    Route::get('/service-orders', [AdminServiceOrderController::class, 'index'])->name('admin.service-orders.index');
    Route::post('/service-orders/{serviceOrder}/release', [AdminServiceOrderController::class, 'release'])->name('admin.service-orders.release');
    Route::post('/service-orders/{serviceOrder}/refund', [AdminServiceOrderController::class, 'refund'])->name('admin.service-orders.refund');
    Route::post('/service-orders/{serviceOrder}/close-unreachable', [AdminServiceOrderController::class, 'closeUnreachable'])->name('admin.service-orders.close-unreachable');

    // Conditions d'utilisation : publier une version et suivre son acceptation
    Route::get('/conditions-utilisation', [\App\Http\Controllers\Admin\AdminTermsController::class, 'index'])->name('admin.terms.index');
    Route::post('/conditions-utilisation', [\App\Http\Controllers\Admin\AdminTermsController::class, 'publish'])->name('admin.terms.publish');
    Route::post('/conditions-utilisation/suspension', [\App\Http\Controllers\Admin\AdminTermsController::class, 'pause'])->name('admin.terms.pause');
});

// Diagnostic boost (admin uniquement) - TEMPORAIRE
Route::get('/boost-diagnostic', function () {
    if (! Auth::check() || (Auth::user()->role ?? '') !== 'admin') {
        abort(403);
    }

    $email = request('email', 'fatima.abdou009@gmail.com');
    $user = \App\Models\User::where('email', $email)->first();
    if (! $user) {
        return response()->json(['error' => 'User not found: '.$email]);
    }

    $userData = [
        'id' => $user->id,
        'name' => $user->name,
        'email' => $user->email,
        'plan' => $user->plan,
        'subscription_end' => $user->subscription_end,
        'user_type' => $user->user_type,
        'is_service_provider' => $user->is_service_provider ?? false,
    ];

    $ads = \App\Models\Ad::where('user_id', $user->id)->get()->map(function ($a) {
        return [
            'id' => $a->id,
            'title' => $a->title,
            'status' => $a->status,
            'is_boosted' => $a->is_boosted,
            'boost_end' => $a->boost_end ? $a->boost_end->toDateTimeString() : null,
            'boost_end_is_future' => $a->boost_end ? $a->boost_end->isFuture() : false,
            'boost_type' => $a->boost_type,
            'is_urgent' => $a->is_urgent,
            'urgent_until' => $a->urgent_until ? $a->urgent_until->toDateTimeString() : null,
            'visibility' => $a->visibility,
            'service_type' => $a->service_type,
            'latitude' => $a->latitude,
            'longitude' => $a->longitude,
            'created_at' => $a->created_at->toDateTimeString(),
        ];
    });

    // Simulate feed query for this user's ads
    $feedQuery = \App\Models\Ad::where('status', 'active')
        ->where(function ($q) {
            $q->where(function ($q2) {
                $q2->where('is_boosted', true)->where('boost_end', '>', now());
            })
                ->orWhereHas('user', function ($q3) {
                    $q3->whereNotNull('plan')
                        ->where('plan', '!=', '')
                        ->where('plan', '!=', 'free')
                        ->where(function ($q4) {
                            $q4->whereNull('subscription_end')
                                ->orWhere('subscription_end', '>', now());
                        });
                });
        })
        ->where('user_id', $user->id)
        ->get();

    $feedMatchIds = $feedQuery->pluck('id')->toArray();

    // Total feed count
    $totalFeed = \App\Models\Ad::where('status', 'active')
        ->where(function ($q) {
            $q->where(function ($q2) {
                $q2->where('is_boosted', true)->where('boost_end', '>', now());
            })
                ->orWhereHas('user', function ($q3) {
                    $q3->whereNotNull('plan')
                        ->where('plan', '!=', '')
                        ->where('plan', '!=', 'free')
                        ->where(function ($q4) {
                            $q4->whereNull('subscription_end')
                                ->orWhere('subscription_end', '>', now());
                        });
                });
        })->count();

    return response()->json([
        'now' => now()->toDateTimeString(),
        'timezone' => config('app.timezone'),
        'user' => $userData,
        'ads' => $ads,
        'ads_matching_feed_query' => $feedMatchIds,
        'total_feed_ads' => $totalFeed,
    ], 200, [], JSON_PRETTY_PRINT);
})->middleware(['auth', 'admin']);

// Diagnostic de stockage (admin uniquement)
Route::get('/storage-diagnostic', function () {
    if (! Auth::check() || (Auth::user()->role ?? '') !== 'admin') {
        abort(403);
    }

    $defaultDisk = config('filesystems.default', 'public');
    $disk = \Illuminate\Support\Facades\Storage::disk($defaultDisk);
    $driver = config('filesystems.disks.'.$defaultDisk.'.driver');
    $url = config('filesystems.disks.'.$defaultDisk.'.url');

    $results = [
        'default_disk' => $defaultDisk,
        'disk_driver' => $driver,
        'disk_url' => $url,
        'env_FILESYSTEM_DISK' => config('filesystems.default'),
        'env_AWS_URL' => config('filesystems.disks.s3.url'),
        'env_AWS_ENDPOINT' => config('filesystems.disks.s3.endpoint') ? '***set***' : 'NOT SET',
        'env_AWS_ACCESS_KEY_ID' => config('filesystems.disks.s3.key') ? '***set***' : 'NOT SET',
    ];

    try {
        $testFile = '_diagnostic_test_'.time().'.txt';
        $disk->put($testFile, 'test-'.now());
        $results['write_test'] = 'OK';
        $results['file_url'] = $disk->url($testFile);
        $content = $disk->get($testFile);
        $results['read_test'] = $content ? 'OK' : 'FAILED';
        $disk->delete($testFile);
        $results['delete_test'] = 'OK';
    } catch (\Exception $e) {
        $results['storage_error'] = $e->getMessage();
    }

    return response()->json($results, 200, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
})->middleware(['auth', 'admin']);

// Route de secours pour les images (disque local uniquement)
// Quand FILESYSTEM_DISK=s3, les images sont servies directement par R2/S3.
Route::get('storage/{path}', function ($path) {
    // Sécurité : empêcher la traversée de répertoire
    if (str_contains($path, '..')) {
        abort(403);
    }

    $defaultDisk = config('filesystems.default', 'public');
    $defaultDriver = config('filesystems.disks.'.$defaultDisk.'.driver', 'local');

    // Si le disque par défaut est S3, rediriger vers l'URL S3
    if ($defaultDriver === 's3') {
        return redirect(\Illuminate\Support\Facades\Storage::disk($defaultDisk)->url($path));
    }

    $filePath = storage_path('app/public/'.$path);
    if (! file_exists($filePath)) {
        abort(404);
    }

    return response()->file($filePath);
})->where('path', '.*');

// Pages légales
Route::get('/mentions-legales', function () {
    return view('legal.mentions');
})->name('legal.mentions');

Route::get('/conditions-utilisation', function () {
    return view('legal.terms');
})->name('legal.terms');

Route::get('/politique-confidentialite', function () {
    return view('legal.privacy');
})->name('legal.privacy');

Route::get('/politique-cookies', function () {
    return view('legal.cookies');
})->name('legal.cookies');

Route::get('/regles-marketplace', function () {
    return view('legal.platform-rules');
})->name('legal.platform-rules');

// Acceptation d'une nouvelle version des conditions par un membre connecté.
Route::middleware('auth')->group(function () {
    Route::get('/conditions-utilisation/accepter', [\App\Http\Controllers\TermsAcceptanceController::class, 'show'])->name('terms.accept.show');
    Route::post('/conditions-utilisation/accepter', [\App\Http\Controllers\TermsAcceptanceController::class, 'store'])->name('terms.accept.store');
});

Route::get('/conditions-espace-pro', function () {
    return view('legal.pro-terms');
})->name('legal.pro-terms');
