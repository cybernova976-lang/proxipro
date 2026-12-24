<?php

namespace App\Services\EInvoicing;

use App\Models\ElectronicDocument as Document;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

final class SupplierBox
{
    public const FOLDERS = [
        'all' => 'Toutes', 'new' => 'Nouvelles', 'review' => 'À examiner', 'pay' => 'À payer',
        'late' => 'En retard', 'paid' => 'Payées', 'refused' => 'Refusées', 'dispute' => 'Litiges et suspensions',
        'credit' => 'Avoirs',
    ];

    public static function folders(array $row): array
    {
        $state = $row['state'];
        $status = $row['status'];

        return array_keys(array_filter([
            'all' => true,
            'new' => in_array($status, ['incoming', 'fr:202', 'fr:203', 'api:received'], true),
            'review' => in_array($status, Document::TO_REVIEW, true) || $state === 'review',
            'pay' => in_array($state, ['late', 'soon', 'open', 'undated'], true),
            'late' => $state === 'late', 'paid' => $state === 'paid', 'credit' => $state === 'credit',
            'refused' => $status === 'fr:210', 'dispute' => in_array($status, ['fr:207', 'fr:208'], true),
        ]));
    }

    /** Match the inbox, without pulling the originals into the dashboard. */
    public static function overview(User $user): array
    {
        $summary = ['review' => 0, 'late' => 0, 'soon' => 0, 'foreign' => 0, 'due' => 0];
        $today = CarbonImmutable::today('Europe/Paris');
        foreach (PurchaseLedger::owned($user)->where('state', '!=', 'replaced')
            ->select(['id','direction','scope','state','metadata','remote_id','reference','digest'])->lazyById(200) as $doc) {
            $row = PurchaseLedger::line($doc, $today);
            $summary['review'] += (int) in_array('review', self::folders($row), true);
            if (in_array($row['state'], ['late', 'soon'], true)) {
                $summary[$row['state']]++;
                if ($row['meta']['currency'] === 'EUR') {
                    $summary['due'] += $row['balance'];
                } else {
                    $summary['foreign']++;
                }
            }
        }

        return $summary;
    }

    /** Keep only the visible page, never load the encrypted PDF or XML. */
    public static function page(User $user, Request $request): array
    {
        $filter = $request->validate(['folder' => 'nullable|string|in:'.implode(',', array_keys(self::FOLDERS)), 'q' => 'nullable|string|max:80']);
        $folder = $filter['folder'] ?? ($request->boolean('todo') ? 'review' : 'all');
        $q = trim($filter['q'] ?? '');
        $page = LengthAwarePaginator::resolveCurrentPage();
        $counts = array_fill_keys(array_keys(self::FOLDERS), 0);
        $today = CarbonImmutable::today('Europe/Paris');
        $visible = [];
        $rows = [];
        $documents = PurchaseLedger::owned($user)->select(['id', 'direction', 'scope', 'state', 'circuit',
            'metadata', 'created_at', 'remote_id', 'reference', 'digest'])->lazyByIdDesc(100);
        foreach ($documents as $doc) {
            $row = PurchaseLedger::line($doc, $today);
            $meta = $row['meta'];
            if ($q !== '' && ! Str::contains(Str::ascii($meta['counterparty'].' '.$meta['number']), Str::ascii($q), true)) {
                continue;
            }
            $tags = $doc->state === 'replaced' ? ['all'] : self::folders($row);
            foreach ($tags as $tag) {
                $counts[$tag]++;
            }
            if (in_array($folder, $tags, true) && $counts[$folder] > ($page - 1) * 10 && count($visible) < 10) {
                $visible[] = $doc;
                if ($doc->state !== 'replaced') {
                    $rows[$doc->id] = $row;
                }
            }
        }
        $items = (new LengthAwarePaginator($visible, $counts[$folder], 10, $page, ['path' => $request->url()]))
            ->appends(['tab' => 'inbox', 'folder' => $folder, 'q' => $q]);

        return compact('items', 'counts', 'rows', 'folder', 'q');
    }
}
