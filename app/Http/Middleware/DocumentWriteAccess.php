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
        $pro = $request->routeIs('pro.quotes.*', 'pro.invoices.*', 'pro.quote-templates.*', 'pro.einvoices.*');
        $write = $pro
            ? (! $request->isMethodSafe() || $request->routeIs('*.create', '*.edit'))
            : $request->routeIs('pro.clients.attach-document', 'tool-documents.store', 'tool-documents.draft', 'tool-documents.track',
                'tool-documents.activate', 'tool-documents.trial', 'tool-documents.edit');
        if ($write && DocumentAccess::for($request->user())['readonly']) {
            if ($request->routeIs('pro.einvoices.partner.disconnect') || $this->settlesExistingInvoice($request)
                || ($request->routeIs('pro.invoices.reminder') && in_array($request->input('enabled'), [0,'0',false],true))) {
                return $next($request);
            }
            $notice = ! empty(DocumentAccess::for($request->user())['pilot'])
                ? 'Votre accès pilote est terminé ou suspendu. Vos documents restent consultables.'
                : 'Votre essai de 7 jours est terminé. Vos devis et factures restent disponibles en lecture seule.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $notice], 403);
            }
            $target = PlatformFeatures::proSubscriptionsEnabled() ? 'pro.subscription' : 'pro.dashboard';

            return redirect()->route($target)->with('warning', $notice);
        }

        return $next($request);
    }

    private function settlesExistingInvoice(Request $request): bool
    {
        if ($request->routeIs('tool-documents.track')) {
            $document = $request->route('document');

            return $document instanceof \App\Models\ToolDocument && $document->user_id === $request->user()->id
                && $document->kind === 'invoice' && $document->canDownload()
                && isset($document->payload['automatic_number'], $document->payload['number']);
        }
        $payment = $request->routeIs('pro.invoices.status') && $request->input('status') === 'paid';
        if (! $payment && ! $request->routeIs('pro.invoices.credit-note')) {
            return false;
        }
        $invoice = $request->user()->proInvoices()->whereNotNull('finalized_at')->find($request->route('id'));

        return $invoice && ($payment ? $invoice->canRecordPayment() : $invoice->canBeCredited());
    }
}
