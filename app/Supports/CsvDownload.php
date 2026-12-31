<?php

namespace App\Supports;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sends rows as a CSV file, one at a time, so a long list does not fill the memory.
 */
final class CsvDownload
{
    /**
     * @param  array<int, string>  $headings
     * @param  iterable<array<int, string|int|null>>  $rows
     */
    public static function make(string $filename, array $headings, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headings, $rows): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\u{FEFF}"); // Without it Excel misreads accented names.
            fputcsv($output, $headings, escape: '');

            foreach ($rows as $row) {
                fputcsv($output, array_map(self::safe(...), $row), escape: '');
            }

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    /**
     * Visitors wrote these values. A spreadsheet runs a cell that starts like a formula; the quote
     * makes it text. Phone numbers such as +234… are harmless and stay as they are.
     */
    private static function safe(string|int|null $value): string
    {
        $value = (string) $value;

        return preg_match('/^\s*[=+\-@]|^[\t\r\n]/', $value) === 1 && preg_match('/^\+?\d+$/D', $value) !== 1 ? "'{$value}" : $value;
    }
}
