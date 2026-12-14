<?php

namespace Tests\Feature;

use App\Models\AhspItem;
use App\Models\AhspLibrary;
use App\Models\PriceList;
use App\Models\User;
use Database\Seeders\AhspNasionalSeeder;
use Database\Seeders\HspkSeeder;
use Database\Seeders\RegionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Seed asli di database/data terbaca utuh oleh seeder. */
class AhspRealSeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_seed_files_load(): void
    {
        if (! is_file(database_path('data/ahsp_nasional_2023.json'))) {
            $this->markTestSkipped('seed belum ada');
        }
        $this->seed(RegionSeeder::class);
        $this->seed(AhspNasionalSeeder::class);
        $this->seed(AhspNasionalSeeder::class);

        $lib = AhspLibrary::query()->sole();
        $this->assertNotNull($lib->published_at);
        $this->assertSame(31, AhspItem::query()->where('library_id', $lib->id)->count());

        $this->seed(HspkSeeder::class);
        $this->seed(HspkSeeder::class);
        $kab = PriceList::query()->where('region_code', '32.01')->sole();
        $this->assertNotNull($kab->published_at);
        $this->assertSame(195088, $kab->entries()->where('price_key', 'labor.pekerja')->value('price_idr'));
        $this->assertSame(1, PriceList::query()->where('region_code', '32.71')->count());
        $dki = PriceList::query()->where('region_code', '31')->sole();
        $this->assertSame(75000, $dki->entries()->where('price_key', 'semen_pc_50kg')->value('price_idr'));

        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/price-lists?region_codes=32.01,32')
            ->assertOk()
            ->assertJsonCount(1, 'price_lists')
            ->assertJsonPath('price_lists.0.region_code', '32.01');
    }
}
