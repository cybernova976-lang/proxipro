<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * One Railway web replica. No SQL, raw URL, header, address or account ID in the
 * request buffer. Ten rotating minute slots, at most 1.75 MiB each. Only summary
 * counts and incident sources survive collection. Timestamps are UTC.
 */
final class TrafficIncidentJournal
{
    private const SLOTS = 10;
    private const WIDTH = 28;
    private const CAP = 65536;
    private const MAX_INCIDENTS = 32;

    public const LOGIN = 'incident_login';
    public const DEVICE = 'incident_new_device';

    private const PROBE = 1;
    private const ADMIN = 2;
    private const ESCALATED = 4;
    private const GLOBAL_LIMIT = 8;
    private const AUTH_LIMIT = 16;
    private const LOGIN_OK = 32;
    private const REFUSED = 64;
    private const NEW_DEVICE = 128;

    private static function file(int $slot): string
    {
        return storage_path('framework/cache/security-minute-'.$slot);
    }

    public static function observe(Request $request, Response $response, string $key, string $type, ?string $denial): void
    {
        $flags = ($type === 'probe' ? self::PROBE : 0)
            | ($request->is('admin', 'admin/*') ? self::ADMIN : 0)
            | match ($denial) {
                'extended' => self::ESCALATED,
                'all' => self::GLOBAL_LIMIT,
                'auth_write', 'login_read' => self::AUTH_LIMIT,
                default => 0,
            }
            | match ($request->attributes->get(self::LOGIN)) {
                'success' => self::LOGIN_OK,
                'invalid', 'limited' => self::REFUSED,
                default => 0,
            }
            | ($request->attributes->get(self::DEVICE) ? self::NEW_DEVICE : 0);

        $now = now()->timestamp;
        $minute = intdiv($now, 60);
        $handle = @fopen(self::file($minute % self::SLOTS), 'c+b');
        if (! $handle) {
            return;
        }
        try {
            if (! @flock($handle, LOCK_EX)) {
                return;
            }
            $head = fread($handle, 4);
            $previous = strlen($head) === 4 ? intdiv(unpack('N', $head)[1], 60) : 0;
            if ($previous > $minute || intdiv(now()->timestamp, 60) !== $minute) {
                return;
            }
            if ($previous !== $minute) {
                ftruncate($handle, 0);
            }
            fseek($handle, 0, SEEK_END);
            if (ftell($handle) >= self::WIDTH * self::CAP) {
                return;
            }
            $source = hash_hmac('sha256', 'journal', $key, true);
            $path = hash_hmac('sha256', $minute.'|'.$request->path(), $key, true);
            fwrite($handle, pack('Na12a8nC2', $now, $source, $path, $response->getStatusCode(), $flags, 0));
        } finally {
            fclose($handle);
        }
    }

    /** Closed minutes only. Leave a failed batch in the ring for the next run. */
    public static function collect(): void
    {
        $minute = intdiv(now()->timestamp, 60);
        $cutoff = $minute - 7 * 1440;
        DB::table('security_incident_windows')->where('minute', '<', $cutoff)->delete();
        DB::table('security_traffic_minutes')->where('minute', '<', $cutoff)->delete();
        for ($slot = 0; $slot < self::SLOTS; $slot++) {
            $file = self::file($slot);
            if (! is_file($file)) {
                continue;
            }
            $handle = fopen($file, 'r+b');
            if (! $handle) {
                continue;
            }
            try {
                if (! flock($handle, LOCK_EX | LOCK_NB)) {
                    continue;
                }
                $head = fread($handle, 4);
                if (strlen($head) !== 4 || ($batch = intdiv(unpack('N', $head)[1], 60)) >= $minute) {
                    continue;
                }
                if ($batch >= $cutoff) {
                    rewind($handle);
                    self::save($batch, stream_get_contents($handle, self::CAP * self::WIDTH));
                }
                ftruncate($handle, 0);
            } finally {
                fclose($handle);
            }
        }
        // Heartbeat even in quiet periods. A gap does not mean zero incidents.
        DB::table('security_traffic_minutes')->insertOrIgnore(['minute' => $minute - 1]);
    }

