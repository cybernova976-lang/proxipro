<?php

namespace App\Services\EInvoicing;

use App\Models\ElectronicDocument as Document;
use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use App\Services\DocumentAccess;
use DomainException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Throwable;

/** One submission per source entry, either manual or explicitly scheduled. */
final class PartnerReporting
{
    private const STATES = ['pending' => 'report-pending', 'to_send' => 'report-queued', 'sent' => 'report-sent', 'error' => 'report-error'];

    public function __construct(private PartnerAccess $access, private PartnerDelivery $delivery, private Cii $cii) {}

    /** Retain the receipt as issued. Subsequent lookups append status changes to the journal. */
    private static function journal(Document $doc): array
    {
        $entries = $doc->events()->where(fn ($q) => $q->where('token', 'like', 'intent-%')
            ->orWhere('token', 'like', 'result-%')->orWhere('token', 'like', 'status-%'))
            ->orderBy('id')->get(['token', 'code']);
        $log = [];
        foreach ($entries as $entry) {
            $token = preg_replace('/^status-[0-9]+-/', 'result-', $entry->token);
            $log[$token] = $entry->code;
        }

        return $log;
    }

    public static function items(Document $doc, array $data): array
    {
        if (! $data || $doc->scope !== 'member' || $doc->direction !== 'out' || ! $doc->pro_invoice_id) {
            return [];
        }
        $rows = [];
        $consumer = $doc->circuit === 'consumer';
        if (isset($data['transaction'])) {
            $rows['sale'] = ['label' => 'Vente à un particulier', 'endpoint' => 'b2c_transactions', 'data' => $data['transaction'], 'amount' => $doc->metadata['total'], 'date' => $data['transaction']['date']];
        }
        if (isset($data['international'])) {
            $rows['submit'] = ['label' => 'Vente à un professionnel étranger', 'endpoint' => 'invoices', 'data' => $data['international'], 'amount' => $doc->metadata['total'], 'date' => $data['international']['date']];
        }
        $payments = $data['receipts'] ?? [];
        if (isset($data['event']) || isset($data['payment'])) {
            $payments['full'] = $data['event'] ?? $data['payment'];
        }
        foreach ($payments as $id => $payment) {
            $parts = $consumer ? $payment['subtotals'] : $payment[0]['reported_data'];
            $rows['payment-'.$id] = ['label' => 'Encaissement', 'endpoint' => $consumer ? 'b2c_payments' : 'invoice_events',
                'data' => $payment, 'amount' => array_sum(array_column($parts, 'amount')), 'date' => $consumer ? $payment['date'] : $parts[0]['date']];
        }
        $log = self::journal($doc);
        foreach ($rows as $key => &$row) {
            $sale = in_array($key, ['sale', 'submit'], true);
            $row['status'] = $log['result-'.$key] ?? (isset($log['intent-'.$key]) ? 'uncertain' : null);
            $row['fingerprint'] = hash('sha256', json_encode([$doc->reference, $doc->digest, $key, $row['data']], JSON_THROW_ON_ERROR));
            $row['available'] = ! $row['status'] && ! in_array($doc->state, [...Document::ALERTS, 'pending', 'replaced'], true)
                && ($sale ? $doc->state === 'prepared' : ($consumer ? isset($log['result-sale']) : $doc->remote_id && in_array($doc->state, ['fr:200', 'fr:201', 'fr:202', 'fr:203', 'fr:204', 'fr:205', 'fr:211', 'fr:212', 'api:sent', 'api:accepted'], true)));
        }

        return $rows;
    }

    private function source(User $user, Document $doc, Link $link, string $key, string $fingerprint, bool $lock = false): array
    {
        if ($doc->scope !== 'member' || ! $doc->pro_invoice_id || $user->id != $doc->user_id || $doc->metadata['seller'] !== $link->siren
            || ! PartnerGrants::allows($user, $link, 'report') || DocumentAccess::for($user)['readonly']
            || config('einvoicing.partner.report') !== true || ($key === 'submit' && config('einvoicing.partner.send') !== true)) {
            throw new DomainException('Transmission indisponible pour cette entreprise ou cette facture.');
        }
        $query = $user->proInvoices();
        $invoice = ($lock ? $query->lockForUpdate() : $query)->findOrFail($doc->pro_invoice_id);
        $meta = $doc->metadata;
        $route = $meta['route'];
        $proposed = Routing::diagnose($invoice, $route['destination'], false, $route['operation']);
        if (isset($route['country']) && $invoice->client_type === 'individual' && Routing::foreignSale($invoice, $proposed)) {
            $proposed['route'] = 'consumer';
        }
        $entry = self::items($doc, Reporting::prepare($invoice, $route))[$key] ?? null;
        if (! $entry || ! $entry['available'] || ! hash_equals($entry['fingerprint'], $fingerprint)
            || $proposed['route'] !== $doc->circuit || $route['collection'] !== $proposed['collection']
            || $meta['number'] !== $invoice->invoice_number || $invoice->netTotal() <= 0
            || ($doc->remote_id && ! PartnerSync::owns($link, $doc))) {
            throw new DomainException('Les données ont changé ou cette opération a déjà été demandée. Relisez le journal.');
        }
        if ($entry['endpoint'] === 'b2c_payments'
            && ($doc->events()->where('token', 'intent-sale')->first()?->proof['company'] ?? null) !== $link->company_id) {
            throw new DomainException('Cette vente a été transmise avec une autre entreprise.');
        }
        if (! $this->cii->matchesArchive($doc, $invoice)) {
            throw new DomainException('La facture ne correspond plus à la copie archivée. Vérifiez le dossier.');
        }
        $entry['debits'] = ! empty($invoice->seller_snapshot['commercial']['vat_debits']);

        return $entry;
    }

