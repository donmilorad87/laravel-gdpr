<?php

namespace BlazingSun\Gdpr\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

final class Csv
{
    /** Spreadsheets run cells starting with these as formulas (CSV injection). */
    private const FORMULA_START = ['=', '+', '-', '@', "\t", "\r"];

    public static function safe(mixed $value): string
    {
        $text = match (true) {
            $value === null => '',
            is_bool($value) => $value ? '1' : '0',
            is_array($value) => implode(', ', array_map('strval', $value)),
            default => (string) $value,
        };

        return $text !== '' && in_array($text[0], self::FORMULA_START, true) ? "'".$text : $text;
    }

    /**
     * UTF-8 (with BOM, so Excel reads it as UTF-8) download.
     *
     * @param  iterable<array<int, mixed>>  $rows
     */
    public static function download(string $filename, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, array_map(self::safe(...), $header), escape: '');
            foreach ($rows as $row) {
                fputcsv($out, array_map(self::safe(...), $row), escape: '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
