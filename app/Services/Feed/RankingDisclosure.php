<?php

namespace App\Services\Feed;

use Carbon\CarbonImmutable;

final class RankingDisclosure
{
    /**
     * Date d'effet annoncée des nouvelles règles de mise en avant (« À la une »,
     * « Remontée automatique », Urgent pour toute la durée de la demande),
     * lue dans config('feed.sponsored.effective_at') (FEED_SPONSORED_EFFECTIVE_AT).
     * Formats acceptés : AAAA-MM-JJ ou JJ/MM/AAAA. Vide ou illisible : aucune
     * date n'est inventée.
     */
    public function sponsoredEffectiveDate(): ?CarbonImmutable
    {
        $value = config('feed.sponsored.effective_at');
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        // Lecture stricte, avec contrôle aller-retour : 2026-02-30, « tomorrow » ou une
        // date ambiguë sont rejetés ; 05/12/2026 se lit 5 décembre (format français).
        $value = trim($value);
        $timezone = new \DateTimeZone((string) config('app.timezone', 'UTC'));
        foreach (['!Y-m-d', '!d/m/Y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $value, $timezone);
            if ($date && $date->format(ltrim($format, '!')) === $value) {
                return CarbonImmutable::instance($date)->startOfDay();
            }
        }

        return null;
    }

    /** « à compter du 25/11/2026 », ou la formule d'attente si la date n'est pas fixée. */
    public function sponsoredEffectiveLabel(): string
    {
        $date = $this->sponsoredEffectiveDate();

        return $date
            ? 'à compter du '.$date->format('d/m/Y')
            : 'à une date annoncée au moins 15 jours à l’avance';
    }
}
