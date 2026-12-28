<?php

namespace App\Support;

use App\Services\UserPresence;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Voluntary support session. Never enables audience measurement. */
final class MemberPageShare
{
    private const KEY = 'member_section_assistance';

    public static function start(Request $request): string
    {
        $id = (string) Str::uuid();
        $request->session()->put(self::KEY, [
            'id' => $id,
            'user' => $request->user()->getKey(),
            'session' => hash('sha256', $request->session()->getId()),
            'until' => now()->addMinutes(10)->timestamp,
        ]);

        return $id;
    }

    public static function current(Request $request): ?array
    {
        $share = $request->hasSession() ? $request->session()->get(self::KEY) : null;
        if (! $share || $share['until'] <= now()->timestamp || $share['user'] !== $request->user()?->getKey()
            || $request->user()->isAdmin() || $share['session'] !== hash('sha256', $request->session()->getId())) {
            return null;
        }

        return $share;
    }

    public static function stop(Request $request): void
    {
        $request->session()->forget(self::KEY);
        app(UserPresence::class)->hideSection($request->user()->id, $request->session()->getId(), true);
    }
}
