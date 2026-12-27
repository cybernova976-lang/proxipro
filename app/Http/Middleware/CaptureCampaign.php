<?php

namespace App\Http\Middleware;

use App\Services\CampaignTracker;
use App\Services\UsageAnalytics;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Retient la campagne de publicité par laquelle le visiteur est arrivé
 * (marques « utm_… » de l'adresse), pour mesurer ce qu'elle rapporte.
 */
class CaptureCampaign
{
    public function __construct(private CampaignTracker $campaigns) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            // Also cover admins already signed in when the filter is deployed.
            if ($request->user()?->isAdmin() && ! $request->cookie(UsageAnalytics::EXCLUSION_COOKIE)) {
                UsageAnalytics::pauseGuestMeasurement($request);
            }
            $this->campaigns->capture($request);
        } catch (Throwable $exception) {
            // La mesure ne doit jamais empêcher une page de s'afficher.
            report($exception);
        }

        $response = $next($request);
        if ($response->isOk() && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            try {
                $this->campaigns->captureReferral($request);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $response;
    }
}
