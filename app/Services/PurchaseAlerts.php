<?php

namespace App\Services;

use App\Models\ElectronicDocument as Document;
use App\Models\User;
use App\Notifications\EInvoiceNotice;
use App\Services\EInvoicing\PurchaseLedger;
use App\Support\BellNotifications;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PurchaseAlerts
{
    public static function plan(Document $doc, int $days): void
    {
        $today = CarbonImmutable::today('Europe/Paris');
        $row = PurchaseLedger::line($doc, $today);
        $meta = $row['meta'];
        $on = null;
        if ($days && in_array($row['state'], ['soon', 'open'], true)) {
            if (($row['entry']['alerted_for'] ?? null) === $row['due']) {
                $days = 0;
            } else {
                $on = max($today->toDateString(), CarbonImmutable::parse($row['due'])->subDays($days)->toDateString());
            }
        } elseif ($days && $row['state'] === 'undated') {
            throw ValidationException::withMessages(['alert_days' => 'Ajoutez une échéance pour programmer le rappel fournisseur.']);
        } else {
            $days = 0;
        }
        $meta['expense']['alert_days'] = $days;
        $doc->purchase_alert_on = $on;
        $doc->metadata = $meta;
        $doc->save();
    }

    public function run(): int
    {
        $today = CarbonImmutable::today('Europe/Paris');
        $pending = Document::where('scope', 'member')->where('direction', 'in')->where('purchase_alert_on', '<=', $today->toDateString());
        $sent = 0;
        foreach ((clone $pending)->select('id')->lazyById(100) as $candidate) {
            try {
                $sent += DB::transaction(function () use ($pending, $candidate, $today) {
                    $doc = (clone $pending)->lockForUpdate()->find($candidate->id, ['id', 'user_id', 'scope', 'direction', 'metadata', 'state', 'remote_id']);
                    if (! $doc) {
                        return 0;
                    }
                    $row = PurchaseLedger::line($doc, $today);
                    $user = User::find($doc->user_id);
                    $meta = $row['meta'];
                    $meta['expense']['alert_days'] = 0;
                    $sent = 0;
                    if ($user?->is_active && $doc->state !== 'replaced' && in_array($row['state'], ['soon', 'open'], true)
                        && ($row['entry']['alerted_for'] ?? null) !== $row['due'] && ! BellNotifications::isMuted($user, 'quotes')) {
                        $date = implode('/', array_reverse(explode('-', $row['due'])));
                        $user->notify(new EInvoiceNotice('Facture fournisseur à régler le '.$date, $doc->id));
                        $meta['expense']['alerted_for'] = $row['due'];
                        $sent = 1;
                    }
                    $doc->update(['metadata' => $meta, 'purchase_alert_on' => null]);

                    return $sent;
                });
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $sent;
    }
}
