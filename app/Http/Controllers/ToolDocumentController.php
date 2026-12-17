<?php

namespace App\Http\Controllers;

use App\Models\ProInvoice;
use App\Models\ProQuote;
use App\Models\ToolDocument;
use App\Models\User;
use App\Services\ToolDocumentCheckout;
use App\Support\DocumentTotals;
use App\Support\Money;
use App\Support\SeoStructuredData;
use App\Support\ToolCatalog;
use App\Support\ToolDocumentInput;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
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
            'price' => Money::eur(ToolDocument::PRICE / 100), 'privateDocument' => $private,
            'pkStructuredData' => $private ? [] : SeoStructuredData::forTool($tool, $meta, []),
        ], $status);

        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Content-Security-Policy', implode('; ', [
            "default-src 'self'", "script-src 'self'", "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data:", "object-src 'none'", "form-action 'self' https://checkout.stripe.com",
            "base-uri 'none'", "frame-ancestors 'none'",
        ]));
        if ($private) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }

    public function create(Request $request, string $tool): Response
    {
        $kind = $tool === 'create-invoice' ? 'invoice' : 'quote';
        $user = $request->user();
        $browser = ToolDocument::browser($request);
        $free = ToolDocument::firstAvailable($kind, $browser, $user?->id);
        $history = ToolDocument::where('user_id', $user?->id)->where('kind', $kind)->latest('id');
        $recent = $user ? (clone $history)->simplePaginate(8, ['*'], 'historique') : null;
        $today = today();
        $prefix = ($kind === 'invoice' ? 'FAC-' : 'DEV-').$today->year.'-';
        $lastNumber = $user ? ($history->first()?->payload['number'] ?? '') : '';
        $sequence = $free ? 1 : 2;
        if (preg_match('/^'.preg_quote($prefix, '/').'(\d{1,9})$/', $lastNumber, $matches)) {
            $sequence = (int) $matches[1] + 1;
        }
        $data = [
            'date' => $today->toDateString(), 'number' => $prefix.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT),
            'seller_name' => $user?->company_name ?: $user?->name,
            'seller_address' => implode(' ', array_filter([$user?->address, $user?->postal_code, $user?->city])),
            'seller_email' => $user?->email, 'seller_phone' => $user?->phone,
            'siret' => preg_match('/^\d{14}$/', (string) $user?->siret) ? $user->siret : null,
            'tva_number' => $user?->tva_number, 'items' => [['quantity' => 1, 'tax_rate' => 20]],
            'valid_until' => $today->copy()->addDays(30)->toDateString(), 'due_date' => $today->toDateString(),
            'service_date' => $today->toDateString(), 'payment_terms' => 'Paiement à réception',
            'early_payment_discount' => 'Aucun escompte pour paiement anticipé',
        ];

        return $this->page('form', $kind, compact('data', 'free', 'recent'), false);
    }

    public function store(Request $request, string $kind): Response
    {
        $browser = ToolDocument::browser($request);
        $userId = $request->user()?->id;
        $input = $request->post();
        $validator = ToolDocumentInput::validator($input, $kind === 'invoice');
        if ($validator->fails()) {
            // Do not flash a whole document into a cookie-backed session.
            $data = array_filter($input, 'is_scalar');
            $rows = is_array($input['items'] ?? null) ? $input['items'] : [];
            $data['items'] = array_values(array_map(fn ($row) => array_filter((array) $row, 'is_scalar'),
                array_slice($rows, 0, 50))) ?: [[]];

            return $this->page('form', $kind, [
                'data' => $data, 'problems' => $validator->errors(),
                'free' => ToolDocument::firstAvailable($kind, $browser, $userId),
            ], true, 422);
        }

        $document = ToolDocument::prepare($kind, $browser, $userId, ToolDocumentInput::snapshot($validator->validated()));

        return redirect()->route('tool-documents.show', $document, 303);
    }

    public function show(Request $request, ToolDocument $document): Response
    {
        abort_unless($document->belongsToVisitor($request), 404);

        return $this->page('result', $document->kind, ['document' => $document, 'data' => $document->payload]);
    }

    public function edit(Request $request, ToolDocument $document): Response
    {
        abort_unless($document->belongsToVisitor($request), 404);
        abort_if($document->canDownload(), 403);

        return $this->page('form', $document->kind, ['data' => $document->payload, 'free' => false]);
    }

    public function continue(Request $request, ToolDocument $document, string $action): Response
    {
        abort_unless($document->belongsToVisitor($request), 404);
        if ($request->user()) {
            return redirect()->to(ToolDocument::resume($request, $document->id));
        }

        $request->session()->forget(ToolDocument::SIGNUP);
        $request->session()->put(ToolDocument::RESUME, $document->id);

        return redirect()->route($action);
    }

    public function pay(Request $request, ToolDocument $document, ToolDocumentCheckout $checkout): Response
    {
        abort_unless($document->belongsToVisitor($request), 404);
        if (! $document->user_id) {
            $destination = ToolDocument::resume($request, $document->id);
            abort_unless($destination, 404);
            if ($destination !== route('tool-documents.show', $document)) {
                return redirect()->to($destination);
            }
        }
        try {
            $url = $checkout->start($document, $request->user()->id);

            return $url ? redirect()->away($url, 303) : redirect()->route('tool-documents.show', $document);
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('tool-documents.show', $document)
                ->with('error', 'Impossible d’ouvrir le paiement pour le moment. Votre document est conservé. Réessayez dans quelques instants.');
        }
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

    public function download(Request $request, ToolDocument $document): Response
    {
        abort_unless($document->belongsToVisitor($request), 404);
        abort_unless($document->canDownload(), 403);

        // Render the same templates as the Pro area without issuing a record in that account.
        $data = $document->payload;
        $invoice = $document->kind === 'invoice';
        $record = $invoice ? new ProInvoice() : new ProQuote();
        $record->forceFill(Arr::except($data, ['breakdown', 'items']) + [
            'items' => DocumentTotals::compute($data['items'], $data['tax_rate'])['items'],
            'seller_snapshot' => [
                'name' => $data['seller_name'], 'address' => $data['seller_address'],
                'email' => $data['seller_email'] ?? '', 'phone' => $data['seller_phone'] ?? '',
                'siret' => $data['siret'] ?? '', 'tva_number' => $data['tva_number'] ?? '',
            ],
            'created_at' => $data['date'], 'status' => 'issued',
        ]);
        if ($invoice) {
            $record->invoice_number = $data['number'];
            $record->finalized_at = $data['date'];
            $record->setRelation('quote', null);
        } else {
            $record->quote_number = $data['number'];
            $record->is_free = true;
        }

        $pdf = Pdf::loadView('pro.'.$document->kind.'-pdf', [
            $document->kind => $record, 'user' => new User(), 'toolExport' => true, 'statusLabel' => 'À régler',
        ])->setPaper('a4');
        $response = $pdf->download(($invoice ? 'facture-' : 'devis-').str($data['number'])->slug().'.pdf');
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
