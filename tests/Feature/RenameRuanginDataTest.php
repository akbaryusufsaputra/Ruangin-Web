<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\ContentItem;
use App\Models\Package;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RenameRuanginDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_rows_are_renamed_and_reseeding_does_not_duplicate_them(): void
    {
        $this->seed(DatabaseSeeder::class);
        $counts = fn () => [ContentItem::count(), Package::count(), User::count()];
        $before = $counts();

        $faq = ContentItem::where('title', 'Bagaimana cara upgrade ke SketYuk! Pro?')->firstOrFail();
        $faq->update(['title' => 'Bagaimana cara upgrade ke Ruangin Pro?', 'body' => 'Buka Ruangin.']);
        $package = Package::where('code', 'sketyuk_pro_monthly')->firstOrFail();
        $package->update([
            'code' => 'ruangin_pro_monthly',
            'store_product_id' => 'ruangin_pro_monthly',
            'name' => 'Ruangin Pro Bulanan',
            'features' => ['Akses Ruangin Pro'],
        ]);
        $admin = User::where('email', 'admin@sketyuk.local')->firstOrFail();
        $admin->update(['email' => 'admin@ruangin.local', 'name' => 'Super Admin Ruangin']);
        AppSetting::setValue('admin_notification_email', 'admin@ruangin.local');

        (require database_path('migrations/2026_12_22_080000_rename_ruangin_to_sketyuk_in_data.php'))->up();

        $this->assertSame('Bagaimana cara upgrade ke SketYuk! Pro?', $faq->fresh()->title);
        $this->assertSame('Buka SketYuk!.', $faq->fresh()->body);
        $this->assertSame('sketyuk_pro_monthly', $package->fresh()->code);
        $this->assertSame('sketyuk_pro_monthly', $package->fresh()->store_product_id);
        $this->assertSame('SketYuk! Pro Bulanan', $package->fresh()->name);
        $this->assertSame(['Akses SketYuk! Pro'], $package->fresh()->features);
        $this->assertSame('admin@sketyuk.local', $admin->fresh()->email);
        $this->assertSame('Super Admin SketYuk!', $admin->fresh()->name);
        $this->assertSame('admin@sketyuk.local', AppSetting::getValue('admin_notification_email'));

        $this->seed(DatabaseSeeder::class);
        $this->assertSame($before, $counts());
    }
}
