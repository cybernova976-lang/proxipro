<?php

namespace App\Console\Commands;

use App\Models\RegulatorySource;
use App\Services\RegulatoryWatch;
use Illuminate\Console\Command;
use Throwable;

final class CheckRegulations extends Command
{
    protected $signature = 'regulations:check {--due : Vérifier les sources du jour et réessayer les échecs après trois heures}';

    protected $description = 'Comparer les publications officielles sans modifier les règles de facturation';

    public function handle(RegulatoryWatch $watch): int
    {
        $failed = 0;
        foreach (config('regulations') as $topic => $spec) {
            $source = RegulatorySource::firstOrCreate(['topic' => $topic]);
            if ($this->option('due') && $source->checked_at) {
                $last = $source->checked_at;
                if ($source->issue ? $last->gt(now()->subHours(3))
                    : $last->timezone('Indian/Mayotte')->isSameDay(now('Indian/Mayotte'))) {
                    continue;
                }
            }
            try {
                $ok = $watch->check($topic);
            } catch (Throwable $e) {
                report($e);
                $ok = false;
            }
            $failed += (int) ! $ok;
            $this->line($spec['name'].($ok ? ' · OK' : ' · À vérifier'));
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
