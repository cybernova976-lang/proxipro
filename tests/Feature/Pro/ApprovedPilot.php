<?php

namespace Tests\Feature\Pro;

use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use App\Services\EInvoicing\PartnerCommerce;
use Illuminate\Support\Facades\DB;

/** Previously approved accounts used by the business flow fixtures only. */
final class ApprovedPilot
{
    public static function subscriber(User $user): void
    {
        if (! $user->hasActiveProSubscription()) {
            $user->proSubscriptions()->create(['plan' => 'monthly', 'amount' => 9.99, 'status' => 'active', 'starts_at' => now()]);
        }
        if (! DB::table('einvoice_commercial_rules')->exists()) {
            DB::table('einvoice_commercial_rules')->insert([
                'budget_cents' => 1000, 'previous' => 0, 'created_at' => now(),
                'plans' => json_encode(['monthly' => ['revision' => 'test-only', 'volume' => 50]]),
            ]);
        }
    }

    public static function seed(Link $link, bool $send = true): void
    {
        $user = User::findOrFail($link->user_id);
        self::subscriber($user);
        DB::table('einvoice_grants')->insert([
            'commercial_ref' => PartnerCommerce::access($user)['reference'],
            'user_id' => $link->user_id, 'connection_id' => $link->id, 'company_id' => $link->company_id,
            'siren' => $link->siren, 'client_ref' => hash('sha256', $link->client_id),
            'action' => 'activate', 'send' => $send, 'receive' => (bool) $link->request_reception, 'created_at' => now(),
        ]);
    }
}
