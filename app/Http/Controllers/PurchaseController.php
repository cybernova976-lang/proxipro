<?php

namespace App\Http\Controllers;

use App\Models\ElectronicDocument as Document;
use App\Models\User;
use App\Services\DocumentAccess;
use App\Services\ProfessionalArchive;
use App\Services\PurchaseAlerts;
use App\Services\EInvoicing\Archive;
use App\Services\EInvoicing\InvoiceBundle;
use App\Services\EInvoicing\PartnerAccess;
use App\Services\EInvoicing\PurchaseLedger as Ledger;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class PurchaseController extends Controller
{
    private function screen(User $user, string $view, array $data)
    {
        $access = DocumentAccess::for($user);

        return response()->view('pro.einvoices.'.$view, $data + [
            'access' => $access, 'readonly' => $access['readonly'],
            'ready' => PartnerAccess::ready($user, PartnerAccess::link($user)),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'state' => ['nullable', Rule::in(array_keys(Ledger::STATES))],
            'category' => ['nullable', Rule::in(array_keys(Ledger::CATEGORIES))],
            'month' => 'nullable|date_format:Y-m',
        ]);
    }

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $rows = Ledger::rows($request->user(), $filters);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $items = (new LengthAwarePaginator($rows->forPage($page, 15), $rows->count(), 15, $page,
            ['path' => $request->url()]))->appends($filters);
        $open = $rows->whereIn('state', ['late', 'soon', 'open', 'undated']);
        $euros = $open->where('meta.currency', 'EUR');
        $totals = [
            'open' => $euros->sum('balance'), 'late' => $euros->where('state', 'late')->sum('balance'),
            'soon' => $euros->where('state', 'soon')->sum('balance'), 'foreign' => $open->count() - $euros->count(),
            'review' => $rows->where('state', 'review')->count(),
        ];

        return $this->screen($request->user(), 'purchases', compact('items', 'totals', 'filters'));
    }

    public function csv(Request $request)
    {
        $rows = Ledger::rows($request->user(), $this->filters($request));

        return response()->streamDownload(fn () => Ledger::csv($rows), 'achats-'.today()->toDateString().'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function store(Request $request, Archive $archive)
    {
        $money = ['required', 'string', 'regex:/^\d{1,10}([,.]\d{1,2})?$/D'];
        $data = $request->validate([
            'pdf' => 'required|file|max:5120|mimetypes:application/pdf',
            'supplier' => 'required|string|max:160', 'number' => 'required|string|max:80',
            'issued' => 'required|date_format:Y-m-d', 'due' => 'nullable|date_format:Y-m-d|after_or_equal:issued',
            'alert_days' => 'sometimes|integer|in:0,1,3,7,14',
            'total' => $money, 'net' => ['nullable', 'string', $money[2]],
            'balance' => ['nullable', 'string', $money[2]],
            'kind' => 'required|in:380,381', 'group' => ['required', Rule::in(array_keys(Ledger::CATEGORIES))],
        ]);
        $pdf = $request->file('pdf')->get();
        if (! str_starts_with($pdf, '%PDF-') || ! str_contains(substr($pdf, -1024), '%%EOF')) {
            throw ValidationException::withMessages(['pdf' => 'Le PDF semble incomplet. Vérifiez le fichier original.']);
        }
        $total = str_replace(',', '.', $data['total']);
        $net = filled($data['net'] ?? null) ? str_replace(',', '.', $data['net']) : null;
        if ($net !== null && Ledger::cents($net) > Ledger::cents($total)) {
            throw ValidationException::withMessages(['net' => 'Le montant HT dépasse le TTC.']);
        }
        $balance = $data['kind'] === '380' && filled($data['balance'] ?? null) ? str_replace(',', '.', $data['balance']) : null;
        if ($balance !== null && Ledger::cents($balance) > Ledger::cents($total)) {
            throw ValidationException::withMessages(['balance' => 'Le net à payer dépasse le montant TTC.']);
        }
        try {
            DB::transaction(function () use ($request, $data, $archive, $total, $net, $balance, $pdf) {
                $user = $this->writer($request);
                $doc = $archive->purchase($user, [
                    'number' => $data['number'], 'counterparty' => $data['supplier'], 'issue_date' => $data['issued'],
                    'due_date' => $data['due'] ?? null, 'type_code' => $data['kind'], 'total' => $total, 'currency' => 'EUR',
                    'net' => $net, 'vat' => $net === null ? null : number_format((Ledger::cents($total) - Ledger::cents($net)) / 100, 2, '.', ''),
                    'balance' => $balance, 'expense' => ['category' => $data['group']],
                ], $pdf);
                if ($request->integer('alert_days')) {
                    PurchaseAlerts::plan($doc,$request->integer('alert_days'));
                }
                DocumentAccess::begin($user);
            });
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['pdf' => $e->getMessage()]);
        }

        return to_route('pro.einvoices.purchases')->with('success', 'Dépense ajoutée. Le PDF reste privé.');
    }

    private function writer(Request $request): User
    {
        $owner = User::lockForUpdate()->findOrFail($request->user()->id);
        abort_if(DocumentAccess::for($owner)['readonly'], 403);

        return $owner;
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate([
            'group' => ['required', Rule::in(array_keys(Ledger::CATEGORIES))],
            'due' => 'present|nullable|date_format:Y-m-d',
            'alert_days' => 'sometimes|integer|in:0,1,3,7,14',
            'paid' => 'present|nullable|date_format:Y-m-d|before_or_equal:'.CarbonImmutable::today('Europe/Paris')->toDateString(),
            'excluded' => 'sometimes|boolean', 'version' => 'required|integer|min:0',
        ]);
        DB::transaction(function () use ($request, $id, $data) {
            $user = $this->writer($request);
            $doc = Ledger::owned($user)->where('state', '!=', 'replaced')->lockForUpdate()->findOrFail($id, ['id', 'metadata', 'state','scope','direction','remote_id']);
            $meta = $doc->metadata;
            $version = $meta['expense']['version'] ?? 0;
            if ($version !== (int) $data['version']) {
                throw ValidationException::withMessages(['version' => 'Cette dépense a changé entre-temps. Vérifiez les nouvelles valeurs.']);
            }
            $days = $request->integer('alert_days', (int)($meta['expense']['alert_days'] ?? 0));
            $meta['expense'] = ['alerted_for'=>$meta['expense']['alerted_for'] ?? null, 'version' => $version + 1, 'category' => $data['group'], 'due' => $data['due'],
                'paid' => $data['paid'], 'excluded' => $request->boolean('excluded')];
            $doc->update(['metadata' => $meta]);
            PurchaseAlerts::plan($doc,$days);
            Archive::log($doc, 'expense-'.($version + 1), 'expense', $doc->metadata['expense']);
            DocumentAccess::begin($user);
        });

        return back()->with('success', 'Suivi enregistré. Aucun paiement ni message envoyé.');
    }

    public function archives(Request $request)
    {
        $user = $request->user();

        return $this->screen($user, 'archives', [
            'batches' => InvoiceBundle::batches($user),
            'groups' => ProfessionalArchive::inventory($user),
            'uploads' => $user->proDocuments()->latest()->get(['id', 'title', 'name', 'created_at']),
        ]);
    }

    public function copies(Request $request, string $kind, string $first)
    {
        try {
            $path = ProfessionalArchive::bundle($request->user(), $kind, $first);
        } catch (DomainException $e) {
            return to_route('pro.einvoices.archives')->with('error', $e->getMessage());
        }

        return response()->download($path, "prokejem-$kind-$first.zip", [
            'Content-Type' => 'application/zip', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ])->deleteFileAfterSend(true);
    }

    public function download(Request $request, int $batch)
    {
        try {
            $path = InvoiceBundle::create($request->user(), $batch);
        } catch (DomainException $e) {
            return to_route('pro.einvoices.archives')->with('error', $e->getMessage());
        }

        return response()->download($path, 'prokejem-documents-'.$batch.'.zip', [
            'Content-Type' => 'application/zip', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ])->deleteFileAfterSend(true);
    }
}