    private static function save(int $minute, string $buffer): void
    {
        $size = strlen($buffer);
        $totals = ['minute' => $minute, 'partial' => $size >= self::WIDTH * self::CAP || $size % self::WIDTH !== 0,
            'requests' => 0, 'probes' => 0, 'blocked' => 0, 'escalated' => 0, 'errors' => 0, 'refusals' => 0, 'devices' => 0];
        $sources = [];
        for ($offset = 0; $offset + self::WIDTH <= $size; $offset += self::WIDTH) {
            $row = unpack('Ntime/a12source/a8path/nstatus/Cflags', $buffer, $offset);
            $status = $row['status'];
            $flags = $row['flags'];
            $totals['requests']++;
            $totals['probes'] += (int) (bool) ($flags & self::PROBE);
            $totals['blocked'] += (int) ($status === 429);
            $totals['escalated'] += (int) (bool) ($flags & self::ESCALATED);
            $totals['errors'] += (int) ($status >= 500);
            $totals['refusals'] += (int) (bool) ($flags & self::REFUSED);
            $totals['devices'] += (int) (bool) ($flags & self::NEW_DEVICE);
            if (($flags & self::PROBE) || $status === 429 || $status >= 500) {
                $id = bin2hex($row['source']);
                $sources[$id] = ($sources[$id] ?? 0) + 1;
            }
        }
        arsort($sources);
        $totals['omitted'] = max(0, count($sources) - self::MAX_INCIDENTS);
        $sources = array_slice($sources, 0, self::MAX_INCIDENTS, true);
        $rows = $paths = $seconds = [];
        for ($offset = 0; $sources && $offset + self::WIDTH <= $size; $offset += self::WIDTH) {
            $row = unpack('Ntime/a12source/a8path/nstatus/Cflags', $buffer, $offset);
            $id = bin2hex($row['source']);
            if (! isset($sources[$id])) {
                continue;
            }
            $status = $row['status'];
            $flags = $row['flags'];
            $time = $row['time'];
            $ok = $status >= 200 && $status < 300;
            $paths[$id][$row['path']] = true;
            $seconds[$id][$time] = ($seconds[$id][$time] ?? 0) + 1;
            $rows[$id] ??= ['source' => $id, 'minute' => $minute, 'first_seen' => $time, 'last_seen' => $time,
                'requests' => 0, 'probes' => 0, 'blocked' => 0, 'escalated' => 0, 'missing' => 0, 'errors' => 0,
                'ok' => 0, 'protected_ok' => 0, 'admin_ok' => 0, 'logins' => 0, 'refusals' => 0,
                'auth_limits' => 0, 'global_limits' => 0];
            $m = &$rows[$id];
            $m['first_seen'] = min($time, $m['first_seen']);
            $m['last_seen'] = max($time, $m['last_seen']);
            $m['requests']++;
            $m['probes'] += (int) (bool) ($flags & self::PROBE);
            $m['blocked'] += (int) ($status === 429);
            $m['escalated'] += (int) (bool) ($flags & self::ESCALATED);
            $m['missing'] += (int) ($status === 404);
            $m['errors'] += (int) ($status >= 500);
            $m['ok'] += (int) $ok;
            $m['protected_ok'] += (int) ($ok && ($flags & self::PROBE));
            $m['admin_ok'] += (int) ($ok && ($flags & self::ADMIN));
            $m['logins'] += (int) (bool) ($flags & self::LOGIN_OK);
            $m['refusals'] += (int) (bool) ($flags & self::REFUSED);
            $m['auth_limits'] += (int) (bool) ($flags & self::AUTH_LIMIT);
            $m['global_limits'] += (int) (bool) ($flags & self::GLOBAL_LIMIT);
            unset($m);
        }

        foreach ($rows as $id => &$entry) {
            $entry['paths'] = count($paths[$id]);
            $entry['peak'] = max($seconds[$id]);
            $entry['first_seen'] = Carbon::createFromTimestamp($entry['first_seen'], 'UTC');
            $entry['last_seen'] = Carbon::createFromTimestamp($entry['last_seen'], 'UTC');
            $entry['severity'] = match (true) {
                $entry['protected_ok'] > 0, $entry['errors'] >= 5 => 4,
                $entry['escalated'] > 0, $entry['blocked'] >= 8,
                $entry['probes'] > 0 && ($entry['admin_ok'] || $entry['logins']) => 3,
                $entry['errors'] > 0, $entry['blocked'] > 0, $entry['probes'] >= 3 => 2,
                default => 1,
            };
        }
        unset($entry);
        DB::transaction(function () use ($totals, $rows) {
            DB::table('security_traffic_minutes')->upsert([$totals], ['minute']);
            if ($rows) {
                // A retry must not reopen an already reviewed minute.
                DB::table('security_incident_windows')->upsert(array_values($rows), ['source', 'minute']);
            }
        });
    }
}
