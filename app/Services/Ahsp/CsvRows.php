<?php

namespace App\Services\Ahsp;

/**
 * Reads an uploaded CSV the way admins actually save one: UTF-8 with or without BOM,
 * comma or semicolon separated (Excel with Indonesian locale uses ";"), optional header
 * row, blank lines ignored. Numbers accept "0,3", "0.3" and "72.000".
 */
class CsvRows
{
    /** @return list<array{line: int, cells: list<string>}> */
    public static function read(string $contents, string $headerFirstCell): array
    {
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;
        $lines = preg_split('/\r\n|\n|\r/', $contents) ?: [];
        $first = collect($lines)->first(fn ($l) => trim($l) !== '') ?? '';
        $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';

        $rows = [];
        foreach ($lines as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            $cells = array_map(fn ($c) => trim((string) $c), str_getcsv($line, $delimiter, '"', ''));
            if (implode('', $cells) === '') {
                continue;
            }
            if ($rows === [] && strtolower($cells[0] ?? '') === $headerFirstCell) {
                continue; // header row
            }
            $rows[] = ['line' => $i + 1, 'cells' => $cells];
        }

        return $rows;
    }

    public static function number(string $value): ?float
    {
        $v = str_replace([' ', "\u{00A0}"], '', $value);
        if ($v === '') {
            return null;
        }
        if (str_contains($v, ',') && str_contains($v, '.')) {
            // 1.234,5 (id) or 1,234.5 (en): the last separator is the decimal one.
            $v = strrpos($v, ',') > strrpos($v, '.')
                ? str_replace(',', '.', str_replace('.', '', $v))
                : str_replace(',', '', $v);
        } elseif (substr_count($v, ',') === 1) {
            $v = str_replace(',', '.', $v);
        }

        return is_numeric($v) ? (float) $v : null;
    }

    /** Rupiah: "72000", "72.000", "Rp 72.000", "72000,00". */
    public static function rupiah(string $value): ?int
    {
        $v = preg_replace('/^rp\.?/i', '', str_replace([' ', "\u{00A0}"], '', $value)) ?? '';
        if (preg_match('/^\d{1,3}([.,]\d{3})+$/', $v)) {
            return (int) preg_replace('/\D/', '', $v);
        }
        $n = self::number($v);

        return $n === null ? null : (int) round($n);
    }
}
