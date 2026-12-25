<?php

namespace App\Services\EInvoicing;

use App\Models\ElectronicDocument as Document;
use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use App\Notifications\EInvoiceNotice;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** One standing instruction per reviewed dossier. Never schedule international invoice uploads. */
final class ReportSchedule
{
    private static function tasks(User $user, Document $doc)
    {
        return DB::table('einvoice_report_tasks')->where('user_id', $user->id)->where('document_id', $doc->id);
    }

    public static function current(User $user, Document $doc): ?object
    {
        return self::tasks($user, $doc)->latest('id')->first();
    }

    private static function binding(Document $doc, Link $link): string
    {
        return hash('sha256', json_encode([$doc->id, $doc->user_id, $doc->digest, $doc->pro_invoice_id,
            $doc->reference, $doc->circuit, $doc->metadata['route'], $link->id, $link->company_id], JSON_THROW_ON_ERROR));
    }

    private static function eligible(User $user, Document $doc, Link $link): bool
    {
        return $doc->scope === 'member' && $doc->direction === 'out' && $doc->user_id == $user->id
            && $doc->pro_invoice_id && ($doc->metadata['seller'] ?? null) === $link->siren
            && in_array($doc->circuit, ['consumer', 'invoice'], true)
            && ! in_array($doc->state, [...Document::ALERTS, 'pending', 'replaced'], true)
            && RecurringExchange::reporting($user, $link);
    }

    private static function entries(User $user, Document $doc): array
    {
        $invoice = $user->proInvoices()->findOrFail($doc->pro_invoice_id);
        $items = PartnerReporting::items($doc, Reporting::prepare($invoice, $doc->metadata['route']));
        if (! $items || isset($items['submit']) || array_intersect(['uncertain', 'report-error'], array_column($items, 'status'))) {
            throw new DomainException('Vérifiez les données et le journal avant de programmer une déclaration.');
        }

        return $items;
    }

    public static function authorized(User $user, Link $link, int $taskId, int $documentId): bool
    {
        $doc = Document::find($documentId);
        if (! $doc || ! self::eligible($user, $doc, $link)) {
            return false;
        }

        return self::tasks($user, $doc)->where('id', $taskId)->where('state', 'active')
            ->where('grant_id', PartnerGrants::latest($link)->id)->where('binding', self::binding($doc, $link))->exists();
    }

    public static function change(User $user, Document $doc, bool $enable, int $grantId, string $review): void
    {
        app(PartnerAccess::class)->exclusive($user, function () use ($user, $doc, $enable, $grantId, $review) {
            DB::transaction(function () use ($user, $doc, $enable, $grantId, $review) {
                $doc = Document::where('user_id', $user->id)->lockForUpdate()->findOrFail($doc->id);
                $tasks = self::tasks($user, $doc);
                if ($enable) {
                    $link = PartnerAccess::link($user);
                    if (! $link || ! self::eligible($user, $doc, $link) || PartnerGrants::latest($link)->id != $grantId
                        || ! hash_equals(self::review(self::entries($user, $doc)), $review)) {
                        throw new DomainException('Dossier ou droits modifiés. Relisez les montants avant de confirmer.');
                    }
                    $requests = DB::table('einvoice_approvals')->where('user_id', $user->id)->whereIn('action', ['report', 'report_status'])
                        ->whereIn('state', ['denied', 'withdrawn', 'claimed', 'approved', 'pending', 'failed'])->cursor();
                    foreach ($requests as $request) {
                        $ticket = OperationApproval::describe($request);
                        if ($ticket->state !== 'expired' && ($ticket->details['Dossier'] ?? null) == $doc->id) {
                            throw new DomainException('Une décision individuelle concerne déjà ce dossier. Conservez le suivi manuel.');
                        }
                    }
                    $tasks->updateOrInsert(['user_id' => $user->id, 'document_id' => $doc->id, 'grant_id' => $grantId], [
                        'binding' => self::binding($doc, $link), 'state' => 'active', 'due_at' => now(),
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                } else {
                    $tasks->where('grant_id', $grantId)->update(['state' => 'stopped', 'updated_at' => now()]);
                }
                Archive::log($doc, 'auto-'.Str::uuid(), $enable ? 'auto-on' : 'auto-off', [
                    'grant' => $grantId, 'confirmed_by' => $user->id, 'review' => $enable ? $review : null,
                ]);
            });
        });
    }

    public static function review(array $items): string
    {
        return hash('sha256', json_encode(array_column(array_values($items), 'fingerprint'), JSON_THROW_ON_ERROR));
    }

    public static function run(PartnerReporting $reports): int
    {
        if (! config('einvoicing.controlled') || ! config('einvoicing.partner.auto_sync') || ! config('einvoicing.partner.report')) {
            return 0;
        }
        $due = DB::table('einvoice_report_tasks')->where('state', 'active')->where('due_at', '<=', now());
        $failed = 0;
        foreach ((clone $due)->orderBy('due_at')->orderBy('id')->limit(40)->get() as $task) {
            if (! (clone $due)->where('id', $task->id)->update(['due_at' => now()->addMinutes(5)])) {
                continue;
            }
            $user = null;
            try {
                $user = User::findOrFail($task->user_id);
                $link = PartnerAccess::link($user);
                if (! $link || ! self::authorized($user, $link, $task->id, $task->document_id)) {
                    throw new DomainException;
                }
                $doc = Document::findOrFail($task->document_id);
                $items = self::entries($user, $doc);
                $remaining = array_filter($items, fn ($item) => ! in_array($item['status'], ['report-sent', 'fr:212'], true));
                if (! $remaining) {
                    // Once the last actual collection has been reported, retire the instruction.
                    $invoice = $user->proInvoices()->findOrFail($doc->pro_invoice_id);
                    if (! $doc->metadata['route']['collection'] || ($invoice->status === 'paid' && $invoice->balance() <= 0)) {
                        DB::table('einvoice_report_tasks')->where('id', $task->id)->where('state', 'active')
                            ->update(['state' => 'done', 'updated_at' => now()]);
                    }
                    continue;
                }
                foreach ($remaining as $key => $row) {
                    if (in_array($row['status'], ['report-pending', 'report-queued'], true)) {
                        $reports->check($user, $doc, $key, $task->id);
                        break;
                    }
                    if ($row['available']) {
                        $reports->send($user, $doc, $key, $row['fingerprint'], $task->id);
                        break;
                    }
                    if (! $row['status']) {
                        break;
                    }
                }
                if (in_array($doc->fresh()->state, Document::ALERTS, true)) {
                    throw new DomainException;
                }
            } catch (Throwable) {
                if (DB::table('einvoice_report_tasks')->where('id', $task->id)->where('state', 'active')
                    ->update(['state' => 'review', 'updated_at' => now()])) {
                    $failed++;
                    InvoiceAlerts::admin('failure', 'incident', key: 'report-'.$task->id);
                    $user?->notify(new EInvoiceNotice('Déclaration suspendue · vérifiez le dossier', $task->document_id));
                }
            }
        }

        return $failed;
    }
}
