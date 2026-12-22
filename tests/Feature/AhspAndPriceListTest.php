<?php

namespace Tests\Feature;

use App\Models\AhspItem;
use App\Models\AhspLibrary;
use App\Models\PriceList;
use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\AhspNasionalSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RegionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** AHSP + HSPK per daerah: API contract (regions, ahsp, price-lists), admin lock, CSV import, permissions, seeders. */
class AhspAndPriceListTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        // Own fixtures below, whether or not database/data/*.json has been added.
        RegionSeeder::$path = AhspNasionalSeeder::$path = base_path('tests/Fixtures/ahsp/missing.json');
        $this->seed(DatabaseSeeder::class);
        $id = $this->postJson('/api/v1/auth/register', ['name' => 'Rina', 'email' => 'rina@example.test', 'password' => 'password123'])
            ->assertCreated()->json('user.id');
        $this->user = User::findOrFail($id);
        $this->admin = User::where('email', 'admin@sketyuk.local')->firstOrFail();

        Region::insert([
            ['code' => '32', 'name' => 'Jawa Barat', 'level' => 'province', 'parent_code' => null, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => '32.73', 'name' => 'Kota Bandung', 'level' => 'city', 'parent_code' => '32', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => '33', 'name' => 'Jawa Tengah', 'level' => 'province', 'parent_code' => null, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    protected function tearDown(): void
    {
        RegionSeeder::$path = null;
        AhspNasionalSeeder::$path = null;
        parent::tearDown();
    }

    private function library(array $attrs = [], bool $published = true): AhspLibrary
    {
        $library = AhspLibrary::create([
            'code' => 'PUPR-8-2023', 'name' => 'AHSP Permen PUPR 8/2023', 'region_code' => null, 'year' => 2023,
            'version' => 1, 'overhead_pct' => 10, 'is_active' => true, 'published_at' => $published ? now() : null, ...$attrs,
        ]);
        $item = $library->items()->create([
            'code' => 'A.4.4.1.10', 'name' => 'Pemasangan 1 m² dinding bata merah', 'unit' => 'm2',
            'work_keys' => ['wall.red_brick'], 'overhead_pct' => null, 'sort' => 1,
        ]);
        $item->components()->createMany([
            ['kind' => 'material', 'name' => 'Bata merah', 'unit' => 'buah', 'coefficient' => 70, 'price_key' => 'bata_merah', 'price_factor' => 1, 'sort' => 1],
            ['kind' => 'labor', 'name' => 'Pekerja', 'unit' => 'OH', 'coefficient' => 0.3, 'price_key' => 'labor.pekerja', 'price_factor' => 1, 'sort' => 2],
        ]);

        return $library->fresh();
    }

    private function priceList(string $region = '32.73', bool $published = true): PriceList
    {
        $list = PriceList::create(['name' => "HSPK {$region} 2025", 'region_code' => $region, 'year' => 2025, 'is_active' => true, 'published_at' => $published ? now() : null]);
        $list->entries()->createMany([
            ['price_key' => 'semen_pc_50kg', 'label' => 'Semen PC 50 kg', 'unit' => 'sak', 'price_idr' => 72000],
            ['price_key' => 'labor.tukang_batu', 'label' => 'Tukang batu', 'unit' => 'OH', 'price_idr' => 150000],
        ]);

        return $list->fresh();
    }

    private function csv(string $contents, string $name = 'import.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $contents);
    }

    // ---- API ----

    public function test_api_requires_auth(): void
    {
        $this->getJson('/api/v1/regions')->assertUnauthorized();
        $this->getJson('/api/v1/ahsp')->assertUnauthorized();
        $this->getJson('/api/v1/price-lists')->assertUnauthorized();
    }

    public function test_regions_format_and_delta_includes_inactive(): void
    {
        Sanctum::actingAs($this->user);
        $this->getJson('/api/v1/regions')->assertOk()
            ->assertJsonCount(3, 'regions')
            ->assertJsonStructure(['regions' => [['code', 'name', 'level', 'parent_code', 'is_active', 'updated_at']], 'synced_at'])
            ->assertJsonPath('regions.1', [
                'code' => '32.73', 'name' => 'Kota Bandung', 'level' => 'city', 'parent_code' => '32', 'is_active' => true,
                'updated_at' => Region::find('32.73')->updated_at->toIso8601String(),
            ]);

        $since = now()->addMinute();
        $this->travel(2)->minutes();
        Region::find('33')->update(['is_active' => false]);

        $this->getJson('/api/v1/regions')->assertOk()->assertJsonCount(2, 'regions');
        $this->getJson('/api/v1/regions?updated_after='.urlencode($since->toIso8601String()))->assertOk()
            ->assertJsonCount(1, 'regions')
            ->assertJsonPath('regions.0.code', '33')
            ->assertJsonPath('regions.0.is_active', false);
    }

    public function test_ahsp_returns_published_libraries_in_contract_shape(): void
    {
        $published = $this->library();
        $this->library(['code' => 'DRAFT-1', 'name' => 'Draf'], published: false);

        Sanctum::actingAs($this->user);
        $response = $this->getJson('/api/v1/ahsp')->assertOk()
            ->assertJsonCount(1, 'libraries')
            ->assertJsonStructure(['libraries' => [[
                'id', 'code', 'name', 'region_code', 'year', 'version', 'overhead_pct', 'is_active', 'published_at', 'updated_at',
                'items' => [['code', 'name', 'unit', 'work_keys', 'overhead_pct', 'components' => [['kind', 'name', 'unit', 'coefficient', 'price_key', 'price_factor']]]],
            ]], 'synced_at'])
            ->assertJsonPath('libraries.0.id', $published->id)
            ->assertJsonPath('libraries.0.region_code', null)
            ->assertJsonPath('libraries.0.year', 2023)
            ->assertJsonPath('libraries.0.version', 1)
            ->assertJsonPath('libraries.0.overhead_pct', 10.0)
            ->assertJsonPath('libraries.0.items.0.work_keys', ['wall.red_brick'])
            ->assertJsonPath('libraries.0.items.0.overhead_pct', null)
            ->assertJsonPath('libraries.0.items.0.components.0', [
                'kind' => 'material', 'name' => 'Bata merah', 'unit' => 'buah', 'coefficient' => 70.0, 'price_key' => 'bata_merah', 'price_factor' => 1.0,
            ])
            ->assertJsonPath('libraries.0.items.0.components.1.coefficient', 0.3);

        $this->assertStringContainsString('"coefficient":70.0', $response->getContent(), 'floats keep their fraction');
        $this->assertArrayNotHasKey('source', $response->json('libraries.0.items.0'));
    }

    public function test_ahsp_delta_catches_item_changes_and_deactivation(): void
    {
        $a = $this->library();
        $b = $this->library(['code' => 'AHSP-JABAR', 'region_code' => '32']);
        Sanctum::actingAs($this->user);

        $since = now()->addMinute()->toIso8601String();
        $this->travel(2)->minutes();
        $this->getJson('/api/v1/ahsp?updated_after='.urlencode($since))->assertOk()->assertJsonCount(0, 'libraries');

        // A component change touches item -> library.
        $a->items()->first()->components()->first()->update(['coefficient' => 72]);
        $b->update(['is_active' => false]);

        $delta = $this->getJson('/api/v1/ahsp?updated_after='.urlencode($since))->assertOk()->assertJsonCount(2, 'libraries');
        $byCode = collect($delta->json('libraries'))->keyBy('code');
        $this->assertSame(72.0, $byCode['PUPR-8-2023']['items'][0]['components'][0]['coefficient']);
        $this->assertFalse($byCode['AHSP-JABAR']['is_active']);

        // Full pull leaves inactive libraries out.
        $this->getJson('/api/v1/ahsp')->assertOk()->assertJsonCount(1, 'libraries')->assertJsonPath('libraries.0.code', 'PUPR-8-2023');

        // Deleting an item touches the library as well.
        $since2 = now()->addMinute()->toIso8601String();
        $this->travel(2)->minutes();
        AhspItem::where('library_id', $a->id)->first()->delete();
        $this->getJson('/api/v1/ahsp?updated_after='.urlencode($since2))->assertOk()
            ->assertJsonCount(1, 'libraries')->assertJsonPath('libraries.0.items', []);
    }

    public function test_price_lists_filter_by_region_and_delta(): void
    {
        $bandung = $this->priceList('32.73');
        $this->priceList('32');
        $this->priceList('33');
        $this->priceList('32.73', published: false);
        Sanctum::actingAs($this->user);

        $this->getJson('/api/v1/price-lists?region_codes=32,32.73')->assertOk()
            ->assertJsonCount(2, 'price_lists')
            ->assertJsonStructure(['price_lists' => [['id', 'name', 'region_code', 'year', 'is_active', 'published_at', 'updated_at', 'entries' => [['price_key', 'label', 'unit', 'price_idr']]]], 'synced_at'])
            ->assertJsonPath('price_lists.1.id', $bandung->id)
            ->assertJsonPath('price_lists.1.entries.0', ['price_key' => 'labor.tukang_batu', 'label' => 'Tukang batu', 'unit' => 'OH', 'price_idr' => 150000]);

        $since = now()->addMinute()->toIso8601String();
        $this->travel(2)->minutes();
        $bandung->update(['is_active' => false]);

        $this->getJson('/api/v1/price-lists?region_codes=32.73')->assertOk()->assertJsonCount(0, 'price_lists');
        $this->getJson('/api/v1/price-lists?region_codes=32.73&updated_after='.urlencode($since))->assertOk()
            ->assertJsonCount(1, 'price_lists')->assertJsonPath('price_lists.0.is_active', false);
    }

    // ---- Admin: AHSP ----

    public function test_admin_builds_publishes_and_versions_a_library(): void
    {
        $this->actingAs($this->admin)->get('/backend/ahsp')->assertOk();
        $this->actingAs($this->admin)->get('/backend/ahsp/create')->assertOk();

        $this->post('/backend/ahsp', ['code' => 'AHSP-BDG', 'name' => 'AHSP Kota Bandung', 'region_code' => '32.73', 'year' => 2025, 'overhead_pct' => 12])
            ->assertSessionHasNoErrors();
        $library = AhspLibrary::where('code', 'AHSP-BDG')->firstOrFail();
        $this->assertNull($library->published_at);
        $this->get("/backend/ahsp/{$library->id}/edit")->assertOk();

        // Publishing an empty draft is refused.
        $this->post("/backend/ahsp/{$library->id}/publish")->assertSessionHas('alertState', 'error');

        $item = [
            'code' => 'B.1', 'name' => 'Pasang hebel 10 cm', 'unit' => 'm2', 'work_keys' => ['wall.hebel_10'], 'overhead_pct' => null,
            'components' => [
                ['kind' => 'material', 'name' => 'Bata ringan', 'unit' => 'm3', 'coefficient' => 0.1, 'price_key' => 'hebel_10cm_m3', 'price_factor' => null],
                ['kind' => 'labor', 'name' => 'Tukang batu', 'unit' => 'OH', 'coefficient' => 0.1, 'price_key' => 'labor.tukang_batu', 'price_factor' => 1],
            ],
        ];
        $this->post("/backend/ahsp/{$library->id}/items", [...$item, 'work_keys' => ['bogus.key']])->assertSessionHasErrors('work_keys.0');
        $this->post("/backend/ahsp/{$library->id}/items", $item)->assertSessionHasNoErrors();
        $this->assertSame(1.0, $library->items()->first()->components()->first()->price_factor);

        // Drafts never reach the app.
        Sanctum::actingAs($this->user);
        $this->getJson('/api/v1/ahsp')->assertJsonCount(0, 'libraries');

        $this->actingAs($this->admin)->post("/backend/ahsp/{$library->id}/publish")->assertSessionHas('alertState', 'success');
        $this->assertNotNull($library->fresh()->published_at);
        Sanctum::actingAs($this->user);
        $this->getJson('/api/v1/ahsp')->assertJsonCount(1, 'libraries')->assertJsonPath('libraries.0.overhead_pct', 12.0);

        $this->actingAs($this->admin)->post("/backend/ahsp/{$library->id}/new-version")->assertRedirect();
        $v2 = AhspLibrary::where('code', 'AHSP-BDG')->where('version', 2)->firstOrFail();
        $this->assertNull($v2->published_at);
        $this->assertSame(['B.1'], $v2->items()->pluck('code')->all());
        $this->assertSame(2, $v2->items()->first()->components()->count());

        // A second "new version" goes to the open draft instead of making v3.
        $this->post("/backend/ahsp/{$library->id}/new-version");
        $this->assertSame(2, AhspLibrary::where('code', 'AHSP-BDG')->count());

        // Draft can be deleted, published cannot.
        $this->delete("/backend/ahsp/{$library->id}")->assertSessionHas('alertState', 'error');
        $this->delete("/backend/ahsp/{$v2->id}")->assertSessionHas('alertState', 'success');
        $this->assertSame(1, AhspLibrary::where('code', 'AHSP-BDG')->count());
    }

    public function test_published_library_is_locked_on_the_server(): void
    {
        $library = $this->library();
        $item = $library->items()->first();
        $updatedAt = $library->updated_at;
        $this->actingAs($this->admin);

        $payload = ['code' => 'X.1', 'name' => 'X', 'unit' => 'm2', 'work_keys' => [], 'components' => [
            ['kind' => 'labor', 'name' => 'Pekerja', 'unit' => 'OH', 'coefficient' => 1, 'price_key' => 'labor.pekerja'],
        ]];
        $this->post("/backend/ahsp/{$library->id}/items", $payload)->assertSessionHas('alertState', 'error');
        $this->put("/backend/ahsp/{$library->id}/items/{$item->id}", [...$payload, 'code' => 'A.4.4.1.10'])->assertSessionHas('alertState', 'error');
        $this->delete("/backend/ahsp/{$library->id}/items/{$item->id}")->assertSessionHas('alertState', 'error');
        $this->put("/backend/ahsp/{$library->id}", ['code' => 'PUPR-8-2023', 'name' => 'Ganti', 'year' => 2024, 'overhead_pct' => 15])
            ->assertSessionHas('alertState', 'error');
        $this->post("/backend/ahsp/{$library->id}/import", ['file' => $this->csv("X.1,X,m2,,upah,Pekerja,OH,1,labor.pekerja,\n")])
            ->assertSessionHas('alertState', 'error');
        $this->post("/backend/ahsp/{$library->id}/import/preview", ['file' => $this->csv("x\n")])->assertStatus(409);

        $fresh = $library->fresh();
        $this->assertSame('AHSP Permen PUPR 8/2023', $fresh->name);
        $this->assertSame(1, $fresh->items()->count());
        $this->assertSame('Pemasangan 1 m² dinding bata merah', $fresh->items()->first()->name);
        $this->assertSame(2, $fresh->items()->first()->components()->count());
        $this->assertEquals($updatedAt, $fresh->updated_at);

        // Activation stays possible on a published library.
        $this->post("/backend/ahsp/{$library->id}/toggle-active")->assertSessionHas('alertState', 'success');
        $this->assertFalse($library->fresh()->is_active);
    }

    public function test_ahsp_csv_import_preview_reports_errors_and_import_applies_valid_file(): void
    {
        $library = AhspLibrary::create(['code' => 'CSV-1', 'name' => 'Uji CSV', 'year' => 2025, 'version' => 1, 'overhead_pct' => 10]);
        $this->actingAs($this->admin);

        $bad = "kode_item;uraian;satuan;work_keys;jenis;komponen;satuan_komponen;koefisien;price_key;price_factor\n"
            ."A.1;Pasang bata;m2;wall.red_brick;bahan;Bata merah;buah;70;bata_merah;\n"
            .";;;;upah;Pekerja;OH;0,3;labor.pekerja;\n"
            ."A.2;Plester;m2;wall.plaster|nope.key;alat;Molen;jam;abc;;0\n"
            ."A.3;;m2;;bahan;Semen;kg;1;semen_pc_50kg;0,02\n"
            ."A.1;Nama lain;m2;;bahan;Pasir;m3;0,04;pasir_pasang;\n";

        $preview = $this->post("/backend/ahsp/{$library->id}/import/preview", ['file' => $this->csv($bad)], ['Accept' => 'application/json'])
            ->assertOk()->json();
        $this->assertSame(5, $preview['rows']);
        $this->assertSame([4, 5, 6], array_column($preview['errors'], 'line'));
        $line4 = implode(' ', $preview['errors'][0]['messages']);
        $this->assertStringContainsString('nope.key', $line4);
        $this->assertStringContainsString('koefisien', $line4);
        $this->assertStringContainsString('price_key', $line4);
        $this->assertStringContainsString('uraian wajib', implode(' ', $preview['errors'][1]['messages']));
        $this->assertStringContainsString('uraian berbeda', implode(' ', $preview['errors'][2]['messages']));
        $this->assertSame(0, $library->items()->count(), 'preview never writes');

        $this->post("/backend/ahsp/{$library->id}/import", ['file' => $this->csv($bad)])->assertSessionHas('alertState', 'error');
        $this->assertSame(0, $library->items()->count());

        $good = "kode_item,uraian,satuan,work_keys,jenis,komponen,satuan_komponen,koefisien,price_key,price_factor\n"
            ."A.1,Pasang bata,m2,wall.red_brick,material,Bata merah,buah,70,bata_merah,\n"
            .",,,,labor,Pekerja,OH,0.3,labor.pekerja,1\n"
            .'A.2,"Plester 1:4, 15 mm",m2,wall.plaster|wall.skim,bahan,Semen,kg,"6,24",semen_pc_50kg,"0,02"'."\n";
        $preview = $this->post("/backend/ahsp/{$library->id}/import/preview", ['file' => $this->csv($good)], ['Accept' => 'application/json'])
            ->assertOk()->json();
        $this->assertSame([], $preview['errors']);
        $this->assertSame(3, $preview['component_count']);

        $this->post("/backend/ahsp/{$library->id}/import", ['file' => $this->csv($good)])->assertSessionHas('alertState', 'success');
        $items = $library->items()->with('components')->get()->keyBy('code');
        $this->assertSame(['A.1', 'A.2'], $items->keys()->all());
        $this->assertSame('Plester 1:4, 15 mm', $items['A.2']->name);
        $this->assertSame(['wall.plaster', 'wall.skim'], $items['A.2']->work_keys);
        $this->assertSame(6.24, $items['A.2']->components[0]->coefficient);
        $this->assertSame(0.02, $items['A.2']->components[0]->price_factor);
        $this->assertSame(['material', 'labor'], $items['A.1']->components->pluck('kind')->all());

        // Re-import with replace drops items missing from the file.
        $this->post("/backend/ahsp/{$library->id}/import", ['replace' => true, 'file' => $this->csv("A.2,Plester,m2,wall.plaster,upah,Tukang,OH,0.2,labor.tukang_batu,\n")])
            ->assertSessionHas('alertState', 'success');
        $this->assertSame(['A.2'], $library->items()->pluck('code')->all());
        $this->assertSame(1, $library->items()->first()->components()->count());
    }

    // ---- Admin: price lists ----

    public function test_price_list_admin_flow_import_publish_lock_and_duplicate(): void
    {
        $this->actingAs($this->admin)->get('/backend/price-lists')->assertOk();
        $this->post('/backend/price-lists', ['name' => 'HSPK Kota Bandung 2025', 'region_code' => '32.73', 'year' => 2025])->assertSessionHasNoErrors();
        $list = PriceList::firstOrFail();
        $this->get("/backend/price-lists/{$list->id}/edit")->assertOk();

        $csv = "price_key,label,unit,price_idr\n"
            ."semen_pc_50kg,Semen PC 50 kg,sak,72.000\n"
            ."labor.tukang_batu,Tukang batu,OH,150000\n"
            ."semen_pc_50kg,Dobel,sak,1\n"
            .",Tanpa key,sak,-5\n";
        $preview = $this->post("/backend/price-lists/{$list->id}/import/preview", ['file' => $this->csv($csv)], ['Accept' => 'application/json'])->assertOk()->json();
        $this->assertSame([4, 5], array_column($preview['errors'], 'line'));
        $this->post("/backend/price-lists/{$list->id}/import", ['file' => $this->csv($csv)])->assertSessionHas('alertState', 'error');
        $this->assertSame(0, $list->entries()->count());

        $good = "price_key;label;unit;price_idr\nsemen_pc_50kg;Semen PC 50 kg;sak;Rp 72.000\nlabor.tukang_batu;Tukang batu;OH;150000\n";
        $this->post("/backend/price-lists/{$list->id}/import", ['file' => $this->csv($good)])->assertSessionHas('alertState', 'success');
        $this->assertSame(72000, $list->entries()->where('price_key', 'semen_pc_50kg')->value('price_idr'));

        $this->post("/backend/price-lists/{$list->id}/entries", ['price_key' => 'pasir_pasang', 'label' => 'Pasir pasang', 'unit' => 'm3', 'price_idr' => 300000])
            ->assertSessionHasNoErrors();
        $this->post("/backend/price-lists/{$list->id}/entries", ['price_key' => 'pasir_pasang', 'label' => 'Dobel', 'unit' => 'm3', 'price_idr' => 1])
            ->assertSessionHasErrors('price_key');

        $this->post("/backend/price-lists/{$list->id}/publish")->assertSessionHas('alertState', 'success');
        $entry = $list->entries()->first();
        $this->post("/backend/price-lists/{$list->id}/entries", ['price_key' => 'x', 'label' => 'X', 'unit' => 'm', 'price_idr' => 1])->assertSessionHas('alertState', 'error');
        $this->put("/backend/price-lists/{$list->id}/entries/{$entry->id}", ['price_key' => $entry->price_key, 'label' => 'Ubah', 'unit' => 'sak', 'price_idr' => 1])
            ->assertSessionHas('alertState', 'error');
        $this->delete("/backend/price-lists/{$list->id}/entries/{$entry->id}")->assertSessionHas('alertState', 'error');
        $this->post("/backend/price-lists/{$list->id}/import", ['file' => $this->csv($good)])->assertSessionHas('alertState', 'error');
        $this->assertSame(3, $list->entries()->count());
        $this->assertSame($entry->label, $entry->fresh()->label);

        $this->post("/backend/price-lists/{$list->id}/duplicate")->assertRedirect();
        $copy = PriceList::whereNull('published_at')->firstOrFail();
        $this->assertSame(3, $copy->entries()->count());
        $this->assertSame('32.73', $copy->region_code);

        Sanctum::actingAs($this->user);
        $this->getJson('/api/v1/price-lists?region_codes=32.73')->assertJsonCount(1, 'price_lists')
            ->assertJsonPath('price_lists.0.id', $list->id)->assertJsonCount(3, 'price_lists.0.entries');
    }

    // ---- Admin: regions & permissions ----

    public function test_admin_toggles_region(): void
    {
        $this->actingAs($this->admin)->get('/backend/regions')->assertOk();
        $this->getJson('/backend/regions/table?search=Bandung')->assertOk()->assertJsonPath('data.0.code', '32.73');
        $this->post('/backend/regions/32.73/toggle-active')->assertSessionHas('alertState', 'success');
        $this->assertFalse(Region::find('32.73')->is_active);
    }

    public function test_permissions_gate_admin_screens(): void
    {
        $library = $this->library(published: false);
        $list = $this->priceList(published: false);

        foreach (['admin@sketyuk.local', 'koordinator@sketyuk.local'] as $email) {
            $admin = User::where('email', $email)->firstOrFail();
            $this->actingAs($admin)->get('/backend/ahsp')->assertOk();
            $this->actingAs($admin)->get('/backend/price-lists')->assertOk();
            $this->actingAs($admin)->get('/backend/regions')->assertOk();
        }
        $this->assertContains('module.ahsp.publish', Role::where('slug', 'product-manager')->value('permissions'));

        $viewer = User::factory()->create();
        $viewer->roles()->attach(Role::where('slug', 'analyst-viewer')->firstOrFail());
        $this->actingAs($viewer);
        $this->get('/backend/ahsp')->assertForbidden();
        $this->get('/backend/price-lists')->assertForbidden();
        $this->get('/backend/regions')->assertForbidden();
        $this->post('/backend/regions/32/toggle-active')->assertForbidden();
        $this->post("/backend/ahsp/{$library->id}/publish")->assertForbidden();
        $this->post("/backend/price-lists/{$list->id}/publish")->assertForbidden();
        $this->post("/backend/ahsp/{$library->id}/items", [])->assertForbidden();
        $this->assertNull($library->fresh()->published_at);

        // Edit without publish: may change the draft but not publish it.
        $editor = User::factory()->create();
        $role = Role::create(['name' => 'Editor AHSP', 'slug' => 'editor-ahsp', 'type' => 'Administrator',
            'permissions' => ['module.dashboard.index', 'module.ahsp.index', 'module.ahsp.edit']]);
        $editor->roles()->attach($role);
        $this->actingAs($editor)->post("/backend/ahsp/{$library->id}/toggle-active")->assertSessionHas('alertState', 'success');
        $this->actingAs($editor)->post("/backend/ahsp/{$library->id}/publish")->assertForbidden();
    }

    // ---- Seeders ----

    public function test_seeders_are_idempotent_and_skip_missing_files(): void
    {
        Region::query()->delete();
        $this->seed(RegionSeeder::class);
        $this->seed(AhspNasionalSeeder::class);
        $this->assertSame(0, Region::count());
        $this->assertSame(0, AhspLibrary::count());

        RegionSeeder::$path = base_path('tests/Fixtures/ahsp/regions.json');
        AhspNasionalSeeder::$path = base_path('tests/Fixtures/ahsp/ahsp_nasional.json');
        $this->seed(RegionSeeder::class);
        $this->seed(AhspNasionalSeeder::class);

        $this->assertSame(3, Region::count(), 'the row without a code is skipped');
        $library = AhspLibrary::firstOrFail();
        $this->assertNotNull($library->published_at);
        $this->assertSame(2, $library->items()->count());
        $plaster = $library->items()->where('code', 'A.4.4.2.1')->first();
        $this->assertSame(['wall.plaster'], $plaster->work_keys, 'unknown work keys are dropped');
        $this->assertSame(1.0, $plaster->components()->first()->price_factor);
        $this->assertSame('Permen PUPR 8/2023 Lamp. IV hal. 120', $library->items()->first()->source);

        // An admin's deactivation survives a re-seed; unchanged data is not rewritten.
        Region::find('32.04')->update(['is_active' => false]);
        $stamps = [Region::find('32')->updated_at, $library->updated_at, $library->published_at];
        $itemIds = $library->items()->pluck('id')->all();
        $this->travel(5)->minutes();
        $this->seed(RegionSeeder::class);
        $this->seed(AhspNasionalSeeder::class);

        $this->assertSame(3, Region::count());
        $this->assertFalse(Region::find('32.04')->is_active);
        $this->assertSame(1, AhspLibrary::count());
        $fresh = $library->fresh();
        $this->assertEquals($stamps, [Region::find('32')->updated_at, $fresh->updated_at, $fresh->published_at]);
        $this->assertSame($itemIds, $fresh->items()->pluck('id')->all());

        Sanctum::actingAs($this->user);
        $this->getJson('/api/v1/ahsp')->assertJsonCount(1, 'libraries')->assertJsonPath('libraries.0.items.0.components.1.price_factor', 0.02);
    }
}
