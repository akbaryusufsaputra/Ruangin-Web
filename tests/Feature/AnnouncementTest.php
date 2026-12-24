<?php

namespace Tests\Feature;

use App\Models\ContentItem;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\FakesGooglePlay;
use Tests\TestCase;

/** Menu "Pengumuman": pop up flag for the app and the notification sent through Firebase. */
class AnnouncementTest extends TestCase
{
    use FakesGooglePlay, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@sketyuk.local')->firstOrFail();
        $this->actingAs($this->admin);
        // Reuses the throwaway service-account key; every POST to Google answers 204.
        $this->fakeGooglePlay();
        config([
            'services.fcm.service_account_json' => config('services.google_play.service_account_json'),
            'services.fcm.project_id' => 'sketyuk-tes',
        ]);
    }

    private function form(array $changes = []): array
    {
        return [...[
            'title' => 'Server dirawat', 'body' => 'Malam ini pukul 22.00', 'lang' => '',
            'status' => 'published', 'popup' => true, 'push' => true, 'publish_at' => null,
        ], ...$changes];
    }

    private function item(string $title = 'Server dirawat'): ContentItem
    {
        return ContentItem::where('title', $title)->firstOrFail();
    }

    /** @return list<array> the messages handed to Firebase */
    private function messages(): array
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), 'fcm.googleapis.com'))
            ->map(fn (array $pair) => $pair[0]->data()['message'])->values()->all();
    }

    public function test_publishing_shows_the_pop_up_and_notifies_every_phone_once(): void
    {
        $this->post('/backend/announcements', $this->form())->assertSessionHasNoErrors()->assertSessionHas('alertState', 'success');

        $item = $this->item();
        $this->assertSame('announcement', $item->content_type);
        $this->assertNotNull($item->push_sent_at);
        [$message] = $this->messages();
        $this->assertSame("'pengumuman_id' in topics || 'pengumuman_en' in topics", $message['condition']);
        $this->assertSame(['title' => 'Server dirawat', 'body' => 'Malam ini pukul 22.00'], $message['notification']);
        $this->assertSame(['notice_id' => (string) $item->id, 'popup' => '1'], $message['data']);
        $this->assertSame('pengumuman', $message['android']['notification']['channel_id']);

        $content = collect($this->getJson('/api/v1/config')->json('content'))->firstWhere('id', $item->id);
        $this->assertSame([true, 'announcement'], [$content['popup'], $content['type']]);

        // Editing the text and the scheduler do not notify a second time.
        $this->put("/backend/announcements/{$item->id}", $this->form(['body' => 'Pukul 23.00']))->assertSessionHasNoErrors();
        $this->artisan('announcements:push');
        $this->assertCount(1, $this->messages());
    }

    public function test_one_language_goes_to_that_topic_only(): void
    {
        $this->post('/backend/announcements', $this->form(['lang' => 'en']));

        $this->assertSame('pengumuman_en', $this->messages()[0]['topic']);
    }

    public function test_drafts_and_pop_up_only_announcements_notify_nobody(): void
    {
        $this->post('/backend/announcements', $this->form(['status' => 'draft']));
        $this->post('/backend/announcements', $this->form(['title' => 'Pop up saja', 'push' => false]));
        $this->artisan('announcements:push');

        $this->assertSame([], $this->messages());
        $this->assertSame(['Pop up saja'], collect($this->getJson('/api/v1/config')->json('content'))->where('type', 'announcement')->pluck('title')->all());
    }

    public function test_a_scheduled_announcement_waits_for_its_time(): void
    {
        $this->post('/backend/announcements', $this->form(['publish_at' => now()->addHour()->toIso8601ZuluString()]));
        $this->artisan('announcements:push');
        $this->assertSame([], $this->messages());

        $this->travel(61)->minutes();
        $this->artisan('announcements:push');
        $this->artisan('announcements:push');
        $this->assertCount(1, $this->messages());
    }

    public function test_a_failure_is_shown_and_only_retried_by_saving_again(): void
    {
        $key = config('services.fcm.service_account_json');
        config(['services.fcm.service_account_json' => null]);
        $this->post('/backend/announcements', $this->form())->assertSessionHas('alertState', 'error');
        $item = $this->item();
        $this->assertNull($item->push_sent_at);
        $this->assertStringContainsString('Firebase belum dipasang', $item->push_error);

        config(['services.fcm.service_account_json' => $key]);
        $this->artisan('announcements:push');
        $this->assertSame([], $this->messages());
        $this->put("/backend/announcements/{$item->id}", $this->form())->assertSessionHas('alertState', 'success');
        $this->assertCount(1, $this->messages());
        $this->assertNull($item->refresh()->push_error);
    }

    public function test_the_test_button_only_reaches_the_dev_app_and_saves_nothing(): void
    {
        $this->post('/backend/announcements/test', $this->form())->assertSessionHas('alertState', 'success');

        $this->assertSame('pengumuman_tes', $this->messages()[0]['topic']);
        $this->assertSame(0, ContentItem::where('title', 'Server dirawat')->count());
    }

    public function test_announcements_live_in_their_own_menu(): void
    {
        $this->post('/backend/announcements', $this->form(['push' => false]));
        $faq = ContentItem::where('content_type', 'faq')->firstOrFail();

        $this->get('/backend/announcements')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Admin/Announcement/Index'));
        $this->get("/backend/announcements/{$this->item()->id}/edit")->assertOk()->assertInertia(fn (Assert $p) => $p->where('pushReady', true));
        $this->get("/backend/announcements/{$faq->id}/edit")->assertNotFound();
        $this->assertSame(['announcement'], collect($this->getJson('/backend/announcements/table')->json('data'))->pluck('content_type')->unique()->values()->all());
        $this->assertNotContains('announcement', collect($this->getJson('/backend/content-items/table?per_page=100')->json('data'))->pluck('content_type'));

        $viewer = User::factory()->create(['user_type' => 'admin']);
        $this->actingAs($viewer)->post('/backend/announcements', $this->form(['title' => 'Bukan admin']))->assertForbidden();
    }
}
