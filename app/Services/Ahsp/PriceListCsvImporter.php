<?php

namespace App\Services\Ahsp;

use App\Models\PriceList;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * CSV import into a draft price list: price_key, label, unit, price_idr (one row per price).
 * parse() never writes; apply() writes only a parse without errors.
 */
class PriceListCsvImporter
{
    public const COLUMNS = ['price_key', 'label', 'unit', 'price_idr'];

    /**
     * @return array{entries: array<string, array>, errors: list<array{line: int, messages: list<string>}>, rows: int}
     */
    public function parse(string $contents): array
    {
        $entries = [];
        $errors = [];
        $rows = CsvRows::read($contents, 'price_key');

        foreach ($rows as ['line' => $line, 'cells' => $c]) {
            [$key, $label, $unit, $price] = array_pad($c, 4, '');
            $messages = [];

            if (! preg_match('/^[A-Za-z0-9_.\-]{1,100}$/', $key)) {
                $messages[] = 'price_key wajib diisi (huruf, angka, _ . -).';
            } elseif (isset($entries[$key])) {
                $messages[] = "price_key {$key} sudah ada di baris {$entries[$key]['line']}.";
            }
            if ($label === '') {
                $messages[] = 'label wajib diisi.';
            }
            if ($unit === '') {
                $messages[] = 'unit wajib diisi.';
            }
            $value = CsvRows::rupiah($price);
            if ($value === null || $value < 0) {
                $messages[] = 'price_idr harus angka rupiah 0 atau lebih.';
            }

            if ($messages) {
                $errors[] = ['line' => $line, 'messages' => $messages];

                continue;
            }
            $entries[$key] = ['price_key' => $key, 'label' => mb_substr($label, 0, 255), 'unit' => mb_substr($unit, 0, 30), 'price_idr' => $value, 'line' => $line];
        }

        if (! $rows) {
            $errors[] = ['line' => 0, 'messages' => ['File CSV kosong.']];
        }

        return ['entries' => $entries, 'errors' => $errors, 'rows' => count($rows)];
    }

    /** @return array{created: int, updated: int, deleted: int} */
    public function apply(PriceList $list, array $entries, bool $replace): array
    {
        return DB::transaction(function () use ($list, $entries, $replace): array {
            $stats = ['created' => 0, 'updated' => 0, 'deleted' => 0];

            Model::withoutTouching(function () use ($list, $entries, $replace, &$stats): void {
                $existing = $list->entries()->get()->keyBy('price_key');
                if ($replace) {
                    $stats['deleted'] = $list->entries()->whereNotIn('price_key', array_keys($entries))->delete();
                }
                foreach ($entries as $key => $data) {
                    $fields = ['label' => $data['label'], 'unit' => $data['unit'], 'price_idr' => $data['price_idr']];
                    if ($entry = $existing->get($key)) {
                        $entry->update($fields);
                        $stats['updated']++;
                    } else {
                        $list->entries()->create([...$fields, 'price_key' => $key]);
                        $stats['created']++;
                    }
                }
            });

            $list->touch();

            return $stats;
        });
    }
}
