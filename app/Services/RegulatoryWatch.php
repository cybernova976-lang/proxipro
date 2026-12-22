<?php

namespace App\Services;

use App\Models\RegulatoryEvent;
use App\Models\RegulatorySource;
use App\Support\CommercialIdentity;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use UnexpectedValueException;

final class RegulatoryWatch
{
    public function __construct(private RegulationReader $reader) {}

    public static function periods(): array
    {
        return [CommercialIdentity::semester(today()), CommercialIdentity::semester(today()->addMonthsNoOverflow(6))];
    }

    public static function needsAttention(): bool
    {
        return RegulatoryEvent::where('state', 'pending')->exists()
            || RegulatorySource::whereNotNull('issue')->orWhereNull('succeeded_at')
                ->orWhere('succeeded_at', '<', now()->subHours(36))->exists()
            || ! RegulatoryEvent::effectiveRate(CommercialIdentity::semester(today()));
    }

    /** Fetch outside transactions. Serialize the scheduled and manual scans for a given topic. */
    public function check(string $topic): bool
    {
        $lock = Cache::lock('regulation:'.$topic, 60);
        if (! $lock->get()) {
            return false;
        }
        try {
            try {
                $data = $this->reader->read($topic);
                if ($topic === 'interest') {
                    $previous = CommercialIdentity::semester(today()->subMonthsNoOverflow(6));
                    $current = CommercialIdentity::semester(today());
                    if (! isset($data[$previous]) && ! isset($data[$current])) {
                        throw new UnexpectedValueException('Le tableau des taux semble trop ancien.');
                    }
                    $last = RegulatorySource::findOrFail($topic)->snapshot;
                    foreach (self::periods() as $period) {
                        if (isset($last[$period]) && ! isset($data[$period])) {
                            throw new UnexpectedValueException('Le taux précédemment relevé pour '.$period.' manque dans le tableau.');
                        }
                    }
                }
            } catch (ConnectionException|UnexpectedValueException $e) {
                $message = $e instanceof ConnectionException ? 'Connexion à la source impossible.' : $e->getMessage();
                DB::transaction(function () use ($topic, $message) {
                    $source = RegulatorySource::lockForUpdate()->findOrFail($topic);
                    if ($source->issue !== $message) {
                        $this->record($topic, 'incident', $message);
                    }
                    $source->update(['issue' => $message, 'checked_at' => now()]);
                });

                return false;
            }

            DB::transaction(function () use ($topic, $data) {
                $source = RegulatorySource::lockForUpdate()->findOrFail($topic);
                if ($source->issue) {
                    $this->record($topic, 'recovered', 'Accès à la source rétabli.');
                }
                if (! $source->snapshot) {
                    $this->record($topic, 'baseline', 'Premier relevé pour les prochaines comparaisons.');
                }
                if ($topic === 'interest') {
                    $this->compareRates($data, $source->snapshot ?? []);
                    $snapshot = $data;
                } else {
                    $snapshot = array_keys($data);
                    if ($source->snapshot) {
                        $added = array_diff($snapshot, $source->snapshot);
                        $removed = array_diff($source->snapshot, $snapshot);
                        if ($added || $removed) {
                            $summary = match (true) {
                                ! $added => 'Une partie du contenu de la fiche a été retirée.',
                                ! $removed => 'La source a ajouté du contenu.',
                                default => 'Le contenu de la fiche a changé.',
                            };
                            if ($added) {
                                $summary .= ' Extrait · '.Str::words($data[reset($added)], 15, '…');
                            }
                            $this->record($topic, 'pending', Str::limit($summary, 300));
                        }
                    }
                }
                $source->update(['snapshot' => $snapshot, 'issue' => null, 'checked_at' => now(), 'succeeded_at' => now()]);
            });

            return true;
        } finally {
            $lock->release();
        }
    }

    private function compareRates(array $rates, array $last): void
    {
        foreach (self::periods() as $period) {
            $rate = $rates[$period] ?? null;
            if ($rate === null || ($last[$period] ?? null) === $rate) {
                continue;
            }
            // A new official observation replaces only unreviewed automatic proposals.
            $pending = RegulatoryEvent::where('period', $period)->where('state', 'pending')->first();
            if ($pending && ($pending->rate === $rate || $pending->reference)) {
                continue;
            }
            $pending?->update(['state' => 'superseded']);
            if (RegulatoryEvent::effectiveRate($period)?->rate !== $rate) {
                $this->record('interest', 'pending', 'Nouveau taux professionnel relevé sur Service Public.', $period, $rate);
            }
        }
    }

    private function record(string $topic, string $state, string $summary, ?string $period = null, ?int $rate = null): void
    {
        RegulatoryEvent::create(compact('topic', 'state', 'summary', 'period', 'rate'));
    }
}
