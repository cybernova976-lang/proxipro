<?php

namespace App\Http\Controllers;

use App\Services\DocumentAccess;
use App\Services\EInvoicing\PurchaseLedger;
use App\Services\FinanceOverview;
use App\Services\InvoiceFollowUpService;
use App\Services\PurchaseAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class FinanceController extends Controller
{
    public function reminders(Request $request, InvoiceFollowUpService $follow)
    {
        $user = $request->user();
        $readonly = DocumentAccess::for($user)['readonly'];
        $premium = $user->hasActiveProSubscription();
        $sales = $user->proInvoices()->whereIn('status', ['sent', 'overdue'])
            ->whereNotNull('due_date')->whereNotNull('sent_to_email')
            ->orderBy('due_date')->orderBy('id')->paginate(12, ['*'], 'sales')->withQueryString();
        $costs = PurchaseLedger::rows($user, [])->whereIn('state', ['soon', 'open'])->values();
        $page = \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPage('costs');
        $costs = (new \Illuminate\Pagination\LengthAwarePaginator($costs->forPage($page, 12), $costs->count(), 12, $page,
            ['path' => $request->url(), 'pageName' => 'costs']))->withQueryString();

        return response()->view('pro.finance.reminders', compact('sales', 'costs', 'premium', 'readonly', 'follow'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function plan(Request $request, int $id)
    {
        $request->validate(['alert_days' => 'required|integer|in:0,1,3,7,14', 'version' => 'required|integer|min:0']);
        $delay = $request->integer('alert_days');
        DB::transaction(function () use ($request, $id, $delay) {
            $user = $request->user();
            $doc = PurchaseLedger::owned($user)->where('state', '!=', 'replaced')->lockForUpdate()
                ->findOrFail($id, ['id', 'metadata', 'state', 'scope', 'direction', 'remote_id', 'purchase_alert_on']);
            abort_if($delay && DocumentAccess::for($user)['readonly'], 403);
            $meta = $doc->metadata;
            $version = $meta['expense']['version'] ?? 0;
            if ($request->integer('version') !== $version) {
                throw \Illuminate\Validation\ValidationException::withMessages(['version' => 'Dépense modifiée. Actualisez la page.']);
            }
            $meta['expense']['version'] = $version + 1;
            $doc->metadata = $meta;
            PurchaseAlerts::plan($doc, $delay);
            if ($delay && ! $doc->purchase_alert_on) {
                throw \Illuminate\Validation\ValidationException::withMessages(['alert_days' => 'Cette échéance a déjà été signalée ou n’est plus à venir.']);
            }
            if ($delay) {
                DocumentAccess::begin($user);
            }
        });

        return back()->with('success', $delay ? 'Rappel enregistré dans Prokejem.' : 'Rappel désactivé.');
    }

    public function index(Request $request, FinanceOverview $overview)
    {
        $today = CarbonImmutable::today('Europe/Paris');
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m', function ($key, $value, $fail) use ($today) {
            if (! is_string($value) || $value < '2000-01' || $value > $today->format('Y-m')) {
                $fail('Choisissez un mois écoulé ou en cours.');
            }
        }]]);
        $end = $today->startOfMonth();
        if (! empty($month['month'])) {
            $end = CarbonImmutable::createFromFormat('!Y-m', $month['month'], 'Europe/Paris');
        }

        return response()->view('pro.finance.index', $overview->for($request->user(), $end))
            ->header('Cache-Control', 'private, no-store');
    }
}
