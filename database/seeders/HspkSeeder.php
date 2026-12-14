<?php

namespace Database\Seeders;

use App\Models\PriceList;
use App\Models\Region;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Official regional price lists (HSPK) from database/data/hspk_*.json, each
 * {name, region_code, year, source, entries:[{price_key,label,unit,price_idr,...}]}.
 * Seeded as published lists. Idempotent: matched on region + year + name, and
 * entries are only rewritten (updated_at bumped) when they differ.
 */
class HspkSeeder extends Seeder
{
    /** Overridable data folder (tests). */
    public static ?string $dir = null;

    public function run(): void
    {
        $files = glob((static::$dir ?? database_path('data')).'/hspk_*.json') ?: [];
        if ($files === []) {
            $this->command?->warn('HspkSeeder dilewati: belum ada database/data/hspk_*.json.');

            return;
        }
        foreach ($files as $file) {
            $this->seedFile($file);
        }
    }

    private function seedFile(string $file): void
    {
        $name = basename($file);
        $data = json_decode((string) file_get_contents($file), true);
        if (! is_array($data) || empty($data['name']) || empty($data['region_code'])
            || empty($data['year']) || ! is_array($data['entries'] ?? null)) {
            $this->command?->error("HspkSeeder: format {$name} tidak valid.");

            return;
        }
        if (! Region::query()->where('code', $data['region_code'])->exists()) {
            $this->command?->error("HspkSeeder: wilayah {$data['region_code']} ({$name}) belum ada; jalankan RegionSeeder dulu.");

            return;
        }

        $entries = [];
        foreach ($data['entries'] as $e) {
            $key = (string) ($e['price_key'] ?? '');
            $price = (int) ($e['price_idr'] ?? 0);
            if ($key === '' || $price <= 0) {
                continue;
            }
            $entries[$key] = [
                'price_key' => $key,
                'label' => (string) ($e['label'] ?? $key),
                'unit' => (string) ($e['unit'] ?? ''),
                'price_idr' => $price,
            ];
        }
        ksort($entries);
        $entries = array_values($entries);

        $result = DB::transaction(function () use ($data, $entries): string {
            $list = PriceList::firstOrNew([
                'region_code' => $data['region_code'],
                'year' => (int) $data['year'],
                'name' => $data['name'],
            ]);
            $isNew = ! $list->exists;
            if ($isNew) {
                $list->is_active = true;
            }
            $list->published_at ??= now();
            $list->save();

            $current = $list->entries()->get(['price_key', 'label', 'unit', 'price_idr'])
                ->map(fn ($e) => [
                    'price_key' => $e->price_key,
                    'label' => $e->label,
                    'unit' => $e->unit,
                    'price_idr' => (int) $e->price_idr,
                ])->all();
            if (! $isNew && $current == $entries) {
                return 'tidak berubah';
            }

            Model::withoutTouching(function () use ($list, $entries): void {
                $list->entries()->delete();
                foreach ($entries as $e) {
                    $list->entries()->create($e);
                }
            });
            $list->touch();

            return $isNew ? 'dibuat' : 'diperbarui';
        });

        $this->command?->info("HspkSeeder: {$data['name']} {$result} (".count($entries).' harga).');
    }
}
