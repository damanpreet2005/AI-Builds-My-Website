<?php

namespace App\Services\Facts;

/**
 * Listings often give hours one day per line ("MONDAY: 10 AM to 12 PM", ...).
 * Those lines are one weekly schedule, not seven answers that disagree, so
 * hour facts from the same source are merged into a single fact before
 * conflicts are checked. Days with the same hours are collapsed:
 * seven identical lines become "Every day: 10:00 AM to 12:00 PM".
 */
class HoursMerger
{
    private const DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    private const SHORT = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

    /** @param  array<int, array>  $rows  fact rows before storing */
    public static function merge(array $rows): array
    {
        $groups = [];
        foreach ($rows as $i => $r) {
            if (($r['field'] ?? null) === 'hours' && isset($r['source_id'])) {
                $groups[$r['source_id']][] = $i;
            }
        }

        foreach ($groups as $indexes) {
            if (count($indexes) < 2) {
                continue;
            }
            $lines = array_map(fn ($i) => trim((string) $rows[$i]['value']), $indexes);
            $schedule = self::schedule($lines);
            if ($schedule === null) {
                continue; // not a per-day list; leave it for the owner to sort out
            }

            $first = $rows[$indexes[0]];
            $quotes = array_values(array_unique(array_filter(array_map(fn ($i) => trim((string) ($rows[$i]['quote'] ?? '')), $indexes))));
            $first['value'] = $schedule;
            $first['quote'] = mb_substr(implode(' … ', $quotes), 0, 400);
            $rows[$indexes[0]] = $first;
            foreach (array_slice($indexes, 1) as $i) {
                unset($rows[$i]);
            }
        }

        return array_values($rows);
    }

    /**
     * Each line must start with a day name ("Monday: ...", "TUE - ..."); otherwise null.
     *
     * @param  string[]  $lines
     */
    public static function schedule(array $lines): ?string
    {
        $byDay = [];
        foreach ($lines as $line) {
            if (! preg_match('/^\s*(mon|tue|wed|thu|fri|sat|sun)[a-z]*\.?\s*[:\-–—]?\s*(.+)$/iu', $line, $m)) {
                return null;
            }
            $day = array_search(strtolower(substr($m[1], 0, 3)), array_map(fn ($d) => substr($d, 0, 3), self::DAYS), true);
            $byDay[$day] = trim($m[2]);
        }
        ksort($byDay);

        // Collapse runs of consecutive days with the same hours.
        $out = [];
        $runStart = null;
        $prevDay = null;
        $prevTimes = null;
        foreach ($byDay as $day => $times) {
            if ($runStart !== null && $day === $prevDay + 1 && strcasecmp($times, $prevTimes) === 0) {
                $prevDay = $day;

                continue;
            }
            if ($runStart !== null) {
                $out[] = [$runStart, $prevDay, $prevTimes];
            }
            [$runStart, $prevDay, $prevTimes] = [$day, $day, $times];
        }
        $out[] = [$runStart, $prevDay, $prevTimes];

        if (count($out) === 1 && $out[0][0] === 0 && $out[0][1] === 6) {
            return 'Every day: '.$out[0][2];
        }

        return implode("\n", array_map(fn ($r) => ($r[0] === $r[1] ? self::SHORT[$r[0]] : self::SHORT[$r[0]].'–'.self::SHORT[$r[1]]).': '.$r[2], $out));
    }
}
