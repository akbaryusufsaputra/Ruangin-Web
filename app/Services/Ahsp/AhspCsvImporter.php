<?php

namespace App\Services\Ahsp;

use App\Models\AhspItem;
use App\Models\AhspLibrary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * CSV import into a draft AHSP library. One row per component, item columns repeated
 * (or left blank to continue the item above):
 *
 *   kode_item, uraian, satuan, work_keys (a|b), jenis, komponen, satuan_komponen, koefisien, price_key, price_factor
 *
 * parse() never writes; apply() writes only a parse without errors.
 */
class AhspCsvImporter
{
    public const COLUMNS = ['kode_item', 'uraian', 'satuan', 'work_keys', 'jenis', 'komponen', 'satuan_komponen', 'koefisien', 'price_key', 'price_factor'];

    /**
     * @return array{items: array<string, array>, errors: list<array{line: int, messages: list<string>}>, rows: int}
     */
    public function parse(string $contents): array
    {
        $workKeys = array_keys(config('ahsp.work_keys'));
        $aliases = config('ahsp.kind_aliases');
        $items = [];
        $errors = [];
        $previousCode = null;
        $rows = CsvRows::read($contents, 'kode_item');

        foreach ($rows as ['line' => $line, 'cells' => $c]) {
            $c = array_pad($c, count(self::COLUMNS), '');
            [$code, $name, $unit, $keys, $kind, $compName, $compUnit, $coef, $priceKey, $factor] = $c;
            $messages = [];

            $code = $code !== '' ? $code : $previousCode;
            if ($code === null) {
                $errors[] = ['line' => $line, 'messages' => ['kode_item wajib diisi.']];

                continue;
            }
            if (mb_strlen($code) > 64) {
                $messages[] = 'kode_item maksimal 64 karakter.';
            }
            $previousCode = $code;

            $parsedKeys = array_values(array_unique(array_filter(array_map('trim', explode('|', $keys)), fn ($k) => $k !== '')));
            if ($unknown = array_diff($parsedKeys, $workKeys)) {
                $messages[] = 'work_key tidak dikenal: '.implode(', ', $unknown).'.';
            }

            if (! isset($items[$code])) {
                if ($name === '') {
                    $messages[] = 'uraian wajib diisi pada baris pertama item.';
                }
                if ($unit === '') {
                    $messages[] = 'satuan wajib diisi pada baris pertama item.';
                }
                if (! $messages) {
                    $items[$code] = ['code' => $code, 'name' => $name, 'unit' => $unit, 'work_keys' => $parsedKeys, 'components' => []];
                }
            } else {
                $item = $items[$code];
                if ($name !== '' && $name !== $item['name']) {
                    $messages[] = "uraian berbeda dengan baris sebelumnya untuk item {$code}.";
                }
                if ($unit !== '' && $unit !== $item['unit']) {
                    $messages[] = "satuan berbeda dengan baris sebelumnya untuk item {$code}.";
                }
                if ($parsedKeys && $parsedKeys !== $item['work_keys']) {
                    $messages[] = "work_keys berbeda dengan baris sebelumnya untuk item {$code}.";
                }
            }

            $kindValue = $aliases[strtolower($kind)] ?? null;
            if ($kindValue === null) {
                $messages[] = 'jenis harus material/bahan, labor/upah, atau equipment/alat.';
            }
            if ($compName === '') {
                $messages[] = 'komponen wajib diisi.';
            }
            if ($compUnit === '') {
                $messages[] = 'satuan_komponen wajib diisi.';
            }
            $coefValue = CsvRows::number($coef);
            if ($coefValue === null || $coefValue <= 0) {
                $messages[] = 'koefisien harus angka lebih dari 0.';
            }
            if (! preg_match('/^[A-Za-z0-9_.\-]{1,100}$/', $priceKey)) {
                $messages[] = 'price_key wajib diisi (huruf, angka, _ . -).';
            }
            $factorValue = $factor === '' ? 1.0 : CsvRows::number($factor);
            if ($factorValue === null || $factorValue <= 0) {
                $messages[] = 'price_factor harus angka lebih dari 0 (kosong = 1).';
            }

            if ($messages) {
                $errors[] = ['line' => $line, 'messages' => $messages];

                continue;
            }

            $items[$code]['components'][] = [
                'kind' => $kindValue,
                'name' => $compName,
                'unit' => $compUnit,
                'coefficient' => $coefValue,
                'price_key' => $priceKey,
                'price_factor' => $factorValue,
            ];
        }

        if (! $rows) {
            $errors[] = ['line' => 0, 'messages' => ['File CSV kosong.']];
        }

        return ['items' => $items, 'errors' => $errors, 'rows' => count($rows)];
    }

    /**
     * Writes a clean parse into the draft. Items are matched by code: a matching item gets
     * the CSV's name/unit/work_keys and its components replaced; $replace drops items not in the CSV.
     *
     * @return array{created: int, updated: int, deleted: int}
     */
    public function apply(AhspLibrary $library, array $items, bool $replace): array
    {
        return DB::transaction(function () use ($library, $items, $replace): array {
            $stats = ['created' => 0, 'updated' => 0, 'deleted' => 0];

            Model::withoutTouching(function () use ($library, $items, $replace, &$stats): void {
                $existing = $library->items()->get()->keyBy('code');
                if ($replace) {
                    // Not except(): item codes contain dots, which Arr::except reads as nesting.
                    foreach ($existing->filter(fn (AhspItem $i) => ! array_key_exists($i->code, $items)) as $code => $old) {
                        $old->delete();
                        $existing->forget($code);
                        $stats['deleted']++;
                    }
                }
                $sort = (int) $library->items()->max('sort');

                foreach ($items as $code => $data) {
                    /** @var AhspItem|null $item */
                    $item = $existing->get($code);
                    $fields = ['name' => $data['name'], 'unit' => $data['unit'], 'work_keys' => $data['work_keys']];
                    if ($item) {
                        $item->update($fields);
                        $item->components()->delete();
                        $stats['updated']++;
                    } else {
                        $item = $library->items()->create([...$fields, 'code' => $code, 'sort' => ++$sort]);
                        $stats['created']++;
                    }
                    foreach (array_values($data['components']) as $i => $component) {
                        $item->components()->create([...$component, 'sort' => $i + 1]);
                    }
                }
            });

            $library->touch();

            return $stats;
        });
    }
}
