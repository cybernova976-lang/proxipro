<?php

namespace App\Services;

use App\Models\ElectronicDocument as Document;
use App\Models\ProInvoice;
use App\Models\ProQuote;
use App\Models\ToolDocument;
use App\Models\User;
use App\Services\EInvoicing\PartnerAccess;
use Illuminate\Support\Str;

final class CommercialDashboard
{
    public function for(User $user, mixed $selected): array
    {
        $tools = ToolDocument::where('user_id', $user->id);
        $resume = null;
        if ($selected !== null) {
            abort_unless(is_string($selected) && Str::isUuid($selected), 404);
            $resume = (clone $tools)->findOrFail($selected);
        }

        // A tracked PDF has a single row in recent activity, linked to its Pro record.
        foreach (['pro_quotes', 'pro_invoices'] as $table) {
            $tools->whereNotExists(fn ($q) => $q->selectRaw('1')->from($table)
                ->whereColumn($table.'.tool_document_id', 'tool_documents.id')->where($table.'.user_id', $user->id));
        }
        $entries = $tools->latest('updated_at')->take(12)->get()->map(function (ToolDocument $tool) {
            $data = $tool->payload;

            return [
                'type' => $tool->kind === 'quote' ? 'Devis' : 'Facture',
                'number' => $data['number'] ?? $data['reference'] ?? 'À finaliser',
                'client' => $data['client_name'] ?? $data['subject'] ?? 'Client à renseigner',
                'total' => $data['total'] ?? null, 'date' => $tool->updated_at, 'url' => $tool->dashboardUrl(),
                'status' => $tool->is_draft ? 'Brouillon' : ($tool->canDownload() ? 'PDF prêt' : 'Aperçu'),
                'tone' => $tool->canDownload() ? 'success' : 'secondary', 'tools' => true,
            ];
        });
        $recentDocuments = $user->proQuotes()->latest('updated_at')->take(12)->get()->map(fn (ProQuote $quote) => [
            'type' => 'Devis', 'number' => $quote->quote_number, 'client' => $quote->client_name,
            'total' => (float) $quote->total, 'status' => $quote->getStatusLabel(), 'tone' => $quote->getStatusColor(),
            'url' => route('pro.quotes.show', $quote->id), 'date' => $quote->updated_at,
        ])->concat($user->proInvoices()->latest('updated_at')->take(12)->get()->map(fn (ProInvoice $invoice) => [
            // Un avoir est affiché comme tel, en négatif : ce n'est pas une recette.
            'type' => $invoice->isCreditNote() ? 'Avoir' : ($invoice->isDeposit() ? 'Acompte' : 'Facture'),
            'number' => $invoice->invoice_number, 'client' => $invoice->client_name,
            'total' => $invoice->isCreditNote() ? -abs((float) $invoice->total) : (float) $invoice->total,
            'status' => self::late($invoice) ? 'En retard' : $invoice->getStatusLabel(),
            'tone' => self::late($invoice) ? 'danger' : $invoice->getStatusColor(),
            'url' => route('pro.invoices.show', $invoice->id), 'date' => $invoice->updated_at,
        ]))->concat($entries)->sortByDesc('date')->take(12)->values();

        $net = ProInvoice::BALANCE_SQL;
        $pending = $user->proInvoices()->whereIn('status', ['sent', 'overdue'])->whereRaw("$net >= 0.005");
        $outstanding = (clone $pending)->selectRaw("COUNT(*) AS qty, COALESCE(SUM($net),0) AS amount")->first();
        $late = $pending->where(fn ($query) => $query->where('status', 'overdue')
            ->orWhere('due_date', '<', today()->toDateString()))->whereRaw("$net > 0");
        $overdue = (clone $late)->selectRaw("COUNT(*) AS qty, COALESCE(SUM($net),0) AS amount")->first();
        $urgent = $late->orderBy('due_date')->first();
        $awaiting = $user->proQuotes()->where('status', 'sent')
            ->where(fn ($query) => $query->whereNull('valid_until')->orWhere('valid_until', '>=', today()->toDateString()))->count();

        // Six monthly totals in one query, also on SQLite.
        $months = collect(range(5, 0))->map(fn ($offset) => now()->startOfMonth()->subMonths($offset));
        $payments = $user->proInvoices()->where('status', 'paid')->where('paid_at', '>=', $months->first()->toDateString());
        $parts = InvoiceReceipts::partials($user)->where('received_on', '>=', $months->first()->toDateString());
        foreach ($months as $i => $month) {
            $parts->selectRaw("COALESCE(SUM(CASE WHEN received_on >= ? AND received_on < ? THEN amount ELSE 0 END), 0) AS m$i",
                [$month->toDateString(), $month->copy()->addMonth()->toDateString()]);
            $payments->selectRaw("COALESCE(SUM(CASE WHEN paid_at >= ? AND paid_at < ? THEN $net ELSE 0 END), 0) AS m$i",
                [$month->toDateString(), $month->copy()->addMonth()->toDateString()]);
        }
        $amounts = $payments->first();
        $partial = $parts->first();
        $trend = $months->map(fn ($month, $i) => [
            'label' => $month->locale('fr')->isoFormat('MMM'), 'amount' => round((float) $amounts->{'m'.$i} + (float) $partial->{'m'.$i}, 2),
        ]);

        $electronic = Document::where('user_id', $user->id)->where('scope', 'member');
        $link = PartnerAccess::link($user);
        $purchases = \App\Services\EInvoicing\SupplierBox::overview($user);
        $flow = [
            'purchases' => $purchases,
            'dueSoon' => $user->proInvoices()->whereIn('status', ['sent', 'overdue'])->where('currency', 'EUR')
                ->whereRaw("$net >= 0.005")->whereDate('due_date', '>=', today())->whereDate('due_date', '<=', today()->addDays(7))
                ->selectRaw("COALESCE(SUM($net),0) AS amount")->first()->amount,
            'draft' => $user->proInvoices()->where('status', 'draft')->whereNull('finalized_at')->latest('updated_at')->value('id'),
            'checked' => PartnerAccess::verified($user, $link),
            'prepare' => $user->proInvoices()->whereNotNull('finalized_at')->whereNotIn('status', ['draft', 'cancelled'])
                ->whereNotIn('id', (clone $electronic)->whereNotNull('pro_invoice_id')->select('pro_invoice_id'))->count(),
            'inbox' => $purchases['review'],
            'alerts' => (clone $electronic)->whereIn('state', Document::ALERTS)->count(),
            'linked' => PartnerAccess::ready($user, $link), 'last' => $link?->synced_at, 'failed' => $link?->failures || $link?->disabled_at,
            'partial' => $user->proInvoices()->whereIn('status', ['sent', 'overdue'])->where('partial_received', '>', 0)
                ->whereRaw(ProInvoice::BALANCE_SQL.' >= 0.005')->orderBy('due_date')->first(['id', 'invoice_number', 'total', 'credited_total', 'deposit_deducted', 'partial_received', 'status']),
        ];

        return compact('resume', 'recentDocuments', 'outstanding', 'overdue', 'urgent', 'awaiting', 'trend', 'flow');
    }

    private static function late(ProInvoice $invoice): bool
    {
        return $invoice->balance() > 0 && ($invoice->status === 'overdue' || ($invoice->status === 'sent' && $invoice->due_date?->lt(today())));
    }
}
