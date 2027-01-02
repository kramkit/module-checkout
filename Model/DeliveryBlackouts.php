<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

/** Store-local civil dates. Ranges stay compact even for multi-year closures. */
class DeliveryBlackouts
{
    /** @return array{string, string, string}|null Method, first date and last date (inclusive). */
    public static function parse(string $entry): ?array
    {
        $parts = array_map('trim', explode('|', $entry));
        if (count($parts) === 1) {
            array_unshift($parts, '*');
        }
        if (count($parts) !== 2 || !preg_match('/^(?:\*|[a-zA-Z0-9_.-]+)$/D', $parts[0])) {
            return null;
        }
        $dates = array_map('trim', explode('..', $parts[1]));
        if (count($dates) > 2) {
            return null;
        }
        foreach ($dates as $date) {
            if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $match)
                || !checkdate((int)$match[2], (int)$match[3], (int)$match[1])) {
                return null;
            }
        }
        $end = $dates[1] ?? $dates[0];
        return $end < $dates[0] ? null : [$parts[0], $dates[0], $end];
    }

    /** @return array<int, string> Nonempty entries with their original positions. */
    public static function entries(string $raw): array
    {
        return array_filter(array_map('trim', preg_split('/[,\r\n]+/', $raw)), 'strlen');
    }

    /** @return array<string, string> Disjoint intervals indexed by start date, earliest first. */
    public static function intervals(string $raw, string $method): array
    {
        $ranges = [];
        foreach (self::entries($raw) as $entry) {
            $range = self::parse($entry);
            if ($range === null || ($range[0] !== '*' && $range[0] !== $method)) {
                continue;
            }
            [, $start, $end] = $range;
            $ranges[$start] = max($ranges[$start] ?? $end, $end);
        }
        ksort($ranges);
        $merged = [];
        foreach ($ranges as $start => $end) {
            $last = array_key_last($merged);
            if ($last !== null && $start <= $merged[$last]) {
                $merged[$last] = max($merged[$last], $end);
            } else {
                $merged[$start] = $end;
            }
        }
        return $merged;
    }
}
