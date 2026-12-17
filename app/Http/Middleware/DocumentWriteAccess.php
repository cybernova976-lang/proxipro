<?php

namespace App\Http\Middleware;

use App\Services\DocumentAccess;
use App\Support\PlatformFeatures;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class DocumentWriteAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()) {
            return $next($request);
        }
        $pro = $request->routeIs('pro.quotes.*', 'pro.invoices.*', 'pro.quote-templates.*');
        $write = $pro
            ? (! $request->isMethodSafe() || $request->routeIs('*.create', '*.edit'))
            : $request->routeIs('tool-documents.store', 'tool-documents.draft', 'tool-documents.track',
                'tool-documents.activate', 'tool-documents.trial', 'tool-documents.edit');
        if ($write && DocumentAccess::for($request->user())['readonly']) {
            $notice = 'Votre essai de 7 jours est terminé. Vos devis et factures restent disponibles en lecture seule.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $notice], 403);
            }
            $target = PlatformFeatures::proSubscriptionsEnabled() ? 'pro.subscription' : 'pro.dashboard';

            return redirect()->route($target)->with('warning', $notice);
        }

        return $next($request);
    }
}
