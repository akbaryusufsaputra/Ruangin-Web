<?php

namespace Database\Seeders;

use App\Models\AhspItem;
use App\Models\AhspLibrary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The national AHSP (Permen PUPR 8/2023) from database/data/ahsp_nasional_2023.json: one
 * library object in the GET /api/v1/ahsp shape (no id/updated_at/published_at), items may
 * carry `source` and `verified`. Seeded as a published library. Idempotent: matched on
 * code + version, and items are only rewritten (and updated_at bumped) when they differ.
 */
class AhspNasionalSeeder extends Seeder
{
    /** Overridable data file (tests). */
    public static ?string $path = null;

    public function run(): void
    {
        $path = static::$path ?? database_path('data/ahsp_nasional_2023.json');
        if (! is_file($path)) {
            $this->command?->warn("AhspNasionalSeeder dilewati: {$path} belum ada.");

            return;
        }

        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data) || empty($data['code']) || empty($data['name']) || ! is_array($data['items'] ?? null)) {
            $this->command?->error("AhspNasionalSeeder: format {$path} tidak valid (butuh code, name, items).");

            return;
        }

        $workKeys = array_keys(config('ahsp.work_keys'));
        $kinds = config('ahsp.kind_aliases');
        $warnings = [];
        $items = [];
        foreach (array_values($data['items']) as $i => $item) {
            if (empty($item['code']) || empty($item['name']) || empty($item['unit'])) {
                $warnings[] = 'item #'.($i + 1).' tanpa code/name/unit dilewati';

                continue;
            }
            $keys = array_values(array_unique((array) ($item['work_keys'] ?? [])));
            if ($unknown = array_diff($keys, $workKeys)) {
                $warnings[] = "{$item['code']}: work_key tidak dikenal dibuang (".implode(', ', $unknown).')';
                $keys = array_values(array_intersect($keys, $workKeys));
            }
            $components = [];
            foreach (array_values((array) ($item['components'] ?? [])) as $c) {
                $kind = $kinds[strtolower((string) ($c['kind'] ?? ''))] ?? null;
                if (! $kind || empty($c['name']) || empty($c['price_key']) || ! is_numeric($c['coefficient'] ?? null)) {
                    $warnings[] = "{$item['code']}: komponen tidak valid dilewati";

                    continue;
                }
                $components[] = [
                    'kind' => $kind,
                    'name' => (string) $c['name'],
                    'unit' => (string) ($c['unit'] ?? ''),
                    'coefficient' => (float) $c['coefficient'],
                    'price_key' => (string) $c['price_key'],
                    'price_factor' => (float) ($c['price_factor'] ?? 1),
                ];
            }
            $items[] = [
                'code' => (string) $item['code'],
                'name' => (string) $item['name'],
                'unit' => (string) $item['unit'],
                'work_keys' => $keys,
                'overhead_pct' => isset($item['overhead_pct']) ? (float) $item['overhead_pct'] : null,
                'source' => isset($item['source']) ? mb_substr((string) $item['source'], 0, 500) : null,
                'verified' => (bool) ($item['verified'] ?? false),
                'components' => $components,
            ];
        }

        $version = (int) ($data['version'] ?? 1);
        $result = DB::transaction(function () use ($data, $version, $items): string {
            $library = AhspLibrary::firstOrNew(['code' => $data['code'], 'version' => $version]);
            $isNew = ! $library->exists;
            $library->fill([
                'name' => $data['name'],
                'region_code' => $data['region_code'] ?? null,
                'year' => (int) ($data['year'] ?? 2023),
                'overhead_pct' => (float) ($data['overhead_pct'] ?? 10),
            ]);
            if ($isNew) {
                $library->is_active = (bool) ($data['is_active'] ?? true);
            }
            $library->published_at ??= now();
            $library->save();

            if (! $isNew && $this->snapshot($library) == $items) {
                return 'tidak berubah';
            }

            Model::withoutTouching(function () use ($library, $items): void {
                $library->items()->get()->each->delete();
                foreach ($items as $i => $item) {
                    $components = $item['components'];
                    unset($item['components']);
                    $row = $library->items()->create([...$item, 'sort' => $i + 1]);
                    foreach ($components as $j => $component) {
                        $row->components()->create([...$component, 'sort' => $j + 1]);
                    }
                }
            });
            $library->touch();

            return $isNew ? 'dibuat' : 'diperbarui';
        });

        $this->command?->info("AhspNasionalSeeder: pustaka {$data['code']} v{$version} {$result} (".count($items).' item).');
        foreach (array_slice($warnings, 0, 20) as $w) {
            $this->command?->warn("  - {$w}");
        }
    }

    /** Current items in the same normalized shape as the seed, for the no-change check. */
    private function snapshot(AhspLibrary $library): array
    {
        return $library->items()->with('components')->get()->map(fn (AhspItem $item) => [
            'code' => $item->code,
            'name' => $item->name,
            'unit' => $item->unit,
            'work_keys' => array_values($item->work_keys ?? []),
            'overhead_pct' => $item->overhead_pct === null ? null : (float) $item->overhead_pct,
            'source' => $item->source,
            'verified' => (bool) $item->verified,
            'components' => $item->components->map(fn ($c) => [
                'kind' => $c->kind,
                'name' => $c->name,
                'unit' => $c->unit,
                'coefficient' => (float) $c->coefficient,
                'price_key' => $c->price_key,
                'price_factor' => (float) $c->price_factor,
            ])->all(),
        ])->all();
    }
}
