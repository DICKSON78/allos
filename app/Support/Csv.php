<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Csv
{
    /** @param iterable<array<int, mixed>> $rows */
    public static function download(string $name, array $head, iterable $rows): StreamedResponse
    {
        AuditLog::write('exported', 'List', null, $name);

        return response()->streamDownload(function () use ($head, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $head, escape: '');

            foreach ($rows as $row) {
                fputcsv($out, array_map(self::cell(...), $row), escape: '');
            }

            fclose($out);
        }, "{$name}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Reads an uploaded table whose first line names the columns, in any order. Excel may use semicolons.
     *
     * @param  list<string>  $needed
     * @return list<array<string, string|null>> keyed by column, one for each filled line; index 0 is line 2 of the file
     */
    public static function read(UploadedFile $file, array $needed, int $max = 500): array
    {
        $fail = fn (string $message) => throw ValidationException::withMessages(['file' => $message]);
        $text = preg_replace('/^\xEF\xBB\xBF/', '', (string) $file->get());

        if (! mb_check_encoding($text, 'UTF-8')) {
            $fail('Save the file as "CSV UTF-8" and try again.');
        }

        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $text);
        rewind($stream);
        $first = strtok($text, "\r\n") ?: '';
        $split = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $head = array_map(fn ($h) => str_replace(' ', '_', mb_strtolower(trim((string) $h))), fgetcsv($stream, null, $split, escape: '') ?: []);
        $missing = array_diff($needed, $head);

        if ($missing) {
            $fail('These columns are missing: '.implode(', ', $missing).'.');
        }

        $rows = [];

        while (($line = fgetcsv($stream, null, $split, escape: '')) !== false) {
            if (array_filter($line, fn ($v) => trim((string) $v) !== '')) {
                $rows[] = array_combine($head, array_map(fn ($v) => ($v = trim((string) $v)) === '' ? null : $v, array_pad(array_slice($line, 0, count($head)), count($head), '')));
            }
        }

        if (! $rows || count($rows) > $max) {
            $fail($rows ? "Use at most {$max} lines in one file." : 'The file has no lines under the column names.');
        }

        return $rows;
    }

    /** Stops spreadsheets from running user text as a formula. */
    public static function cell(mixed $value): string
    {
        $value = (string) $value;

        return $value !== '' && ! is_numeric($value) && str_contains("=+-@\t\r", $value[0]) ? "'".$value : $value;
    }
}
