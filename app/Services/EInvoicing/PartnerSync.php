<?php

namespace App\Services\EInvoicing;

use App\Models\ElectronicDocument as Document;
use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use App\Notifications\EInvoiceNotice;
use DomainException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Throwable;

final class PartnerSync
{
    public function __construct(private PartnerAccess $access, private PartnerInbox $inbox) {}

    public static function page(array $page, int $cursor, int $limit): array
    {
        $rows = $page['data'] ?? null;
        if (! is_array($rows) || ! array_is_list($rows) || count($rows) > $limit || ! is_bool($page['has_after'] ?? null)
            || (! $rows && $page['has_after'])) {
            throw new DomainException('Liste incomplète. La synchronisation reprendra au dernier élément enregistré.');
        }
        foreach ($rows as $item) {
            if (! is_int($item['id'] ?? null) || $item['id'] <= $cursor) {
                throw new DomainException('Ordre des résultats inattendu. Synchronisation interrompue.');
            }
            $cursor = $item['id'];
        }

        return $rows;
    }

    /** The provider returns a history. A late technical acknowledgement must not overwrite a decision. */
    public static function record(Document $doc, array $event): bool
    {
        $code = $event['status_code'] ?? null;
        $id = $event['id'] ?? null;
        if (! is_int($id) || $id < 1 || ($event['invoice_id'] ?? null) !== (int) $doc->remote_id
            || ! is_string($code) || ! preg_match('/^(fr|api|ppf):[a-z0-9-]{1,56}$/D', $code)) {
            throw new DomainException('Événement incompatible avec le dossier.');
        }

        return DB::transaction(function () use ($doc, $event, $id, $code) {
            $current = Document::lockForUpdate()->findOrFail($doc->id);
            $last = $current->events()->where(function ($q) {
                $q->where('code', 'like', 'fr:%')->orWhere('code', 'like', 'api:%');
            })->max('remote_id');
            if (! Archive::log($current, 'partner-'.$id, $code, $event, $id)) {
                return false;
            }
            $fiscal = str_starts_with($code, 'ppf:');
            $state = $fiscal && (str_ends_with($code, '-rejected') || str_ends_with($code, '-ack-error')) ? 'ppf-error' : $code;
            $waiting = in_array($current->state, ['pending', 'uncertain'], true);
            $decision = in_array($code, ['fr:205', 'fr:210', 'fr:213', 'fr:501'], true);
            if ($id > (int) $last && (! $waiting || $decision) && (! $fiscal || $state === 'ppf-error')
                && ! ($current->direction === 'in' && in_array($code, ['api:uploaded', 'api:validated', 'api:sent', 'fr:200', 'fr:201'], true))
                && ! (str_starts_with($current->state, 'fr:') && str_starts_with($code, 'api:') && ! in_array($code, Document::ALERTS, true))) {
                $changed = $current->state !== $state;
                $current->update(['state' => $state]);
                if ($changed && $current->scope === 'member') {
                    $title = match (true) {
                        in_array($state, Document::ALERTS, true) => 'Facture électronique à vérifier',
                        $current->direction === 'out' && in_array($state, ['fr:203', 'fr:205', 'fr:206', 'fr:211', 'fr:212'], true)
                            => 'Facture client · '.Document::STATES[$state],
                        default => null,
                    };
                    if ($title) {
                        User::findOrFail($current->user_id)->notify(new EInvoiceNotice($title, $current->id));
                    }
                }
            }

            return true;
        });
    }

    public static function owns(Link $link, Document $doc): bool
    {
        if ($doc->scope !== 'member' || $doc->user_id != $link->user_id || ! $doc->remote_id) {
            return false;
        }
        if ($doc->direction === 'in') {
            return PartnerInbox::open($link) && $doc->metadata['company'] === $link->company_id && $doc->metadata['buyer'] === $link->siren;
        }

        return $doc->metadata['seller'] === $link->siren
            && ($doc->events()->where('token', 'intent-submit')->first()?->proof['company'] ?? null) === $link->company_id;
    }

    /** A dossier may have been attached after the company cursor passed its events. */
    public static function refresh(PendingRequest $api, Document $doc): void
    {
        $page = PartnerApi::data((clone $api)->get('invoice_events', ['invoice_id' => $doc->remote_id, 'limit' => 1000]));
        foreach (self::page($page, 0, 1000) as $event) {
            self::record($doc, $event);
        }
        if ($page['has_after']) {
            throw new DomainException('Historique long. Vérifiez le dossier directement chez SUPER PDP avant toute réponse.');
        }
    }

