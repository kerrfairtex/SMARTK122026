<?php

declare(strict_types=1);

namespace SmartCampus\App;

use DateTimeImmutable;

/**
 * Display helpers. Return plain text: escape with View::e() when printing.
 */
final class Format
{
    /** RosarioSIS day letters, in week order (U = Sunday, H = Thursday). */
    private const DAYS = ['U' => 'Sun', 'M' => 'Mon', 'T' => 'Tue', 'W' => 'Wed', 'H' => 'Thu', 'F' => 'Fri', 'S' => 'Sat'];

    /** "2026-12-07" -> "Mon, Dec 7, 2026". Empty for missing or invalid dates. */
    public static function date(mixed $value): string
    {
        $date = self::parseDate($value);

        return $date ? $date->format('D, M j, Y') : '';
    }

    /** "MTWHF" -> "Mon–Fri"; "MWF" -> "Mon, Wed, Fri". */
    public static function days(string $letters): string
    {
        $letters = strtoupper($letters);

        if ($letters === '') {
            return '';
        }

        if (self::sameLetters($letters, 'MTWHF')) {
            return 'Mon–Fri';
        }

        $names = [];

        foreach (self::DAYS as $letter => $name) {
            if (str_contains($letters, $letter)) {
                $names[] = $name;
            }
        }

        return implode(', ', $names);
    }

    /**
     * Whether a class with these day letters meets on the given date.
     * No letters means every school day.
     */
    public static function meetsOn(string $letters, DateTimeImmutable $date): bool
    {
        if ($letters === '') {
            return true;
        }

        $letter = array_keys(self::DAYS)[(int) $date->format('w')];

        return str_contains(strtoupper($letters), $letter);
    }

    /** "08:00", "15:30" -> "8:00 AM – 3:30 PM". Unparseable times are shown as stored. */
    public static function timeRange(string $start, string $end): string
    {
        $parts = array_filter([self::time($start), self::time($end)], static fn (string $t): bool => $t !== '');

        return implode(' – ', $parts);
    }

    public static function personName(string $title, string $first, string $last): string
    {
        return trim(preg_replace('/\s+/', ' ', "$title $first $last") ?? '');
    }

    /**
     * Rich text saved by RosarioSIS (portal notes) as plain text.
     */
    public static function plainText(string $html): string
    {
        $text = preg_replace('/<(br|\/p|\/div|\/li)\b[^>]*>/i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
    }

    private static function time(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        $time = DateTimeImmutable::createFromFormat('!H:i', $value)
            ?: DateTimeImmutable::createFromFormat('!H:i:s', $value);

        return $time ? $time->format('g:i A') : $value;
    }

    private static function parseDate(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', substr($value, 0, 10));

        return $date ?: null;
    }

    private static function sameLetters(string $a, string $b): bool
    {
        $a = str_split($a);
        $b = str_split($b);
        sort($a);
        sort($b);

        return array_values(array_unique($a)) === array_values(array_unique($b));
    }
}
