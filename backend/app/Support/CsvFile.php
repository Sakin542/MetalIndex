<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/** Reads an uploaded CSV file: UTF-8 with or without BOM, separated by commas or semicolons, a header in the first row. */
final class CsvFile
{
    /**
     * @return array{list<string>, array<int, array<string, string|null>>} The header, and row number in the file => values by column
     *
     * @throws ValidationException
     */
    public static function read(string $path, int $maxRows): array
    {
        $fail = fn (string $message) => throw ValidationException::withMessages(['file' => [$message]]);
        $text = preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($path));
        mb_check_encoding($text, 'UTF-8') || $fail('Save the file as CSV UTF-8 and try again.');
        $first = strtok($text, "\r\n") ?: '';
        $separator = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $text);
        rewind($stream);

        $head = array_map(fn (?string $h) => trim((string) $h), fgetcsv($stream, separator: $separator, escape: '') ?: []);
        $rows = [];
        for ($number = 2; ($cells = fgetcsv($stream, separator: $separator, escape: '')) !== false; $number++) {
            $cells = array_map(fn (?string $c) => trim((string) $c) === '' ? null : trim((string) $c), $cells);
            if (array_filter($cells, fn ($c) => $c !== null) !== []) {
                $rows[$number] = array_combine($head, array_pad(array_slice($cells, 0, count($head)), count($head), null));
            }
            count($rows) <= $maxRows || $fail("A file can have at most {$maxRows} rows. Split it.");
        }
        fclose($stream);
        $rows !== [] || $fail('The file has no rows.');

        return [array_values(array_unique(array_filter($head, fn (string $h) => $h !== ''))), $rows];
    }
}
