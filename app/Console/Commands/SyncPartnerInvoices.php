<?php

namespace App\Console\Commands;

use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use App\Services\DocumentAccess;
use App\Services\EInvoicing\PartnerGrants;
use App\Services\EInvoicing\PartnerSync;
use Illuminate\Console\Command;
use Throwable;

final class SyncPartnerInvoices extends Command
{
    protected $signature = 'einvoices:sync-partners';

    protected $description = 'Relève les factures et événements des entreprises volontaires sans effectuer de dépôt';

    public function handle(PartnerSync $sync): int
    {
        if (config('einvoicing.partner.auto_sync') !== true) {
            $this->info('Relève automatique désactivée.');

            return self::SUCCESS;
        }
        $ok = $failed = 0;
        $links = Link::where('auto_sync', true)->whereNull('disabled_at')
            ->where(fn ($q) => $q->whereNull('retry_at')->orWhere('retry_at', '<=', now()))->lazyById(25);
        foreach ($links as $link) {
            try {
                $user = User::find($link->user_id);
                if (! $user || (config('einvoicing.controlled') && ! \App\Services\EInvoicing\RecurringExchange::polling($user, $link))
                    || ! PartnerGrants::allows($user, $link, 'automatic') || DocumentAccess::for($user)['readonly']) {
                    continue;
                }
                $sync->run($user, true);
                $ok++;
            } catch (Throwable) {
                // Never print response bodies, tokens, names or document numbers.
                $failed++;
            }
        }
        $this->info("Relèves terminées : $ok. À contrôler : $failed.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
