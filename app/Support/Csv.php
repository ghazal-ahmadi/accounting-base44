<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Minimal CSV writer for exports (Excel compatible, comma separated, UTF-8).
 */
final class Csv
{
    /**
     * @param list<string> $headers
     * @param iterable<array<int|string, mixed>> $rows
     */
    public static function build(array $headers, iterable $rows): string
    {
        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            return '';
        }

        fputcsv($handle, $headers, ',', '"', '\\', "\r\n");

        foreach ($rows as $row) {
            fputcsv($handle, array_map(static fn ($value): string => (string) $value, array_values($row)), ',', '"', '\\', "\r\n");
        }

        rewind($handle);
        $content = (string) stream_get_contents($handle);
        fclose($handle);

        return $content;
    }

    public static function filename(string $prefix): string
    {
        return $prefix . '-' . date('Ymd-His') . '.csv';
    }
}
