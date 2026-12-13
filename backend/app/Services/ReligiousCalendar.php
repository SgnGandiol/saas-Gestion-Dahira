<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use IntlCalendar;

/**
 * Fêtes religieuses célébrées au Sénégal, calculées depuis le calendrier hégirien.
 *
 * Base : calendrier Umm al-Qura (ICU) + 1 jour, ce qui correspond le plus souvent à
 * l'observation de la lune au Sénégal (ex. Magal 23/08/2024 et 13/08/2025,
 * Tabaski 17/06/2024 et 07/06/2025). Ce n'est qu'une estimation : la date réelle
 * dépend de l'annonce officielle, que le bureau confirme ou corrige (religious_dates).
 */
final class ReligiousCalendar
{
    public const SENEGAL_OFFSET_DAYS = 1;

    /** clé => [libellé, mois hégirien, jour, précision] */
    public const FEASTS = [
        'tamkharit'   => ['Tamkharit (Achoura)', 1, 10, '10 Muharram'],
        'magal_touba' => ['Grand Magal de Touba', 2, 18, '18 Safar — départ de Cheikh Ahmadou Bamba en exil'],
        'gamou'       => ['Gamou (Maouloud)', 3, 12, '12 Rabi al-Awwal — la veillée a lieu la nuit précédente'],
        // Célébrée au Sénégal fin Rajab (ex. 5 janvier 2027 = 26 Rajab 1448 + décalage sénégalais)
        'kazu_rajab'  => ['Kazu Rajab', 7, 26, 'Fin Rajab — Serigne Fallou Mbacké'],
        'ramadan'     => ['Début du Ramadan', 9, 1, '1er Ramadan'],
        'korite'      => ['Korité', 10, 1, '1er Shawwal — fin du Ramadan'],
        'tabaski'     => ['Tabaski', 12, 10, '10 Dhul-Hijja'],
    ];

    public static function isFeast(string $key): bool
    {
        return isset(self::FEASTS[$key]);
    }

    /** Date estimée (Sénégal) d'une fête pour une année hégirienne. */
    public static function estimate(string $feast, int $hijriYear): CarbonImmutable
    {
        [, $month, $day] = self::FEASTS[$feast];
        $cal = IntlCalendar::createInstance('UTC', '@calendar=islamic-umalqura');
        $cal->clear();
        $cal->set($hijriYear, $month - 1, $day);

        return CarbonImmutable::createFromTimestampUTC(intdiv((int) $cal->getTime(), 1000))
            ->startOfDay()
            ->addDays(self::SENEGAL_OFFSET_DAYS);
    }

    /** Année hégirienne d'une date grégorienne. */
    public static function hijriYear(CarbonImmutable $date): int
    {
        $cal = IntlCalendar::createInstance('UTC', '@calendar=islamic-umalqura');
        $cal->setTime($date->startOfDay()->getTimestamp() * 1000);

        return $cal->get(IntlCalendar::FIELD_YEAR);
    }

    /**
     * Fêtes entre deux dates incluses.
     *
     * @param  array<string, string>  $confirmed  « clé:année » => date AAAA-MM-JJ confirmée par le bureau
     * @return list<array{feast: string, label: string, details: string, hijri_year: int, date: string, estimated: bool, estimated_date: string}>
     */
    public static function between(CarbonImmutable $from, CarbonImmutable $to, array $confirmed = []): array
    {
        $items = [];
        for ($y = self::hijriYear($from) - 1; $y <= self::hijriYear($to) + 1; $y++) {
            foreach (self::FEASTS as $key => [$label, , , $details]) {
                $estimated = self::estimate($key, $y)->toDateString();
                $date      = $confirmed["$key:$y"] ?? $estimated;
                if ($date < $from->toDateString() || $date > $to->toDateString()) {
                    continue;
                }
                $items[] = [
                    'feast'          => $key,
                    'label'          => $label,
                    'details'        => $details,
                    'hijri_year'     => $y,
                    'date'           => $date,
                    'estimated'      => ! isset($confirmed["$key:$y"]),
                    'estimated_date' => $estimated,
                ];
            }
        }
        usort($items, fn ($a, $b) => strcmp($a['date'], $b['date']));

        return $items;
    }
}
