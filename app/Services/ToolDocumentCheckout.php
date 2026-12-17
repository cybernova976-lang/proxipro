<?php

namespace App\Services;

use App\Models\ToolDocument;
use App\Models\Transaction;
use App\Support\StripeSessionData as Checkout;
use DomainException;
use Illuminate\Support\Facades\DB;
use Stripe\StripeClient;

class ToolDocumentCheckout
{
    public const TYPE = 'tool_document_pdf';

    protected function createSession(array $params, string $key): object
    {
        return $this->client()->checkout->sessions->create($params, ['idempotency_key' => $key]);
    }

    protected function retrieveSession(string $id): object
    {
        return $this->client()->checkout->sessions->retrieve($id);
    }

    private function client(): StripeClient
    {
        $key = (string) config('services.stripe.secret');
        if (! $key || (app()->isProduction() && ! str_contains($key, '_live_'))) {
            throw new DomainException('Paiement indisponible.');
        }

        return new StripeClient($key);
    }

    /** Serialize double-clicks and reuse the still payable Stripe session after cancellation. */
    public function start(ToolDocument $document, int $userId): ?string
    {
        return DB::transaction(function () use ($document, $userId) {
            $locked = ToolDocument::where('user_id', $userId)->lockForUpdate()->findOrFail($document->id);
            if ($locked->is_draft) {
                throw new DomainException('Brouillon incomplet.');
            }
            if ($locked->canDownload()) {
                return null;
            }

            $previous = $locked->stripe_session_id;
            if ($previous) {
                $session = $this->retrieveSession($previous);
                if (Checkout::isPaid($session)) {
                    $this->fulfill($session);

                    return null;
                }
                if ($session->status === 'open') {
                    return $session->url;
                }
                if ($session->status !== 'expired') {
                    throw new DomainException('Confirmation en attente.');
                }
            }

            $label = $locked->kind === 'quote' ? 'Devis' : 'Facture';
            $session = $this->createSession([
                'mode' => 'payment',
                'payment_method_types' => ['card'],
                'client_reference_id' => $locked->id,
                'metadata' => ['type' => self::TYPE, 'document_id' => $locked->id, 'user_id' => (string) $userId],
                'line_items' => [[
                    'price_data' => [
                        'currency' => 'eur', 'unit_amount' => ToolDocument::PRICE,
                        'product_data' => ['name' => $label.' PDF · Prokejem Outils'],
                    ],
                    'quantity' => 1,
                ]],
                'success_url' => route('tool-documents.success', $locked).'?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => route('tool-documents.show', $locked).'?annule=1',
            ], 'pdf-'.$locked->id.'-'.hash('sha256', $previous ?? 'initial'));
            $locked->stripe_session_id = $session->id;
            $locked->save();

            return $session->url;
        });
    }

    public function confirm(ToolDocument $document, string $id): bool
    {
        if (! $id || $document->stripe_session_id !== $id) {
            return false;
        }

        $session = $this->retrieveSession($id);

        return Checkout::id($session) === $id && $this->fulfill($session) === 'processed';
    }

    /** Only a signed webhook or Stripe's server-side lookup reaches this method. */
    public function fulfill(object|array $session): string
    {
        $meta = Checkout::metadata($session);
        $sessionId = Checkout::id($session);
        if (! $sessionId || ($meta['type'] ?? null) !== self::TYPE || ! Checkout::isPaid($session)
            || Checkout::value($session, 'mode') !== 'payment'
            || Checkout::value($session, 'status') !== 'complete'
            || Checkout::amountTotal($session) !== ToolDocument::PRICE || Checkout::currency($session) !== 'eur'
            || (app()->isProduction() && Checkout::value($session, 'livemode') !== true)) {
            return 'ignored';
        }

        return DB::transaction(function () use ($meta, $session, $sessionId) {
            $doc = ToolDocument::where('stripe_session_id', $sessionId)->lockForUpdate()->first();
            if (! $doc || $doc->is_draft || ! $doc->user_id || $doc->is_free || $doc->id !== ($meta['document_id'] ?? null)
                || $doc->id !== Checkout::value($session, 'client_reference_id')
                || (string) $doc->user_id !== (string) ($meta['user_id'] ?? '')) {
                return 'ignored';
            }
            if (! $doc->paid_at) {
                Transaction::create([
                    'user_id' => $doc->user_id, 'type' => 'DOCUMENT_PDF',
                    'amount' => ToolDocument::PRICE / 100, 'status' => 'completed',
                    'description' => $doc->kind === 'quote' ? 'Devis PDF' : 'Facture PDF',
                    'stripe_session_id' => $sessionId, 'metadata' => ['document_id' => $doc->id],
                ]);
                $doc->issueNumber();
                $doc->paid_at = now();
                $doc->save();
            }

            return 'processed';
        }, 3);
    }
}
