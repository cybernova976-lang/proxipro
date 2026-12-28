<?php

namespace App\Support;

use App\Models\User;

final class AdminAccess
{
    // The first route in each group is also its read-only entry point.
    // Unlisted operations (including diagnostics, exports and payments) are principal-only.
    private const ROUTES = [
        'view_stats' => ['admin.stats', 'admin.usage', 'admin.tools', 'admin.campaigns', 'admin.visibility'],
        'view_security_activity' => ['admin.security-activity', 'admin.security-activity.journal', 'admin.security-activity.lookup', 'admin.security-activity.incidents'],
        'manage_users' => [
            'admin.users', 'admin.users.show', 'admin.users.update', 'admin.users.delete',
            'admin.verifications', 'admin.verifications.show', 'admin.verifications.approve',
            'admin.verifications.reject', 'admin.verifications.review-documents', 'admin.verifications.return',
            'admin.blocked-emails.index', 'admin.blocked-emails.store', 'admin.blocked-emails.destroy',
            'admin.blocked-emails.from-deleted-account',
        ],
        'manage_ads' => ['admin.ads', 'admin.ads.show', 'admin.ads.update', 'admin.ads.delete'],
        'manage_subscriptions' => [
            'admin.subscriptions', 'admin.subscriptions.update', 'admin.subscriptions.suspend', 'admin.subscriptions.cancel',
            'admin.subscriptions.provider-plans.update', 'admin.subscriptions.provider.suspend', 'admin.subscriptions.provider.resume',
            'admin.subscriptions.provider.cancel', 'admin.subscriptions.provider.end-at-period-end', 'admin.subscriptions.provider.resume-renewal',
            'admin.subscriptions.provider.extend-grace', 'admin.subscriptions.provider.retry-payment',
        ],
        'grant_premium' => ['admin.premium.create', 'admin.subscriptions.provider.grant'],
        'view_deleted' => ['admin.deleted-accounts'],
        'restore_accounts' => ['admin.deleted-accounts', 'admin.accounts.restore'],
        'manage_settings' => [
            'admin.settings', 'admin.settings.general', 'admin.settings.catalog', 'admin.settings.legal',
            'admin.settings.pro-subscriptions', 'admin.settings.points', 'admin.settings.email',
            'admin.settings.email.test', 'admin.settings.security', 'admin.settings.system',
        ],
    ];

    public static function allows(User $user, ?string $route): bool
    {
        if (! $user->isAdmin()) {
            return false;
        }
        if ($user->isPrincipalAdmin()) {
            return true;
        }
        foreach (self::ROUTES as $privilege => $routes) {
            if (in_array($route, $routes, true) && $user->hasAdminPrivilege($privilege)) {
                return true;
            }
        }

        return false;
    }

    public static function home(User $user): ?string
    {
        if (! $user->isAdmin()) {
            return null;
        }
        if ($user->isPrincipalAdmin()) {
            return 'admin.dashboard';
        }
        foreach (self::ROUTES as $privilege => $routes) {
            if ($user->hasAdminPrivilege($privilege)) {
                return $routes[0];
            }
        }

        return null;
    }
}
