<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\ContentItem;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * HANDOVER_SISA_BACKEND_AKBAR.md no. 3 (no WhatsApp on public pages), no. 4 (final Syarat &
 * Ketentuan, linked from the public pages) and no. 6 (help FAQs as drafts).
 */
class PublicSupportContactTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC_PAGES = ['/', '/privacy', '/hapus-akun', '/syarat-ketentuan', '/forgot-password'];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
        AppSetting::setValue('admin_whatsapp_number', '6281234567890');
    }

    public function test_public_pages_carry_no_whatsapp_number(): void
    {
        foreach (self::PUBLIC_PAGES as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('wa.me', $html, $url);
            $this->assertStringNotContainsString('6281234567890', $html, $url);
            $this->assertStringNotContainsString('whatsappNumber', $html, $url);
        }

        // The app's Founder card still gets the number.
        $this->getJson('/api/v1/packages')->assertOk()->assertJsonPath('support_whatsapp_number', '6281234567890');
    }

    public function test_support_email_and_ticket_are_the_public_contacts(): void
    {
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('contactEmail', null));

        AppSetting::setValue('support_email', 'bantuan@example.test');
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('contactEmail', 'bantuan@example.test'));
        $this->get('/hapus-akun')->assertInertia(fn (Assert $page) => $page->where('contactEmail', 'bantuan@example.test'));
    }

    public function test_terms_are_final_and_linked_from_the_public_pages(): void
    {
        $this->get('/syarat-ketentuan')->assertOk()->assertHeaderMissing('X-Robots-Tag');

        // The final text carries no draft notice or [placeholder].
        $source = file_get_contents(resource_path('js/Pages/Legal/Terms.vue'));
        $this->assertStringNotContainsString('DRAF', $source);
        $this->assertStringNotContainsString('noindex', $source);
        $this->assertDoesNotMatchRegularExpression('/[ :]\\[[A-Za-z][A-Za-z ,.]*\\]/', $source); // e.g. ": [tanggal]"

        foreach (['js/Components/LegalShell.vue', 'js/Pages/Landing/Index.vue'] as $file) {
            $this->assertStringContainsString("<Link :href=\"route('terms')\"", file_get_contents(resource_path($file)), $file);
        }
    }

    public function test_public_pages_do_not_reveal_the_admin_panel(): void
    {
        foreach (self::PUBLIC_PAGES as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('backend', $html, $url);
            $this->assertStringNotContainsString('Panel admin', $html, $url);
        }
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('mainMenu', []));
        $this->assertStringNotContainsString('Panel admin', file_get_contents(resource_path('js/Pages/Landing/Index.vue')));

        // The login page keeps working; signing in is a full page load, so the panel gets every route.
        $this->get('/login')->assertOk();
        $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => ''])
            ->post('/login', ['email' => 'admin@sketyuk.local', 'password' => 'password123'])
            ->assertStatus(409)->assertHeader('X-Inertia-Location', url('/backend/dashboard'));

        $this->flushHeaders();
        $html = $this->get('/backend/dashboard')->assertOk()->getContent();
        $this->assertStringContainsString('backend\\/users', $html);
        $this->get('/backend/dashboard')->assertInertia(fn (Assert $page) => $page->has('mainMenu.1'));
    }

    public function test_help_faqs_arrive_as_drafts_in_both_languages(): void
    {
        $migration = require database_path('migrations/2026_12_23_100000_add_draft_help_faqs.php');
        $migration->down();
        $migration->up();
        $migration->up(); // rerun adds nothing

        $drafts = ContentItem::where('content_type', 'faq')->where('status', 'draft')->get();
        $this->assertCount(12, $drafts);
        $this->assertSame(6, $drafts->where('lang', 'id')->count());
        $this->assertSame(6, $drafts->where('lang', 'en')->count());
        $this->assertTrue($drafts->every(fn (ContentItem $f) => filled($f->category)));
        foreach ($drafts as $faq) {
            $this->assertStringNotContainsStringIgnoringCase('whatsapp', $faq->body, $faq->title);
        }

        // Drafts never reach the app until Morte publishes them.
        $titles = collect($this->getJson('/api/v1/config')->assertOk()->json('content'))->pluck('title');
        $this->assertFalse($titles->contains('Bagaimana cara berhenti berlangganan?'));

        ContentItem::where('title', 'Bagaimana cara berhenti berlangganan?')->update(['status' => 'published']);
        $published = collect($this->getJson('/api/v1/config')->json('content'))->firstWhere('title', 'Bagaimana cara berhenti berlangganan?');
        $this->assertSame(['faq', 'Pembayaran & Pro', 'id'], [$published['type'], $published['category'], $published['lang']]);

        // down() leaves what was published.
        $migration->down();
        $this->assertSame(1, ContentItem::whereIn('title', $drafts->pluck('title'))->count());
    }
}