    public function send(User $user, Document $doc, string $key, string $fingerprint, ?int $task = null): void
    {
        if (config('einvoicing.partner.report') !== true || $doc->scope !== 'member' || $doc->user_id != $user->id) {
            throw new DomainException('Transmission désactivée.');
        }
        $pdf = $doc->bytes();
        $entry = $this->source($user, $doc, PartnerAccess::link($user) ?? throw new DomainException('Reconnexion nécessaire.'), $key, $fingerprint);
        $operation = OperationApproval::document('report', $doc, [
            'Remise' => $entry['label'], 'Date' => $entry['date'] ?? 'Voir le dossier',
            'Montant déclaré' => $entry['amount'] ?? 'Facture complète', 'Circuit' => $entry['endpoint'],
        ], [$key, $fingerprint]);
        if ($task !== null) {
            $operation['task'] = $task;
        } elseif (ReportSchedule::current($user, $doc)?->state === 'active') {
            throw new DomainException('Arrêtez la programmation avant une transmission manuelle.');
        }
        $this->access->operate($user, 'report', $operation, function (PendingRequest $api, Link $link, array $company) use ($doc, $user, $key, $fingerprint, $pdf, $task) {
            $entry = $this->source($user, $doc, $link, $key, $fingerprint);
            if (! in_array($company['vat_regime'] ?? null, ['monthly', 'quarterly', 'simplified'], true)
                || ($company['has_vat_on_debits'] ?? null) !== $entry['debits']) {
                throw new DomainException('Vérifiez votre régime de TVA et l’option sur les débits chez SUPER PDP.');
            }
            $endpoint = $entry['endpoint'];
            $external = $doc->reference.'-'.$key;
            if ($task !== null && ($endpoint === 'invoices' || ! RecurringExchange::reserve($user, $link, 'report', $doc->id.'|'.$key))) {
                throw new DomainException('Transmission programmée indisponible.');
            }
            if ($endpoint === 'invoices') {
                PilotTrial::reserve($user, 'report', $doc->id.'|'.$key);
                $report = PartnerApi::data((clone $api)->attach('file', $pdf, 'factur-x.pdf', ['Content-Type' => 'application/pdf'])->post('validation_reports'));
                if (! is_array($report['data'] ?? null) || count($report['data']) !== 1 || data_get($report, 'data.0.is_valid') !== true) {
                    throw new DomainException('Factur-X international non validé. Aucun dépôt.');
                }
            } elseif ($endpoint === 'invoice_events') {
                PartnerSync::refresh($api, $doc);
                if ($doc->events()->where('code', 'fr:212')->whereNotNull('remote_id')->count()
                    > $doc->events()->where('token', 'like', 'result-payment-%')->count()) {
                    throw new DomainException('Un encaissement externe existe déjà. Rapprochez le journal chez SUPER PDP avant toute déclaration.');
                }
            }
            DB::transaction(function () use ($user, $doc, $link, $key, $fingerprint, $entry, $external, $task) {
                $owner = User::lockForUpdate()->findOrFail($user->id);
                $current = Document::lockForUpdate()->findOrFail($doc->id);
                $this->source($owner, $current, $link, $key, $fingerprint, true);
                if ($task !== null && ! ReportSchedule::authorized($owner, $link, $task, $doc->id)) {
                    throw new DomainException('Programmation suspendue.');
                }
                if (! Archive::log($current, 'intent-'.$key, 'request', ['company' => $link->company_id, 'reference' => $doc->reference,
                    'sha256' => $doc->digest, 'confirmed_by' => $user->id, 'endpoint' => $entry['endpoint'], 'external_id' => $key === 'submit' ? $doc->reference : $external,
                    'payload' => $entry['data'], 'schedule' => $task, 'previous' => $current->state])) {
                    throw new DomainException('Demande déjà enregistrée.');
                }
                PilotTrial::reserve($owner, 'report', $doc->id.'|'.$key);
                $current->update(['state' => 'pending']);
            });
            try {
                if ($endpoint === 'invoices') {
                    $receipt = PartnerApi::data((clone $api)->withBody($pdf, 'application/pdf')->post('invoices?processing_rule=B2BInt&external_id='.rawurlencode($doc->reference)));
                    $this->delivery->acknowledge($doc, $link, $receipt);
                } elseif ($endpoint === 'invoice_events') {
                    $event = PartnerApi::data((clone $api)->post($endpoint, ['invoice_id' => (int) $doc->remote_id, 'status_code' => 'fr:212', 'details' => $entry['data']]));
                    if (($event['status_code'] ?? null) !== 'fr:212') {
                        throw new DomainException;
                    }
                    DB::transaction(function () use ($doc, $event, $key) {
                        if (! PartnerSync::record($doc, $event)) {
                            throw new DomainException('Événement déjà reçu.');
                        }
                        Archive::log($doc, 'result-'.$key, 'fr:212', ['event_id' => $event['id']]);
                        $doc->refresh()->update(['state' => 'fr:212']);
                    });
                } else {
                    $result = PartnerApi::data((clone $api)->post($endpoint, ['data' => [['external_id' => $external] + $entry['data']]]));
                    $this->accept($doc, $key, $result['data'] ?? []);
                }
            } catch (Throwable) {
                DB::transaction(function () use ($doc, $key) {
                    $current = Document::lockForUpdate()->findOrFail($doc->id);
                    if ($current->state === 'pending') {
                        Archive::log($current, 'unknown-'.$key, 'uncertain');
                        $current->update(['state' => 'uncertain']);
                    }
                });
                throw new DomainException('Réception des données non confirmée. Ne renvoyez rien. Vérifiez le journal et SUPER PDP.');
            }
        });
    }

