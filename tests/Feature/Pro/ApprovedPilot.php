<?php

namespace Tests\Feature\Pro;

use App\Models\SuperPdpConnection as Link;
use Illuminate\Support\Facades\DB;

/** Previously approved accounts used by the business flow fixtures only. */
final class ApprovedPilot
{
    public static function seed(Link $link, bool $send = true): void
    {
        DB::table('einvoice_grants')->insert([
            'user_id' => $link->user_id, 'connection_id' => $link->id, 'company_id' => $link->company_id,
            'siren' => $link->siren, 'client_ref' => hash('sha256', $link->client_id),
            'action' => 'activate', 'send' => $send, 'receive' => (bool) $link->request_reception, 'created_at' => now(),
        ]);
    }
}
