<?php

namespace App\Models;

use App\Support\ProDocumentNumber;
use App\Support\ToolCatalog;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Private draft or immutable PDF input. Only unlocked documents can enter the Pro register. */
class ToolDocument extends Model
{
    use HasUuids;

    // Reconciliation of payments initiated before subscriptions replaced PDF checkout.
    public const LEGACY_PRICE = 499;
    public const COOKIE = 'pk_document_browser';
    public const RESUME = 'publication.tool_document';
    public const SIGNUP = 'publication.document_signup';
    public const DAYS = 7;

    protected $fillable = ['kind', 'user_id', 'browser_hash', 'fingerprint', 'payload'];
    protected $hidden = ['payload', 'browser_hash', 'fingerprint', 'stripe_session_id'];
    protected $casts = ['is_draft' => 'boolean', 'payload' => 'encrypted:array', 'is_free' => 'boolean', 'paid_at' => 'datetime'];

    public static function browser(Request $request): string
    {
        $key = $request->cookie(self::COOKIE);
        if (! is_string($key) || strlen($key) !== 64) {
            abort_unless($request->isMethod('get'), 419);
            $key = Str::random(64);
            cookie()->queue(cookie(self::COOKIE, $key, 525600, '/', null, $request->isSecure(), true, false, 'lax'));
        }

        return hash('sha256', $key);
    }

    private static function claims(string $kind, string $browser, ?int $userId): array
    {
        $keys = [$kind.':visitor:'.$browser];
        if ($userId) {
            $keys[] = $kind.':user:'.$userId;
        }

        return array_map(fn ($key) => hash_hmac('sha256', $key, config('app.key')), $keys);
    }

    public static function firstAvailable(string $kind, string $browser, ?int $userId): bool
    {
        return ! DB::table('tool_document_claims')->whereIn('claim', self::claims($kind, $browser, $userId))->exists();
    }

    private static function claim(string $kind, string $browser, ?int $userId): bool
    {
        $claims = self::claims($kind, $browser, $userId);
        $inserted = DB::table('tool_document_claims')->insertOrIgnore(
            array_map(fn ($claim) => ['claim' => $claim], $claims)
        );

        return $inserted === count($claims);
    }

    private static function fingerprint(string $kind, string $browser, ?int $userId, array $data): string
    {
        $identity = $userId ? 'member:'.$userId : 'visitor:'.$browser;

        return hash_hmac('sha256', json_encode([$identity, $kind, $data], JSON_THROW_ON_ERROR), config('app.key'));
    }

    public static function draft(string $kind, string $browser, ?int $userId, array $fields): self
    {
        $draft = new self(['kind' => $kind, 'user_id' => $userId, 'browser_hash' => $browser,
            'payload' => $fields, 'fingerprint' => Str::random(64)]);
        $draft->is_draft = true;
        $draft->save();

        return $draft;
    }

    /** Called inside the creation transaction or under the Stripe fulfilment lock. */
    public function issueNumber(): void
    {
        $data = $this->payload;
        if ($this->is_draft || ! isset($data['automatic_number']) || isset($data['number'])) {
            return;
        }

        $previous = (int) ($data['previous_number'] ?? 0);
        $data['number'] = $this->user_id
            ? ProDocumentNumber::next($this->user_id, $this->kind, $previous)
            : sprintf('%s-%d-G%s-%04d', $this->kind === 'quote' ? 'DEV' : 'FAC', now()->year,
                strtoupper(substr(hash('sha256', $this->id), 0, 12)), $previous + 1);
        $data['date'] = today()->toDateString();
        $this->payload = $data;
    }

    public function toolKey(): string
    {
        return ToolCatalog::documentPage($this->kind, $this->payload['tool_page'] ?? null);
    }

    public function dashboardUrl(): string
    {
        return route('pro.dashboard', ['document' => $this->id]);
    }

    public static function prepare(string $kind, string $browser, ?int $userId, array $data, ?string $draftId = null): self
    {
        $fingerprint = self::fingerprint($kind, $browser, $userId, $data);
        return DB::transaction(function () use ($kind, $browser, $userId, $data, $fingerprint, $draftId) {
            // Complete the private draft in place. A second submit finds the same fingerprint.
            if ($draftId && $userId && Str::isUuid($draftId)) {
                $draft = self::where('user_id', $userId)->where('kind', $kind)->where('is_draft', true)
                    ->lockForUpdate()->find($draftId);
                if ($draft && ! self::where('fingerprint', $fingerprint)->exists()) {
                    $draft->fill(['fingerprint' => $fingerprint, 'payload' => $data, 'browser_hash' => $browser]);
                    $draft->is_draft = false;
                    $draft->unlockFirst($browser);

                    return $draft;
                }
            }
            $document = self::firstOrCreate(['fingerprint' => $fingerprint], [
                'kind' => $kind, 'browser_hash' => $browser, 'user_id' => $userId, 'payload' => $data,
            ]);
            if ($document->wasRecentlyCreated) {
                $document->unlockFirst($browser);
            } elseif ($userId && ! $document->canDownload()) {
                $document = self::whereKey($document->id)->lockForUpdate()->firstOrFail();
                if (! $document->canDownload()) {
                    $document->unlockFirst($browser);
                }
            }

            return $document;
        }, 3);
    }

    private function unlockFirst(string $browser): void
    {
        $first = self::claim($this->kind, $browser, $this->user_id);
        // Member submissions pass through DocumentWriteAccess and DocumentAccess::begin.
        $this->is_free = $this->user_id !== null || $first;
        if ($this->is_free) {
            $this->issueNumber();
        }
        $this->save();
    }

    public function canDownload(): bool
    {
        return ! $this->is_draft && ($this->is_free || $this->paid_at !== null);
    }

    public function belongsToVisitor(Request $request): bool
    {
        if ($this->user_id !== null) {
            return (int) $request->user()?->id === (int) $this->user_id;
        }

        return hash_equals($this->browser_hash, self::browser($request));
    }

    public static function resume(Request $request, string $id): ?string
    {
        return DB::transaction(function () use ($request, $id) {
            $document = self::lockForUpdate()->find($id);
            if (! $request->user() || ! $document || ! $document->belongsToVisitor($request)) {
                return null;
            }
            if ($document->user_id === null) {
                $document->user_id = $request->user()->id;
                if ($document->is_draft || $document->canDownload()) {
                    if ($document->canDownload() && isset($document->payload['automatic_number'], $document->payload['number'])) {
                        $data = $document->payload;
                        ProDocumentNumber::adoptGuest($document->user_id, $document->kind, $data['number']);
                        unset($data['number']);
                        $memberKey = self::fingerprint($document->kind, $document->browser_hash, $document->user_id, $data);
                        if (! self::where('fingerprint', $memberKey)->exists()) {
                            $document->fingerprint = $memberKey;
                        }
                    }
                    $document->save();
                    if ($document->is_free) {
                        self::claim($document->kind, $document->browser_hash, $document->user_id);
                    }

                    return $document->dashboardUrl();
                }
                // A resubmission after login must find the same document, even after payment.
                $document->fingerprint = self::fingerprint($document->kind, $document->browser_hash,
                    $document->user_id, $document->payload);
                $existing = self::where('user_id', $document->user_id)
                    ->where('fingerprint', $document->fingerprint)->first();
                if ($existing) {
                    return $existing->dashboardUrl();
                }
                $document->save();
                self::claim($document->kind, $document->browser_hash, $document->user_id);
            }

            return $document->dashboardUrl();
        });
    }
}
