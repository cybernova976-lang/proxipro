<?php

namespace App\Services;

use App\Models\User;
use App\Services\EInvoicing\PilotTrial;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** One document trial per account. Never grant marketplace Premium rights or create a Stripe subscription. */
final class DocumentAccess
{
    public const DAYS = 7;

    public static function for(User $user): array
    {
        if ($user->hasActiveProSubscription()) {
            return ['state' => 'premium', 'end' => null, 'readonly' => false];
        }
        $trial = PilotTrial::find($user);
        if ($trial?->accepted_at && PilotTrial::state($trial, $user) === 'active') {
            return ['state' => 'trial', 'end' => CarbonImmutable::parse($trial->ends_at), 'readonly' => false, 'pilot' => true];
        }
        $start = DB::table('document_trials')->where('user_id', $user->id)->value('started_at');
        $end = $start ? CarbonImmutable::parse($start)->addDays(self::DAYS) : null;
        if ($trial?->accepted_at && (! $end || $end->lte(now()))) {
            return ['state' => 'expired', 'end' => CarbonImmutable::parse($trial->ends_at), 'readonly' => true, 'pilot' => true];
        }
        $expired = $end && $end->lessThanOrEqualTo(now());

        return ['state' => $expired ? 'expired' : ($end ? 'trial' : 'available'), 'end' => $end, 'readonly' => (bool) $expired];
    }

    /** Explicit activation, or the first validated document saved by a member. No GET starts a trial. */
    public static function begin(User $user, ?string $source = null): bool
    {
        if (self::for($user)['state'] !== 'available') {
            return false;
        }
        $source = ! $user->isAdmin() && ToolUsage::attributable(request(), $source) ? $source : null;

        return DB::table('document_trials')->insertOrIgnore([
            'user_id' => $user->id, 'started_at' => now(), 'source' => $source,
        ]) === 1;
    }
}
