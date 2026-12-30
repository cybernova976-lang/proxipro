<?php

namespace App\Http\Middleware;

use App\Models\Conversation;
use App\Models\User;
use App\Services\MemberSignals;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

final class MemberProtection
{
    // Per member, across sessions. A conversation already in progress is
    // never charged against the first-contact budget.
    public const LIMITS = [
        'profile' => 30, 'ad' => 60, 'search' => 20, 'contact' => 6, 'proposal' => 6,
    ];

    /** Shared by direct messages and quotes sent through the inbox. */
    public static function admitConversation(Request $request, User $recipient): bool
    {
        $pair = Conversation::without(['user1', 'user2', 'lastMessage'])
            ->forParticipant($request->user()->id)->forParticipant($recipient->id)
            ->select(['id', 'is_blocked'])->withExists('messages')->first();
        abort_if($pair?->is_blocked, 403, 'Cette conversation est bloquée.');
        if ($pair?->messages_exists) {
            return false;
        }

        self::admit($request, 'contact');

        return true;
    }

    public static function admit(Request $request, string $kind): void
    {
        $member = $request->user();
        if ($member?->isAdmin()) {
            return;
        }

        $subject = $member ? 'user:'.$member->id : 'network:'.TrafficGuard::networkKey($request);
        $limit = self::LIMITS[$kind] * ($member ? 1 : 3);
        $key = 'member-guard:'.$kind.':'.$subject;
        $count = RateLimiter::hit($key, 60);
        if ($count <= $limit) {
            return;
        }
        if ($member && $count === $limit + 1) {
            MemberSignals::record($member->id, $kind.'_limit');
        }

        abort(429, 'Trop de demandes rapprochées. Réessayez dans une minute.', [
            'Retry-After' => (string) max(1, RateLimiter::availableIn($key)),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $kind = match ($request->route()?->getName()) {
            'profile.public' => 'profile',
            'ads.show' => 'ad',
            'users.search' => 'search',
            default => null,
        };
        if (! $kind || ! ($request->isMethod('GET') || $request->isMethod('HEAD'))) {
            return $next($request);
        }

        self::admit($request, $kind);
        $response = $next($request);
        if ($response->isOk()) {
            MemberSignals::activity($request, $kind);
        }

        return $response;
    }
}
