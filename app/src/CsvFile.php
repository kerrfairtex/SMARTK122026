<?php

declare(strict_types=1);

namespace SmartCampus\App;

/**
 * Builds a CSV download that opens cleanly in Excel.
 */
final class CsvFile
{
    /**
     * @param list<list<mixed>> $rows
     * @return array{name:string, type:string, body:string}
     */
    public static function build(string $title, array $rows): array
    {
        $out = fopen('php://memory', 'w+');

        // UTF-8 BOM so Excel shows ñ and accents correctly.
        fwrite($out, "\xEF\xBB\xBF");

        foreach ($rows as $row) {
            fputcsv($out, array_map(self::cell(...), $row), ',', '"', '');
        }

        rewind($out);
        $body = (string) stream_get_contents($out);
        fclose($out);

        return [
            'name' => trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', $title), '_') . '.csv',
            'type' => 'text/csv; charset=utf-8',
            'body' => $body,
        ];
    }

    /**
     * Names come from the public application form: a value Excel would run
     * as a formula (=, +, @, -) is prefixed with ' so it stays plain text.
     */
    private static function cell(mixed $value): mixed
    {
        if (!is_string($value) || $value === '' || is_numeric($value)) {
            return $value;
        }

        return in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $value : $value;
    }
}