    private function accept(Document $doc, string $key, array $list): void
    {
        $row = $list[0] ?? [];
        $code = self::STATES[$row['status'] ?? ''] ?? null;
        if (count($list) !== 1 || ! $code || ($row['external_id'] ?? null) !== $doc->reference.'-'.$key || ! is_int($row['id'] ?? null) || $row['id'] < 1) {
            throw new DomainException('Accusé de déclaration incompatible.');
        }
        DB::transaction(function () use ($doc, $key, $row, $code) {
            $current = Document::lockForUpdate()->findOrFail($doc->id);
            $result = $current->events()->where('token', 'result-'.$key)->first();
            if ($result && $result->proof['id'] !== $row['id']) {
                throw new DomainException('Référence de déclaration différente.');
            }
            $log = self::journal($current);
            if (! $result) {
                Archive::log($current, 'result-'.$key, $code, $row);
            } elseif ($log['result-'.$key] !== $code) {
                Archive::log($current, 'status-'.$current->events()->max('id').'-'.$key, $code, $row);
            }
            $log['result-'.$key] = $code;
            if (($current->state === 'pending' || $current->state === 'uncertain') && $result) {
                return;
            }
            $collected = collect($log)->keys()->contains(fn ($token) => str_starts_with($token, 'result-payment-'));
            $current->update(['state' => in_array('report-error', $log, true) ? 'report-error' : ($collected ? 'collection' : 'report')]);
        });
    }

    public function check(User $user, Document $doc, string $key, ?int $task = null): void
    {
        $intent = $doc->events()->where('token', 'intent-'.$key)->firstOrFail()->proof;
        if ($doc->circuit !== 'consumer' || $doc->scope !== 'member' || $doc->user_id != $user->id
            || ! in_array($intent['endpoint'] ?? null, ['b2c_transactions', 'b2c_payments'], true)) {
            throw new DomainException('Aucune remise B2C à vérifier.');
        }
        $operation = OperationApproval::document('report_status', $doc, ['Remise' => $key], $intent);
        if ($task !== null) {
            $operation['task'] = $task;
        }
        $this->access->operate($user, 'report', $operation, function (PendingRequest $api, Link $link) use ($doc, $key, $intent) {
            if ($intent['company'] !== $link->company_id || $doc->metadata['seller'] !== $link->siren) {
                throw new DomainException('Entreprise différente de celle du dépôt.');
            }
            $page = PartnerApi::data((clone $api)->get($intent['endpoint'],['order' => 'desc', 'limit' => 1000]));
            $matches = collect($page['data'] ?? [])->whereStrict('external_id',$intent['external_id'])->values()->all();
            $this->accept($doc,$key,$matches);
        });
    }
}
