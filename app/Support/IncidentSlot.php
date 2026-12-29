<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;

/** An exact, half-open slice of one chart hour, including a partial first or last hour. */
final readonly class IncidentSlot
{
    private const LOCAL = 'Indian/Mayotte';

    private const FORMAT = 'Y-m-d\TH:i';

    private function __construct(public CarbonImmutable $from, public CarbonImmutable $until) {}

    public function minutes(): array
    {
        return [intdiv($this->from->timestamp, 60), intdiv($this->until->timestamp, 60) - 1];
    }

    public static function selected(Request $request): ?self
    {
        if (! $request->hasAny(['debut', 'fin'])) {
            return null;
        }
        $input = $request->validate([
            'debut' => ['required', 'date_format:'.self::FORMAT],
            'fin' => ['required', 'date_format:'.self::FORMAT, 'after:debut'],
        ]);
        $from = CarbonImmutable::createFromFormat('!'.self::FORMAT, $input['debut'], self::LOCAL)->utc();
        $until = CarbonImmutable::createFromFormat('!'.self::FORMAT, $input['fin'], self::LOCAL)->utc();
        $end = CarbonImmutable::now('UTC')->startOfMinute();
        abort_if($until->gt($from->startOfHour()->addHour()) || $until->gt($end), 422);
        abort_if($from->lt($end->subWeek()), 410, 'Ce créneau ne fait plus partie des sept derniers jours.');

        return new self($from, $until);
    }

    public static function link(CarbonInterface $from, CarbonInterface $until): string
    {
        return route('admin.security-activity', [
            'debut' => $from->toImmutable()->timezone(self::LOCAL)->format(self::FORMAT),
            'fin' => $until->toImmutable()->timezone(self::LOCAL)->format(self::FORMAT),
        ]).'#sources';
    }

    public static function hourOf(string $timestamp, CarbonInterface $end): array
    {
        $hour = CarbonImmutable::parse($timestamp, 'UTC')->startOfHour();
        $from = $hour->max($end->toImmutable()->subWeek());
        $until = $hour->addHour()->min($end);

        return [
            'range' => $from->timezone(self::LOCAL)->format('H:i').' – '.$until->timezone(self::LOCAL)->format('H:i'),
            'url' => self::link($from, $until),
        ];
    }
}
