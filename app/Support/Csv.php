<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV downloads. Every text cell goes through cell(): a value that a spreadsheet would run as a
 * formula (it starts with =, +, -, @, tab or carriage return – "CSV injection") gets a leading
 * apostrophe, so a name typed by a user can never execute in the reader's Excel.
 */
class Csv
{
    public static function cell(mixed $value): mixed
    {
        if (! is_string($value) || $value === '' || is_numeric($value)) {
            return $value;
        }

        return in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }

    /** @param array<int|string, mixed> $row */
    public static function row(array $row): array
    {
        return array_map(self::cell(...), $row);
    }

    /**
     * Stream the rows as a UTF-8 CSV file. The byte-order mark makes Excel read Bangla text correctly.
     *
     * @param  iterable<array<int|string, mixed>>  $rows
     */
    public static function download(iterable $rows, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($out, self::row($row));
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
