<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class MemberSecurityReport
{
    private static function recent(): Builder
    {
        return DB::table('account_guard_minutes')
            ->whereBetween('last_at', [now('UTC')->subHours(48), now('UTC')]);
    }

    private static function indicators(): Builder
    {
        return self::recent()->whereNotNull('user_id')->whereIn('kind', MemberSignals::SIGNALS)
            ->selectRaw('user_id, COUNT(DISTINCT kind) AS indicators, MAX(last_at) AS latest_signal')
            ->groupBy('user_id');
    }

    /** Partition the same visible, deduplicated accounts as the presence counter. */
    public static function online($members): array
    {
        $summary = (clone $members)->reorder()
            ->leftJoinSub(self::indicators(), 'flags', 'flags.user_id', '=', 'users.id')
            ->toBase()->selectRaw('COUNT(*) AS total,
                COUNT(CASE WHEN indicators = 1 THEN 1 END) AS isolated,
                COUNT(CASE WHEN indicators >= 2 THEN 1 END) AS multiple')->first();

        return [
            'ordinary' => $summary->total - $summary->isolated - $summary->multiple,
            'isolated' => (int) $summary->isolated,
            'multiple' => (int) $summary->multiple,
        ];
    }

    public static function overview(): array
    {
        $members = User::where('users.role', '<>', 'admin')
            ->leftJoinSub(self::indicators(), 'flags', 'flags.user_id', '=', 'users.id')
            ->leftJoin('account_observations as watch', fn ($join) => $join
                ->on('watch.user_id', '=', 'users.id')->where('watch.expires_at', '>', now('UTC')))
            ->where(fn ($query) => $query->whereNotNull('watch.user_id')->orWhereNotNull('flags.user_id'));

        $counts = (clone $members)->toBase()->selectRaw('COUNT(watch.user_id) AS watched,
            COUNT(CASE WHEN indicators = 1 THEN 1 END) AS isolated,
            COUNT(CASE WHEN indicators >= 2 THEN 1 END) AS multiple')->first();
        $profiles = $members->orderByRaw('COALESCE(indicators, 0) DESC')
            ->orderByDesc('watch.started_at')->orderByDesc('users.id')
            ->paginate(8, ['users.id', 'users.name', 'watch.expires_at', 'flags.indicators', 'flags.latest_signal'], 'guard_page')
            ->withQueryString()->fragment('member-guard');
        $blocked = self::recent()->whereNull('user_id')->whereIn('kind', MemberSignals::SIGNUP_BLOCKS)->sum('hits');

        return compact('counts', 'profiles', 'blocked');
    }

    public static function member(int $id): array
    {
        $rows = self::recent()->where('user_id', $id);
        $signals = (clone $rows)->whereIn('kind', MemberSignals::SIGNALS)->distinct()->count('kind');
        $activity = $rows->orderByDesc('last_at')->orderBy('kind')
            ->paginate(10, ['last_at', 'kind', 'hits'], 'guard_page')->withQueryString()->fragment('member-guard');
        $watch = MemberSignals::watch($id);

        return compact('watch', 'signals', 'activity');
    }
}
