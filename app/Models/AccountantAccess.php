<?php

namespace App\Models;

use App\Services\DocumentAccess;
use App\Services\EInvoicing\PurchaseLedger;
use Illuminate\Database\Eloquent\Model;

final class AccountantAccess extends Model
{
    public const SCOPES = ['sales' => 'Ventes', 'purchases' => 'Achats', 'both' => 'Achats et ventes'];

    protected $fillable = ['owner_id', 'recipient', 'code_digest', 'scope', 'from_date', 'to_date', 'expires_at'];

    protected $hidden = ['recipient', 'code_digest'];

    protected $casts = ['recipient' => 'encrypted', 'owner_id' => 'integer', 'reader_id' => 'integer', 'from_date' => 'immutable_date', 'to_date' => 'immutable_date',
        'expires_at' => 'immutable_datetime', 'revoked_at' => 'datetime', 'accepted_at' => 'datetime', 'last_download_at' => 'datetime'];

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function questions()
    {
        return $this->hasMany(AccountantQuestion::class, 'access_id');
    }

    public function status(): string
    {
        return match (true) {
            (bool) $this->revoked_at => 'Révoqué',
            $this->expires_at->isPast() || (! $this->accepted_at && $this->created_at->copy()->addDays(7)->isPast()) => 'Expiré',
            (bool) $this->accepted_at => 'Accepté',
            default => 'En attente',
        };
    }

    public function allows(User $reader, bool $accepting = false): bool
    {
        return $reader->is_active && $reader->id !== $this->owner_id
            && $this->status() === ($accepting ? 'En attente' : 'Accepté')
            && ($accepting ? $this->reader_id === null : $this->reader_id === $reader->id)
            && mb_strtolower($reader->email) === $this->recipient
            && $this->owner?->is_active && ! DocumentAccess::for($this->owner)['readonly'];
    }

    public function sales()
    {
        abort_unless(in_array($this->scope, ['sales', 'both'], true), 404);

        return $this->owner->proInvoices()->whereNotNull('finalized_at')->where('status', '!=', 'draft')
            ->where('finalized_at', '>=', $this->from_date)->where('finalized_at', '<', $this->to_date->addDay());
    }

    public function purchases()
    {
        abort_unless(in_array($this->scope, ['purchases', 'both'], true), 404);

        return PurchaseLedger::owned($this->owner)->where('state', '!=', 'replaced');
    }

    public function includesPurchase(ElectronicDocument $doc): bool
    {
        $date = $doc->metadata['issue_date'] ?? '';

        return is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
            && $date >= $this->from_date->toDateString() && $date <= $this->to_date->toDateString();
    }

    /** Re-check on each download and each request for clarification, independently of the listing. */
    public function piece(string $kind, int $id): ElectronicDocument|ProInvoice
    {
        if ($kind === 'sales') {
            return $this->sales()->findOrFail($id);
        }
        abort_unless($kind === 'purchases', 404);
        $doc = $this->purchases()->findOrFail($id);
        abort_unless($this->includesPurchase($doc), 404);

        return $doc;
    }
}
