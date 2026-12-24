<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\ContestEntry;
use App\Models\Package;
use App\Models\User;
use App\Services\Contest\Contest;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Fixtures in tests/Fixtures/contest are real exports of the app (id, en + white label, empty). */
class ContestTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-25 03:00:00');
        Mail::fake();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@sketyuk.local')->firstOrFail();
    }

    private function tester(string $name = 'Budi Santoso', string $package = 'free'): User
    {
        $user = User::factory()->create(['name' => $name, 'package_id' => Package::where('code', $package)->value('id'), 'package_expires_at' => null]);

        return $user->refresh();
    }

    /** Sanctum::actingAs() stays logged in and would win over the panel session. */
    private function asAdmin(): static
    {
        auth()->forgetGuards();

        return $this->actingAs($this->admin, 'web');
    }

    private function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent("{$name}.pdf", file_get_contents(base_path("tests/Fixtures/contest/{$name}.pdf")));
    }

    private function send(User $user, string $slot, UploadedFile $file)
    {
        Sanctum::actingAs($user);

        return $this->postJson("/api/v1/event/files/{$slot}", ['file' => $file]);
    }

    /** A complete, valid entry; $seed keeps the picture different per tester. */
    private function enter(User $user, string $survey = 'survey_lengkap'): void
    {
        $this->send($user, 'survey', $this->pdf($survey))->assertOk();
        $this->send($user, 'view3d', UploadedFile::fake()->image('a.jpg', 1920, 1000 + $user->id))->assertOk();
    }

    public function test_hidden_event_is_only_open_to_an_admin_and_the_toggle_shows_it(): void
    {
        $this->get('/event')->assertNotFound();
        $this->getJson('/api/v1/event')->assertNotFound();
        $this->assertNotContains('event', collect($this->getJson('/api/v1/config')->json('content'))->pluck('category'));

        $this->actingAs($this->admin)->get('/event')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Event/Index')->where('event.founder_price_idr', 899000));

        $this->asAdmin()->post('/backend/contest/visibility', ['visible' => true])->assertSessionHasNoErrors();
        auth()->forgetGuards();
        $this->getJson('/api/v1/event')->assertOk();
        $this->assertSame('event', $this->getJson('/api/v1/config')->json('content.0.category'));
        $this->asAdmin()->post('/backend/contest/visibility', ['visible' => false]);
        $this->assertSame([], Contest::notices());
    }

    public function test_announcement_follows_the_status_and_comes_first(): void
    {
        Contest::setVisible(true);
        $ids = [];
        foreach (['preview', 'running', 'judging', 'done'] as $status) {
            Contest::setStatus($status);
            $first = $this->getJson('/api/v1/config')->assertOk()->json('content.0');
            $this->assertSame('announcement', $first['type']);
            $this->assertSame('event', $first['category']);
            $this->assertStringContainsString('/event', $first['url']);
            $ids[] = $first['id'];
        }
        $this->assertCount(4, array_unique($ids));
        $this->get('/event')->assertOk();
    }

    public function test_nobody_can_join_or_upload_before_the_start_or_after_the_end(): void
    {
        $user = $this->tester();
        foreach (['preview', 'judging', 'done'] as $status) {
            Contest::setStatus($status);
            Sanctum::actingAs($user);
            $this->postJson('/api/v1/event/join')->assertUnprocessable();
            $this->send($user, 'survey', $this->pdf('survey_lengkap'))->assertUnprocessable();
        }
        $this->assertSame(0, ContestEntry::count());
    }

    public function test_joining_opens_pro_for_free_accounts_only(): void
    {
        Contest::setStatus('running');
        $free = $this->tester();
        Sanctum::actingAs($free);
        $this->postJson('/api/v1/event/join')->assertOk()->assertJsonPath('user.is_pro', true);
        $free->refresh();
        $this->assertSame('pro_pass_2d', $free->package->code);
        $this->assertSame('2026-12-30 16:59:59', $free->package_expires_at->toDateTimeString());
        $this->postJson('/api/v1/event/join')->assertOk();
        $this->assertSame(1, $free->packageHistories()->count());

        $paid = $this->tester('Ani', 'quick_calc_unlock');
        Sanctum::actingAs($paid);
        $this->postJson('/api/v1/event/join')->assertOk();
        $this->assertSame('quick_calc_unlock', $paid->refresh()->package->code);
    }

    public function test_real_exports_are_scored_at_once(): void
    {
        Contest::setStatus('running');
        $user = $this->tester();
        $res = $this->send($user, 'survey', $this->pdf('survey_lengkap'))->assertOk();
        // cover 6, 4 rooms 4.8, room info 8, photo coverage 8, 12 photos 8.4, works 8; plan 10
        $this->assertEqualsWithDelta(43.2, $res->json('entry.result.parts.0.points'), 0.05);
        $this->assertEqualsWithDelta(53.2, $res->json('entry.score'), 0.05);
        $this->assertFalse($res->json('entry.is_valid'));

        $res = $this->send($user, 'rab', $this->pdf('rab_lengkap'))->assertOk();
        // 25 rows 12, 9 of 25 priced 2.9, total 4, labor 3
        $this->assertEqualsWithDelta(21.9, $res->json('entry.result.parts.1.points'), 0.05);

        $res = $this->send($user, 'view3d', UploadedFile::fake()->image('a.jpg', 1920, 1080))->assertOk();
        $this->assertTrue($res->json('entry.is_valid'));
        $this->assertSame(1, $res->json('entry.rank'));
        $this->assertSame('Budi S.', $res->json('event.top.0.name'));
    }

    public function test_an_empty_report_scores_low_and_english_white_label_scores_the_same(): void
    {
        Contest::setStatus('running');
        $empty = $this->send($this->tester('A'), 'survey', $this->pdf('survey_kosong'))->assertOk();
        $this->assertEqualsWithDelta(1.2, $empty->json('entry.result.parts.0.points'), 0.05);
        $en = $this->send($this->tester('B'), 'survey', $this->pdf('survey_en_wl'))->assertOk();
        $this->assertEqualsWithDelta(43.2, $en->json('entry.result.parts.0.points'), 0.05);
        $this->assertNotNull($this->send($this->tester('C'), 'rab', $this->pdf('rab_sedikit'))->assertOk()->json('entry.score'));
    }

    public function test_wrong_foreign_and_copied_files_are_refused(): void
    {
        Contest::setStatus('running');
        $user = $this->tester();
        $this->send($user, 'survey', $this->pdf('rab_lengkap'))->assertUnprocessable();
        $this->send($user, 'rab', $this->pdf('survey_lengkap'))->assertUnprocessable();
        $this->send($user, 'survey', UploadedFile::fake()->createWithContent('x.pdf', "%PDF-1.4\nLaporan Hasil Survey"))->assertUnprocessable();
        $this->send($user, 'view3d', UploadedFile::fake()->image('kecil.jpg', 400, 300))->assertUnprocessable();
        $this->assertSame(0, ContestEntry::count());

        $this->send($user, 'survey', $this->pdf('survey_lengkap'))->assertOk();
        $this->send($this->tester('Peniru'), 'survey', $this->pdf('survey_lengkap'))->assertUnprocessable()
            ->assertJsonPath('errors.file.0', 'File ini sudah dikirim peserta lain. Kirim karyamu sendiri.');
    }

    public function test_a_new_file_replaces_the_old_one_and_account_deletion_removes_files(): void
    {
        Contest::setStatus('running');
        $user = $this->tester();
        $this->send($user, 'survey', $this->pdf('survey_kosong'))->assertOk();
        $this->send($user, 'survey', $this->pdf('survey_lengkap'))->assertOk();
        $this->assertCount(1, Storage::disk('local')->allFiles("contest/{$user->id}"));

        $user->delete();
        $this->assertSame([], Storage::disk('local')->allFiles("contest/{$user->id}"));
        $this->assertSame(0, ContestEntry::count());
    }

    public function test_app_link_signs_in_once(): void
    {
        Contest::setVisible(true);
        $user = $this->tester();
        Sanctum::actingAs($user);
        $url = $this->postJson('/api/v1/event/link')->assertOk()->json('url');
        $code = explode('#kode=', $url)[1];

        $this->assertNotEmpty($this->postJson('/api/v1/event/session', ['code' => $code])->assertOk()->json('token'));
        $this->postJson('/api/v1/event/session', ['code' => $code])->assertUnauthorized();
    }

    public function test_admin_runs_the_event_corrects_scores_and_gives_the_prizes(): void
    {
        $step = fn (string $status) => $this->asAdmin()->post('/backend/contest/status', ['status' => $status]);
        $step('done')->assertSessionHasErrors('status');
        $step('running')->assertSessionHasNoErrors();
        $this->assertNotNull(AppSetting::getValue('contest_started_at'));
        // Trial while hidden: back to the start, then for real.
        $step('preview')->assertSessionHasNoErrors();
        $this->assertNull(AppSetting::getValue('contest_started_at'));
        Contest::setVisible(true);
        $step('running')->assertSessionHasNoErrors();
        $step('preview')->assertSessionHasErrors('status');

        $best = $this->tester('Best');
        $cheat = $this->tester('Cheat');
        $yearly = $this->tester('Yearly', 'ruangin_pro_yearly');
        $this->enter($best);
        $this->enter($cheat, 'survey_en_wl');
        $this->enter($yearly, 'survey_kosong');
        $half = $this->tester('Half');
        $this->send($half, 'rab', $this->pdf('rab_sedikit'))->assertOk();

        $entry = ContestEntry::where('user_id', $cheat->id)->first();
        $this->asAdmin()->put("/backend/contest/{$entry->id}", ['adjustment' => 0, 'is_disqualified' => true])
            ->assertSessionHasErrors('judge_note');
        $this->asAdmin()->put("/backend/contest/{$entry->id}", ['adjustment' => 0, 'is_disqualified' => true, 'judge_note' => 'Foto dari internet'])
            ->assertSessionHasNoErrors();
        $this->asAdmin()->get("/backend/contest/{$entry->id}/files/survey")->assertOk();

        $this->asAdmin()->post('/backend/contest/finish');
        $this->assertSame('running', Contest::status());
        $step('judging')->assertSessionHasNoErrors();
        $this->asAdmin()->post('/backend/contest/finish')->assertRedirect();
        $this->assertSame('done', Contest::status());

        $this->assertSame(Package::SAHABAT_SKET_CODE, $best->refresh()->package->code);
        $this->assertNull($best->package_expires_at);
        $this->assertSame(1, ContestEntry::where('user_id', $best->id)->value('final_rank'));
        $this->assertSame('needs_manual', ContestEntry::where('user_id', $yearly->id)->value('prize_status'));
        $this->assertSame('ruangin_pro_yearly', $yearly->refresh()->package->code);
        $this->assertNotSame(Package::SAHABAT_SKET_CODE, $cheat->refresh()->package->code);
        $this->assertNotSame(Package::SAHABAT_SKET_CODE, $half->refresh()->package->code);

        $this->asAdmin()->get('/backend/contest')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Contest/Index')->has('entries', 4));
    }

    public function test_panel_needs_permission(): void
    {
        $this->actingAs($this->tester(), 'web')->get('/backend/contest')->assertForbidden();
        $this->actingAs($this->tester(), 'web')->post('/backend/contest/status', ['status' => 'running'])->assertForbidden();
    }
}
