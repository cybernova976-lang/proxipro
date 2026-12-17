<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Immutable PDF input. It never enters the Pro tables or their issue and export routes. */
class ToolDocument extends Model
{
    use HasUuids;

    public const PRICE = 499;
    public const COOKIE = 'pk_document_browser';
    public const RESUME = 'publication.tool_document';
    public const SIGNUP = 'publication.document_signup';
    public const DAYS = 7;

    protected $fillable = ['kind', 'user_id', 'browser_hash', 'fingerprint', 'payload'];
    protected $hidden = ['payload', 'browser_hash', 'fingerprint', 'stripe_session_id'];
    protected $casts = ['payload' => 'encrypted:array', 'is_free' => 'boolean', 'paid_at' => 'datetime'];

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

    public static function prepare(string $kind, string $browser, ?int $userId, array $data): self
    {
        $fingerprint = self::fingerprint($kind, $browser, $userId, $data);
        return DB::transaction(function () use ($kind, $browser, $userId, $data, $fingerprint) {
            $document = self::firstOrCreate(['fingerprint' => $fingerprint], [
                'kind' => $kind, 'browser_hash' => $browser, 'user_id' => $userId, 'payload' => $data,
            ]);
            if ($document->wasRecentlyCreated) {
                $document->is_free = self::claim($kind, $browser, $userId);
                $document->save();
            }

            return $document;
        }, 3);
    }

    public function canDownload(): bool
    {
        return $this->is_free || $this->paid_at !== null;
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
                // A resubmission after login must find the same document, even after payment.
                $document->fingerprint = self::fingerprint($document->kind, $document->browser_hash,
                    $document->user_id, $document->payload);
                $existing = self::where('user_id', $document->user_id)
                    ->where('fingerprint', $document->fingerprint)->first();
                if ($existing) {
                    return route('tool-documents.show', $existing);
                }
                $document->save();
                self::claim($document->kind, $document->browser_hash, $document->user_id);
            }

            return route('tool-documents.show', $document);
        });
    }
}