    public function dossier(User $user, Document $doc): void
    {
        $this->access->operate($user, $doc->direction === 'in' ? 'receive' : 'send', OperationApproval::document('dossier', $doc), function (PendingRequest $api, Link $link) use ($doc) {
            if (! self::owns($link, $doc)) {
                throw new DomainException('Vérifiez l’entreprise associée à ce dossier.');
            }
            self::refresh($api, $doc);
        });
    }

    public function run(User $user, bool $automatic = false): array
    {
        $before = PartnerAccess::link($user);
        $scope = $automatic ? 'automatic' : 'sync';
        if (! PartnerGrants::allows($user, $before, $scope) || ($automatic && ! $before->auto_sync)) {
            throw new DomainException('Vérifiez votre connexion SUPER PDP avant de synchroniser.');
        }
        try {
            return $this->access->operate($user, $scope, ['sync', [
                'Réception' => PartnerGrants::allows($user, $before, 'receive') ? 'Un original au maximum' : 'Statuts uniquement',
            ], [$before->incoming_cursor, $before->event_cursor]], function (PendingRequest $api, Link $link) use ($user, $before, $automatic) {
                if ($link->id !== $before->id || ($automatic && ! $link->auto_sync)) {
                    throw new DomainException('Autorisation modifiée. Relancez la synchronisation.');
                }
                $directions = [];
                if (PartnerGrants::allows($user, $link, 'send')) {
                    $directions[] = 'out';
                }
                if (PartnerGrants::allows($user, $link, 'receive')) {
                    $directions[] = 'in';
                }
                // Snapshot events first. Any new incoming invoice referenced by this batch now exists in the inbox.
                $page = PartnerApi::data((clone $api)->get('invoice_events', array_filter([
                    'starting_after_id' => $link->event_cursor, 'limit' => 100,
                ])));
                $events = self::page($page, $link->event_cursor, 100);
                [$received, $remaining] = $this->inbox->receive($api, $link, $user, $automatic);
                if ($automatic && OperationApproval::enforced() && ! RecurringExchange::polling($user->fresh(), $link->fresh())) {
                    throw new DomainException('La relève automatique a été suspendue.');
                }
                $changed = 0;
                foreach ($events as $event) {
                    $remote = $event['invoice_id'] ?? null;
                    if (! is_int($remote) || $remote < 1) {
                        throw new DomainException('Référence de facture absente du journal.');
                    }
                    $docs = Document::where('user_id', $user->id)->where('scope', 'member')->where('remote_id', $remote)
                        ->get(['id', 'user_id', 'scope', 'direction', 'remote_id', 'metadata']);
                    if ($remaining && $docs->isEmpty() && $remote > $link->incoming_cursor) {
                        break;
                    }
                    if ($docs->count() > 1) {
                        throw new DomainException('Plusieurs dossiers correspondent au même événement.');
                    }
                    $doc = $docs->first();
                    DB::transaction(function () use ($doc, $event, $link, $directions, &$changed) {
                        if ($doc && in_array($doc->direction, $directions, true) && self::owns($link, $doc) && self::record($doc, $event)) {
                            $changed++;
                        }
                        $link->update(['event_cursor' => $event['id']]);
                    });
                }
                $more = $remaining || $page['has_after'];
                DB::transaction(function () use ($user, $link, $more) {
                    if ($link->failures) {
                        $user->notify(new EInvoiceNotice('Synchronisation rétablie', recovered: true));
                    }
                    $link->update(['more' => $more, 'synced_at' => now(), 'failures' => 0, 'retry_at' => null]);
                });

                return compact('received', 'changed', 'more');
            });
        } catch (ApprovalRequired $e) {
            throw $e;
        } catch (Throwable $e) {
            DB::transaction(function () use ($before, $user) {
                $link = Link::lockForUpdate()->find($before->id);
                if (! $link || $link->synced_at?->gt($before->synced_at ?? now()->subCentury())) {
                    return;
                }
                if (! $link->failures) {
                    $user->notify(new EInvoiceNotice('Synchronisation interrompue'));
                    if (OperationApproval::enforced()) {
                        InvoiceAlerts::admin('failure', 'incident', key: 'poll-'.$link->id.'-'.now()->format('YmdH'));
                    }
                }
                $failures = min(10, $link->failures + 1);
                $link->update(['failures' => $failures, 'retry_at' => now()->addMinutes(min(120, 5 * 2 ** ($failures - 1)))]);
            });
            throw $e;
        }
    }
}
