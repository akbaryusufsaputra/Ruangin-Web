<?php

namespace Tests\Feature;

use App\Models\ContentItem;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** HANDOVER_BACKEND_SUPPORT.md no. 4 (Syarat & Ketentuan) and no. 5 (FAQ category and language). */
class ContentCategoryAndTermsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_terms_page_is_public(): void
    {
        $this->get('/syarat-ketentuan')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Legal/Terms')->where('appName', 'SketYuk!')->missing('whatsappNumber'));
    }

    public function test_admin_sets_category_and_lang_and_the_config_api_exposes_them(): void
    {
        $admin = User::where('email', 'admin@sketyuk.local')->firstOrFail();
        $item = [
            'content_type' => 'faq',
            'status' => 'published',
            'title' => 'How do I restore Pro?',
            'body' => 'Open Upgrade.',
            'sort_order' => 9,
            'category' => 'Akun & Backup',
            'lang' => 'en',
        ];

        $this->actingAs($admin)->post('/backend/content-items', [...$item, 'lang' => 'fr'])->assertSessionHasErrors('lang');
        $this->actingAs($admin)->post('/backend/content-items', $item)->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/backend/content-items', [...$item, 'title' => 'Semua bahasa', 'category' => '', 'lang' => ''])->assertSessionHasNoErrors();

        $content = collect($this->getJson('/api/v1/config')->assertOk()->json('content'))->keyBy('title');
        $this->assertSame(['Akun & Backup', 'en'], [$content['How do I restore Pro?']['category'], $content['How do I restore Pro?']['lang']]);
        $this->assertNull($content['Semua bahasa']['category']);
        $this->assertNull($content['Semua bahasa']['lang']);
        $this->assertSame('faq', $content['How do I restore Pro?']['type']); // existing fields untouched
    }

    public function test_seeded_faq_sends_buyers_to_google_play_not_whatsapp(): void
    {
        $faq = ContentItem::where('title', 'Bagaimana cara upgrade ke SketYuk! Pro?')->firstOrFail();

        $this->assertStringContainsString('Google Play', $faq->body);
        $this->assertStringNotContainsString('WhatsApp', $faq->body);
    }
}
