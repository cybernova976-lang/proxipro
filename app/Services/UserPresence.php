<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class UserPresence
{
    public const HEARTBEAT_SECONDS = 25;

    public const LEASE_SECONDS = 75;

    public function heartbeat(User $user, string $sessionId, string $tabId, int $sequence, bool $active,
        ?string $page = null, bool $focused = false, ?string $pageState = null, ?int $shareUntil = null): void
    {
        $key = ['user_id' => $user->id, 'session_key' => hash('sha256', $sessionId), 'tab_id' => $tabId];
        if ($user->isInvisibleAdmin()) {
            return;
        }
        if (! $user->is_active) {
            $this->forgetSession($user->id, $sessionId);

            return;
        }

        $now = now();
        $started = null;
        $activation = null;
        if ($active) {
            // A navigation often releases the old document just before the new one appears.
            // Carry the start time across that short gap without counting a closed tab.
            $recent = DB::table('user_presence_leases')->where('user_id', $user->id)
                ->where(function ($query) use ($now) {
                    $query->where('expires_at', '>', $now)
                        ->orWhere(fn ($closed) => $closed->whereNull('activated_ms')
                            ->where('expires_at', '>', $now->copy()->subSeconds(5)));
                })->get(['tab_id', 'session_key', 'online_since', 'activated_ms']);
            $started = $recent->min('online_since') ?? $now;
            // A periodic heartbeat from a second window must not steal focus.
            $current = $recent->where('session_key', $key['session_key'])->firstWhere('tab_id', $tabId);
            $activation = ! $focused && $current?->activated_ms ? $current->activated_ms : $now->getTimestampMs();
        }

        // L'insertion et la mise à jour conditionnelle sont atomiques. Un signal
        // actif retardé ne peut pas annuler un signal de fermeture plus récent.
        $expires = $active ? $now->copy()->addSeconds(self::LEASE_SECONDS) : $now;
        if ($active && $shareUntil !== null && $shareUntil < $expires->timestamp) {
            $expires = $now->copy()->setTimestamp($shareUntil);
        }
        DB::table('user_presence_leases')->insertOrIgnore($key + ['sequence' => 0, 'expires_at' => $now]);
        DB::table('user_presence_leases')->where($key)->where('sequence', '<', $sequence)->update([
            'sequence' => $sequence,
            'expires_at' => $expires,
            'page_key' => $active && ! $pageState ? $page : null,
            'page_state' => $active ? ($shareUntil !== null ? 'shared' : $pageState) : null,
            'activated_ms' => $activation,
        ] + ($active ? ['online_since' => $started] : []));
    }

    /** One row per member, paginated after choosing their most recently activated visible tab. */
    public static function onlineMembers(?int $principalId): Builder
    {
        $visible = DB::table('user_presence_leases')->where('expires_at', '>', now())
            ->select('user_id', 'page_key', 'page_state', 'online_since')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY user_id ORDER BY COALESCE(activated_ms, 0) DESC, id DESC) AS priority');

        return User::withoutInvisibleAdmins()->where('is_active', true)
            ->when($principalId, fn ($query) => $query->whereKeyNot($principalId))
            ->joinSub($visible, 'presence', 'presence.user_id', '=', 'users.id')
            ->where('presence.priority', 1)->orderBy('users.name')->orderBy('users.id');
    }

    public function hideSection(int $userId, string $sessionId, bool $onlyShared = false): void
    {
        DB::table('user_presence_leases')->where('user_id', $userId)
            ->when($onlyShared, fn ($query) => $query->where('page_state', 'shared'))
            ->where('session_key', hash('sha256', $sessionId))->where('expires_at', '>', now())
            ->update(['page_key' => null, 'page_state' => 'hidden']);
    }

    public function forgetSession(int $userId, string $sessionId): void
    {
        DB::table('user_presence_leases')->where('user_id', $userId)->where('session_key', hash('sha256', $sessionId))->delete();
    }

    public function forConversations(Collection $conversations, int $viewerId): array
    {
        $conversations = $conversations->filter(fn ($conversation) => in_array($viewerId, [(int) $conversation->user1_id, (int) $conversation->user2_id], true));
        $otherIds = $conversations->map(fn ($conversation) => $conversation->user1_id == $viewerId ? $conversation->user2_id : $conversation->user1_id)->unique();
        $active = User::whereIn('id', $otherIds)->where('is_active', true)
            ->get(['id', 'role', 'admin_profile_visible'])->keyBy('id');
        $activeIds = $active->keys();
        $leases = DB::table('user_presence_leases')->whereIn('user_id', $activeIds)->where('expires_at', '>', now())
            ->selectRaw('user_id, MAX(expires_at) AS expires_at')->groupBy('user_id')->pluck('expires_at', 'user_id');

        return $conversations->mapWithKeys(function ($conversation) use ($viewerId, $active, $leases) {
            $otherId = $conversation->user1_id == $viewerId ? $conversation->user2_id : $conversation->user1_id;
            if ($conversation->is_blocked || $active->get($otherId)?->isInvisibleAdmin()) {
                $state = 'hidden';
            } elseif (! $active->has($otherId)) {
                $state = 'unavailable';
            } else {
                $state = $leases->has($otherId) ? 'online' : 'offline';
            }

            $validFor = $state === 'online' ? max(0, (int) now()->diffInSeconds(\Carbon\Carbon::parse($leases[$otherId]), false)) : self::LEASE_SECONDS;

            return [$conversation->id => [
                'state' => $state,
                'label' => match ($state) {
                    'online' => 'En ligne',
                    'offline' => 'Hors ligne',
                    'hidden' => 'Présence masquée',
                    default => 'Compte indisponible',
                },
                'valid_for_seconds' => $validFor,
                'checked_at' => now()->getTimestampMs(),
            ]];
        })->all();
    }
}
