<?php

namespace App\Services;

use App\Models\ToolDocument;
use App\Support\ToolCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ToolDownloadAccess
{
    public const DAILY_FILES = 10;
    public const LARGE_PAGES = 20;
    public const PDF_TOOLS = ['pdf-form', 'pdf-editor'];

    public static function applies(string $tool): bool
    {
        return in_array($tool, self::PDF_TOOLS, true) || (ToolCatalog::PAGES[$tool]['group'] ?? '') === 'convert';
    }

    private static function key(string $value): string
    {
        return hash_hmac('sha256', $value, config('app.key'));
    }

    /** The browser renders the file locally. Only a scoped identifier is kept for repeat exports. */
    public static function grant(Request $request, string $tool, string $fingerprint, int $pages): string
    {
        $user = $request->user();
        if ($user?->hasActiveProSubscription()) {
            return 'premium';
        }
        $browser = self::key('browser:'.ToolDocument::browser($request));
        $member = $user ? self::key('account:'.$user->id) : null;
        $bucket = in_array($tool, self::PDF_TOOLS, true) ? 'documents' : 'conversions';
        $day = now('Europe/Paris')->toDateString();
        $files = $tool === 'image-pdf' ? $pages : 1;

        return DB::transaction(function () use ($browser, $member, $bucket, $fingerprint, $day, $pages, $files) {
            $owners = array_filter([$browser, $member]);
            sort($owners);
            $table = DB::table('tool_download_limits');
            foreach ($owners as $key) {
                (clone $table)->insertOrIgnore(['owner' => $key]);
            }
            $rows = (clone $table)->whereIn('owner', $owners)->orderBy('owner')->lockForUpdate()->get()->keyBy('owner');
            $guest = $rows[$browser];
            $row = $rows[$member ?? $browser];
            $expires = now()->addYear();
            $read = static function ($record, $column) use ($day) {
                if (($column === 'daily' && $record->day !== $day)
                    || ($record->expires_at && $record->expires_at <= now()->toDateTimeString())) {
                    return [];
                }
                return json_decode($record->$column ?? '[]', true, 512, JSON_THROW_ON_ERROR);
            };
            $used = $read($row, $bucket);
            $daily = $read($row, 'daily');
            // Transfer anonymous usage once. Never mix the histories of two accounts sharing a computer.
            if ($member) {
                $carry = $read($guest, $bucket);
                $previous = $read($guest, 'daily');
                if ($carry && $carry !== ['claimed'] && count($used) < 2) {
                    $used = array_values(array_unique([...$used, ...$carry]));
                }
                if ($bucket === 'conversions' && $previous && ! isset($previous['claimed'])) {
                    $daily += $previous;
                }
            }

            $id = self::key($bucket.':'.$fingerprint);
            if (in_array($id, $used, true) || ($bucket === 'conversions' && isset($daily[$id]))) {
                $result = 'repeat';
            } elseif ($bucket === 'conversions' && $pages <= self::LARGE_PAGES && array_sum($daily) + $files <= self::DAILY_FILES) {
                $daily[$id] = $files;
                $result = 'standard';
            } elseif (count($used) < ($member ? 2 : 1)) {
                $used[] = $id;
                $result = 'free';
            } else {
                $result = $member ? 'subscribe' : 'login';
            }
            if ($member) {
                // A regular conversion must not use the anonymous large-file allowance.
                $mask = ['expires_at' => $expires];
                if ($used) {
                    $mask[$bucket] = json_encode(['claimed']);
                }
                if ($bucket === 'conversions') {
                    $count = min(self::DAILY_FILES, max(array_sum($daily), array_sum($previous)));
                    $mask += ['daily' => json_encode(['claimed' => $count]), 'day' => $day];
                }
                (clone $table)->where('owner', $browser)->update($mask);
            }
            $fields = [$bucket => json_encode($used, JSON_THROW_ON_ERROR), 'expires_at' => $member ? null : $expires];
            if ($bucket === 'conversions') {
                $fields += ['daily' => json_encode($daily, JSON_THROW_ON_ERROR), 'day' => $day];
            }
            (clone $table)->where('owner', $row->owner)->update($fields);

            return $result;
        }, 3);
    }
}
