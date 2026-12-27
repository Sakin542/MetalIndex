<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV downloads that are safe to open in Excel, LibreOffice or Google Sheets.
 */
final class Csv
{
    /**
     * A cell that starts with = + - @ (or a tab / carriage return before one)
     * would run as a formula. A leading apostrophe makes it plain text. A plain number
     * cannot run, so -23.71 stays a number.
     */
    public static function cell(mixed $value): string
    {
        $text = (string) $value;

        return preg_match('/^-?\d+(\.\d+)?$/D', $text) !== 1 && preg_match('/^[\s]*[=+\-@]|^[\t\r]/', $text) === 1 ? "'".$text : $text;
    }

    /**
     * @param  list<string>  $header
     * @param  iterable<list<mixed>>  $rows
     */
    public static function download(string $filename, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF"); // Excel needs the BOM to read UTF-8
            fputcsv($out, $header, escape: '');

            foreach ($rows as $row) {
                fputcsv($out, array_map(self::cell(...), $row), escape: '');
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
