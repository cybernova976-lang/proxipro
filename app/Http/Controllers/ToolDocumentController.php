<?php

namespace App\Http\Controllers;

use App\Models\ProInvoice;
use App\Models\ProQuote;
use App\Models\ToolDocument;
use App\Models\User;
use App\Services\DocumentAccess;
use App\Services\ToolDocumentCheckout;
use App\Services\ToolUsage;
use App\Support\CommercialIdentity;
use App\Support\DocumentTotals;
use App\Support\SeoStructuredData;
use App\Support\ToolCatalog;
use App\Support\ToolDocumentInput;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ToolDocumentController extends Controller
{
    private function page(string $view, string $kind, array $context, bool $private = true, int $status = 200): Response
    {
        $tool = 'create-'.$kind;
        $meta = ToolCatalog::PAGES[$tool];
        $response = response()->view('tools.commercial-'.$view, $context + [
            'tool' => $tool, 'meta' => $meta, 'kind' => $kind, 'invoice' => $kind === 'invoice',
            'access' => auth()->check() ? DocumentAccess::for(auth()->user()) : null,
            'privateDocument' => $private,
            'pkStructuredData' => $private ? [] : SeoStructuredData::forTool($tool, $meta, []),
        ], $status);

        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Content-Security-Policy', implode('; ', [
            "default-src 'self'", "script-src 'self'", "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data:", "object-src 'none'", "form-action 'self'",
            "base-uri 'none'", "frame-ancestors 'none'",
        ]));
        if ($private) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }

    public function company(string $siret): Response
    {
        $result = null;
        try {
            $response = \Illuminate\Support\Facades\Http::acceptJson()->connectTimeout(3)->timeout(7)
                ->withoutRedirecting()->get('https://recherche-entreprises.api.gouv.fr/search', ['q' => $siret, 'per_page' => 1]);
            $company = $response->successful() ? $response->json('results.0') : null;
            if (is_array($company) && ($company['siren'] ?? null) === substr($siret, 0, 9)
                && ($company['etat_administratif'] ?? null) === 'A') {
                $office = collect($company['matching_etablissements'] ?? [])->push($company['siege'] ?? [])
                    ->first(fn ($item) => ($item['siret'] ?? null) === $siret);
                if ($office && ($office['etat_administratif'] ?? null) === 'A') {
                    $result = ['name' => $company['nom_complet'] ?? '', 'address' => $company['siege']['adresse'] ?? $office['adresse'] ?? ''];
                }
            }
        } catch (\Illuminate\Http\Client\ConnectionException) {
            // The public directory is optional. Manual entry remains available.
        }

        return response()->json(['company' => $result], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function create(Request $request, string $tool): Response
    {
        $kind = $tool === 'create-invoice' ? 'invoice' : 'quote';
        $user = $request->user();
        $browser = ToolDocument::browser($request);
        $free = $user || ToolDocument::firstAvailable($kind, $browser, null);
        $history = ToolDocument::where('user_id', $user?->id)->where('kind', $kind)->latest('id');
        $recent = $user ? (clone $history)->simplePaginate(8, ['*'], 'historique') : null;
        $today = today();
        $data = CommercialIdentity::defaults($user);
        $data += [
            'date' => $today->toDateString(),
            'items' => [['quantity' => 1, 'tax_rate' => $data['default_rate']]],
            'valid_until' => $today->copy()->addDays(30)->toDateString(), 'due_date' => $today->toDateString(),
            'service_date' => $today->toDateString(), 'payment_terms' => 'Paiement à réception',
            'early_payment_discount' => 'Aucun escompte pour paiement anticipé',
        ];

        return $this->page('form', $kind, compact('data', 'free', 'recent'), false);
    }

    /** Sign-in saves only form fields, never a claim, number, export or checkout. */
    public function draft(Request $request, string $kind, string $action): Response
    {
        $browser = ToolDocument::browser($request);
        $input = $request->post();
        abort_if(strlen(json_encode($input, JSON_THROW_ON_ERROR)) > 100000, 413);
        $keys = array_keys(ToolDocumentInput::validator([], $kind === 'invoice')->getRules());
        $data = Arr::only(array_filter($input, 'is_scalar'), $keys);
        $rows = is_array($input['items'] ?? null) ? $input['items'] : [];
        $data['items'] = array_values(array_map(fn ($row) => Arr::only(array_filter((array) $row, 'is_scalar'),
            ['description', 'quantity', 'unit_price', 'discount_percent', 'tax_rate']), array_slice($rows, 0, 50))) ?: [[]];
        $document = ToolDocument::draft($kind, $browser, $request->user()?->id, $data);

        ToolUsage::document($request, $kind, 'draft');

        return $this->continue($request, $document, $action);
    }

    public function store(Request $request, string $kind): Response
    {
        $browser = ToolDocument::browser($request);
        $userId = $request->user()?->id;
        $input = $request->post();
        $input['date'] = today()->toDateString();
        ToolUsage::document($request, $kind, 'submit');
        $validator = ToolDocumentInput::validator($input, $kind === 'invoice');
        if ($validator->fails()) {
            ToolUsage::document($request, $kind, 'invalid');
            // Do not flash a whole document into a cookie-backed session.
            $data = array_filter($input, 'is_scalar');
            $rows = is_array($input['items'] ?? null) ? $input['items'] : [];
            $data['items'] = array_values(array_map(fn ($row) => array_filter((array) $row, 'is_scalar'),
                array_slice($rows, 0, 50))) ?: [[]];

            return $this->page('form', $kind, [
                'data' => $data, 'problems' => $validator->errors(),
                'free' => $userId || ToolDocument::firstAvailable($kind, $browser, null),
            ], true, 422);
        }

        if ($request->user()) {
            DocumentAccess::begin($request->user(), 'create-'.$kind);
        }
        $document = ToolDocument::prepare($kind, $browser, $userId, ToolDocumentInput::snapshot($validator->validated()),
            is_string($input['draft_id'] ?? null) ? $input['draft_id'] : null);

        if ($document->wasRecentlyCreated || $document->wasChanged(['is_draft', 'is_free'])) {
            ToolUsage::document($request, $kind, $document->is_free ? 'free' : 'preview');
        }

        return redirect()->route('tool-documents.show', $document, 303);
    }

    public function show(Request $request, ToolDocument $document): Response
    {
        abort_unless($document->belongsToVisitor($request), 404);

        if ($document->is_draft) {
            if ($document->user_id && DocumentAccess::for($request->user())['readonly']) {
                return redirect()->to($document->dashboardUrl());
            }

            return redirect()->route('tool-documents.edit', $document);
        }

        return $this->page('result', $document->kind, ['document' => $document, 'data' => $document->payload]);
    }

    public function edit(Request $request, ToolDocument $document): Response
    {
        abort_unless($document->belongsToVisitor($request), 404);
        abort_if($document->canDownload(), 403);

        ToolUsage::document($request, $document->kind, 'edit');
        $data = $document->payload + CommercialIdentity::defaults($request->user());
        $data['date'] = today()->toDateString();
        $free = (bool) $request->user();

        if ($document->is_draft) {
            $data['draft_id'] = $document->id;
        }

        return $this->page('form', $document->kind, compact('data', 'free'));
    }

    public function continue(Request $request, ToolDocument $document, string $action): Response
    {
        abort_unless($document->belongsToVisitor($request), 404);
        if ($request->user()) {
            return redirect()->to(ToolDocument::resume($request, $document->id));
        }

        ToolUsage::beginAuth($request, 'create-'.$document->kind, $action);
        $request->session()->forget(ToolDocument::SIGNUP);
        $request->session()->put(ToolDocument::RESUME, $document->id);

        return redirect()->route($action);
    }

    public function trial(Request $request): Response
    {
        $data = $request->validate(['document' => 'nullable|uuid']);
        $document = isset($data['document'])
            ? ToolDocument::where('user_id', $request->user()->id)->findOrFail($data['document']) : null;
        $started = DocumentAccess::begin($request->user(), $document ? 'create-'.$document->kind : 'landing');

        return redirect()->to($document?->dashboardUrl() ?? route('pro.dashboard'))
            ->with('success', $started ? 'Votre essai de 7 jours est activé. Aucun prélèvement automatique.' : 'Votre accès est déjà actif.');
    }

    public function activate(Request $request, ToolDocument $document): Response
    {
        abort_unless($document->user_id && $document->belongsToVisitor($request) && ! $document->is_draft, 404);
        if (! $document->canDownload()) {
            $data = $document->payload;
            if (($data['date'] ?? '') !== today()->toDateString()
                || ToolDocumentInput::validator($data, $document->kind === 'invoice')->fails()) {
                return redirect()->route('tool-documents.edit', $document)->with('warning', 'Vérifiez les dates et les mentions avant l’émission.');
            }
            DocumentAccess::begin($request->user(), 'create-'.$document->kind);
            $document = ToolDocument::prepare($document->kind, $document->browser_hash, $request->user()->id, $data);
            if ($document->wasChanged('is_free')) {
                ToolUsage::document($request, $document->kind, 'free');
            }
        }

        return redirect()->to($document->dashboardUrl());
    }

    public function success(Request $request, ToolDocument $document, ToolDocumentCheckout $checkout): Response
    {
        if (! $request->user()) {
            $request->session()->put(ToolDocument::RESUME, $document->id);

            return redirect()->route('login');
        }
        abort_unless($document->belongsToVisitor($request), 404);
        $return = redirect()->route('tool-documents.show', $document);
        try {
            if ($document->canDownload() || $checkout->confirm($document, $request->string('session_id')->toString())) {
                return $return;
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $return->with('error', 'Paiement non confirmé. Si vous avez payé, actualisez la page dans un instant avant de réessayer.');
    }

    /** The owner confirms delivery. Buying the PDF is never a customer payment. */
    public function track(Request $request, ToolDocument $document): Response
    {
        $user = $request->user();
        $record = DB::transaction(function () use ($document, $user) {
            $locked = ToolDocument::where('user_id', $user->id)->lockForUpdate()->findOrFail($document->id);
            abort_unless($locked->canDownload() && isset($locked->payload['automatic_number']), 403);
            $query = $locked->kind === 'invoice' ? $user->proInvoices() : $user->proQuotes();
            if ($existing = $query->where('tool_document_id', $locked->id)->first()) {
                return $existing;
            }
            $record = $this->record($locked);
            $record->forceFill([
                'user_id' => $user->id, 'tool_document_id' => $locked->id,
                'status' => 'sent', 'sent_at' => now(), 'reminder_enabled' => false,
            ])->save();

            return $record;
        }, 3);

        if ($record->wasRecentlyCreated) {
            ToolUsage::document($request, $document->kind, 'tracked');
        }

        return redirect()->route($document->kind === 'invoice' ? 'pro.invoices.show' : 'pro.quotes.show', $record);
    }

    private function record(ToolDocument $document): ProInvoice|ProQuote
    {
        $data = $document->payload;
        $invoice = $document->kind === 'invoice';
        $record = $invoice ? new ProInvoice() : new ProQuote();
        $record->fill(Arr::only($data, $record->getFillable()));
        $record->items = DocumentTotals::compute($data['items'], $data['tax_rate'])['items'];
        $record->seller_snapshot = isset($data['automatic_number']) ? CommercialIdentity::snapshot($data) : [
            'name' => $data['seller_name'], 'address' => $data['seller_address'],
            'email' => $data['seller_email'] ?? '', 'phone' => $data['seller_phone'] ?? '',
            'siret' => $data['siret'] ?? '', 'tva_number' => $data['tva_number'] ?? '',
        ];
        $record->created_at = $data['date'];
        $record->status = 'issued';
        if ($invoice) {
            $record->invoice_number = $data['number'];
            $record->finalized_at = $data['date'];
            $record->setRelation('quote', null);
        } else {
            $record->quote_number = $data['number'];
            $record->issued_at = $data['date'];
            $record->is_free = true;
        }

        return $record;
    }

    public function download(Request $request, ToolDocument $document): Response
    {
        abort_unless($document->belongsToVisitor($request), 404);
        abort_unless($document->canDownload(), 403);

        $record = $this->record($document);
        $data = $document->payload;
        $invoice = $document->kind === 'invoice';
        $pdf = Pdf::loadView('pro.'.$document->kind.'-pdf', [
            $document->kind => $record, 'user' => new User(), 'toolExport' => true, 'statusLabel' => 'À régler',
        ])->setPaper('a4');
        $response = $pdf->download(($invoice ? 'facture-' : 'devis-').str($data['number'])->slug().'.pdf');
        ToolUsage::document($request, $document->kind, 'download');
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
