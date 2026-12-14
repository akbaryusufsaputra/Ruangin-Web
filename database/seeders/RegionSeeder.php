<?php

namespace Database\Seeders;

use App\Models\Region;
use Illuminate\Database\Seeder;

/**
 * Kemendagri provinces + kab/kota from database/data/regions.json
 * ({"regions":[{code,name,level,parent_code}]}). Idempotent: only new or changed rows are
 * written (so delta pulls stay small), and is_active set by an admin is never overwritten.
 */
class RegionSeeder extends Seeder
{
    /** Overridable data file (tests). */
    public static ?string $path = null;

    public function run(): void
    {
        $path = static::$path ?? database_path('data/regions.json');
        if (! is_file($path)) {
            $this->command?->warn("RegionSeeder dilewati: {$path} belum ada.");

            return;
        }

        $rows = json_decode((string) file_get_contents($path), true)['regions'] ?? null;
        if (! is_array($rows)) {
            $this->command?->error("RegionSeeder: format {$path} tidak valid (butuh {\"regions\": [...]}).");

            return;
        }

        $existing = Region::all()->keyBy('code');
        $changes = [];
        $skipped = 0;

        foreach ($rows as $row) {
            $code = trim((string) ($row['code'] ?? ''));
            $level = $row['level'] ?? null;
            if ($code === '' || empty($row['name']) || ! array_key_exists($level, Region::LEVELS)) {
                $skipped++;

                continue;
            }
            $data = ['code' => $code, 'name' => trim($row['name']), 'level' => $level, 'parent_code' => $row['parent_code'] ?? null];
            $current = $existing->get($code);
            if (! $current || $current->only(['name', 'level', 'parent_code']) != collect($data)->except('code')->all()) {
                $changes[$code] = $data;
            }
        }

        foreach (array_chunk(array_values($changes), 500) as $chunk) {
            Region::upsert($chunk, ['code'], ['name', 'level', 'parent_code']);
        }

        $this->command?->info('RegionSeeder: '.count($changes).' wilayah baru/berubah dari '.count($rows).' baris'.($skipped ? ", {$skipped} baris dilewati (tidak valid)" : '').'.');
    }
}
