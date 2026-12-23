<?php

namespace Tests\Feature;

use App\Mail\FeedbackBugReportedMail;
use App\Mail\FeedbackRepliedMail;
use App\Models\AppSetting;
use App\Models\ContentReport;
use App\Models\Feedback;
use App\Models\FeedbackComment;
use App\Models\Package;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FeedbackTest extends TestCase
{
    use RefreshDatabase;

    private User $rina;

    private User $budi;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
        $this->rina = $this->mobileUser('Rina Kontraktor', 'rina@example.test');
        $this->budi = $this->mobileUser('Budi Tukang', 'budi@example.test');
        $this->admin = User::where('email', 'admin@sketyuk.local')->firstOrFail();
    }

    private function mobileUser(string $name, string $email): User
    {
        $id = $this->postJson('/api/v1/auth/register', ['name' => $name, 'email' => $email, 'password' => 'password123'])
            ->assertCreated()->json('user.id');

        return User::findOrFail($id);
    }

    /** API call as a mobile user (fresh guards so users never leak between calls). */
    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($user);

        return $this;
    }

    private function asAdmin(?User $admin = null): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($admin ?? $this->admin);
    }

    private function submit(User $user, array $data = []): int
    {
        return $this->as($user)->postJson('/api/v1/feedback', $data + [
            'category' => 'feature_idea',
            'reporter_role' => 'homeowner',
            'title' => 'Katalog Furnitur & Sanitari 3D',
            'description' => 'Tambahkan objek kloset, wastafel, kitchen set di Canvas 2D.',
            'app_version' => '1.4.0',
            'platform' => 'android',
            'device_model' => 'Pixel 8',
        ])->assertCreated()->json('feedback.id');
    }

    public function test_submit_validates_and_returns_the_item(): void
    {
        $this->as($this->rina)->postJson('/api/v1/feedback', ['category' => 'gosip', 'title' => 'x', 'description' => 'pendek'])
            ->assertUnprocessable()->assertJsonValidationErrors(['category', 'title', 'description']);

        $this->as($this->rina)->postJson('/api/v1/feedback', [
            'category' => 'bug_report', 'title' => 'Aplikasi crash saat ekspor PDF', 'description' => 'Setiap ekspor RAB ke PDF aplikasi tertutup sendiri.',
        ])->assertCreated()
            ->assertJsonPath('feedback.status.code', 'new')
            ->assertJsonPath('feedback.status.label', 'Baru')
            ->assertJsonPath('feedback.category.label', 'Lapor Bug')
            ->assertJsonPath('feedback.reporter_role', null)
            ->assertJsonPath('feedback.is_mine', true)
            ->assertJsonPath('feedback.upvotes_count', 0)
            ->assertJsonPath('feedback.author.name', 'Rina Kontraktor')
            ->assertJsonMissingPath('feedback.author.email');
    }

    public function test_board_lists_everyone_sorted_by_upvotes_with_filters(): void
    {
        $idea = $this->submit($this->rina);
        $bug = $this->submit($this->budi, ['category' => 'ui_ux', 'title' => 'Tombol simpan kurang terlihat']);
        $this->as($this->rina)->postJson("/api/v1/feedback/{$bug}/upvote")->assertOk();

        $res = $this->as($this->rina)->getJson('/api/v1/feedback')->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('feedback.0.id', $bug)
            ->assertJsonPath('feedback.0.has_upvoted', true)
            ->assertJsonPath('feedback.0.is_mine', false)
            ->assertJsonPath('feedback.1.id', $idea)
            ->assertJsonPath('feedback.1.has_upvoted', false);
        $this->assertCount(6, $res->json('filters.categories'));
        $this->assertSame(['new', 'reviewing', 'in_progress', 'done'], array_column($res->json('filters.statuses'), 'code'));

        $this->as($this->rina)->getJson('/api/v1/feedback?sort=new')->assertJsonPath('feedback.0.id', $bug);
        $this->as($this->rina)->getJson('/api/v1/feedback?category=feature_idea')->assertJsonPath('meta.total', 1)->assertJsonPath('feedback.0.id', $idea);
        $this->as($this->rina)->getJson('/api/v1/feedback?mine=1')->assertJsonPath('meta.total', 1)->assertJsonPath('feedback.0.id', $idea);
        $this->as($this->rina)->getJson('/api/v1/feedback?status=done')->assertJsonPath('meta.total', 0);
        $this->as($this->rina)->getJson('/api/v1/feedback?category=nope')->assertUnprocessable();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/feedback')->assertUnauthorized();
    }

    public function test_bug_reports_are_private_and_notify_the_admin(): void
    {
        AppSetting::setValue('admin_notification_email', 'tim@example.test');

        $bug = $this->submit($this->budi, ['category' => 'bug_report', 'title' => 'Tombol simpan tidak merespons']);
        $this->submit($this->budi);

        Mail::assertSent(FeedbackBugReportedMail::class, fn ($m) => $m->hasTo('tim@example.test') && $m->feedback->id === $bug);
        Mail::assertSent(FeedbackBugReportedMail::class, 2); // every category notifies the admin

        // Others see only the public idea; the author sees both, flagged private.
        $this->as($this->rina)->getJson('/api/v1/feedback')->assertJsonPath('meta.total', 1);
        $this->as($this->rina)->getJson("/api/v1/feedback/{$bug}")->assertNotFound();
        $this->as($this->rina)->postJson("/api/v1/feedback/{$bug}/upvote")->assertNotFound();
        $this->as($this->rina)->postJson("/api/v1/feedback/{$bug}/comments", ['body' => 'sama'])->assertNotFound();

        $this->as($this->budi)->getJson('/api/v1/feedback')->assertJsonPath('meta.total', 2);
        $this->as($this->budi)->getJson("/api/v1/feedback/{$bug}")->assertOk()->assertJsonPath('feedback.is_private', true);
        $this->as($this->budi)->postJson("/api/v1/feedback/{$bug}/comments", ['body' => 'Terjadi di Android 15'])->assertCreated();
        Mail::assertSent(FeedbackBugReportedMail::class, fn ($m) => $m->feedback->id === $bug && $m->comment?->body === 'Terjadi di Android 15');
        Mail::assertSent(FeedbackBugReportedMail::class, 3);
    }

    public function test_only_the_authors_own_comment_notifies_the_admin(): void
    {
        AppSetting::setValue('admin_notification_email', 'tim@example.test');
        $id = $this->submit($this->rina);
        Mail::assertSent(FeedbackBugReportedMail::class, fn ($m) => $m->comment === null && $m->envelope()->subject === 'Masukan baru (Ide Fitur): Katalog Furnitur & Sanitari 3D');

        $this->as($this->budi)->postJson("/api/v1/feedback/{$id}/comments", ['body' => 'Setuju!'])->assertCreated();
        Mail::assertSent(FeedbackBugReportedMail::class, 1);

        $this->as($this->rina)->postJson("/api/v1/feedback/{$id}/comments", ['body' => 'Tambahan: kitchen set juga'])->assertCreated();
        Mail::assertSent(FeedbackBugReportedMail::class, 2);
    }

    public function test_team_reply_and_done_status_email_the_author(): void
    {
        $id = $this->submit($this->rina);

        $this->asAdmin()->post("/backend/feedback/{$id}/comments", ['body' => 'Sedang kami kerjakan.'])->assertSessionHas('alertState', 'success');
        Mail::assertSent(FeedbackRepliedMail::class, fn ($m) => $m->hasTo('rina@example.test') && $m->reply === 'Sedang kami kerjakan.');

        $this->asAdmin()->put("/backend/feedback/{$id}/status", ['status' => 'in_progress']);
        Mail::assertSent(FeedbackRepliedMail::class, 1);
        $this->asAdmin()->put("/backend/feedback/{$id}/status", ['status' => 'done']);
        Mail::assertSent(FeedbackRepliedMail::class, fn ($m) => $m->hasTo('rina@example.test') && $m->reply === null);
        Mail::assertSent(FeedbackRepliedMail::class, 2);
        (new FeedbackRepliedMail(Feedback::find($id), 'Halo'))->render(); // template renders

        // Hidden item, deactivated or deleted account: no email, but the reply is still saved.
        $this->asAdmin()->post("/backend/feedback/{$id}/toggle-hidden");
        $this->asAdmin()->post("/backend/feedback/{$id}/comments", ['body' => 'Disembunyikan'])->assertSessionHas('alertState', 'success');
        $this->asAdmin()->post("/backend/feedback/{$id}/toggle-hidden");
        $this->rina->update(['is_active' => false]);
        $this->asAdmin()->post("/backend/feedback/{$id}/comments", ['body' => 'Nonaktif'])->assertSessionHas('alertState', 'success');
        $this->rina->update(['is_active' => true]);
        $this->rina->deleteAccount('app');
        $this->asAdmin()->post("/backend/feedback/{$id}/comments", ['body' => 'Terhapus'])->assertSessionHas('alertState', 'success');
        Mail::assertSent(FeedbackRepliedMail::class, 2);
        $this->assertSame(4, FeedbackComment::where('feedback_id', $id)->where('is_staff', true)->count());
    }

    public function test_privacy_page_shows_the_support_email_not_the_admin_one(): void
    {
        $this->asAdmin()->put('/backend/whatsapp-settings', [
            'admin_whatsapp_number' => '6281234567890', 'admin_notification_email' => 'internal@example.test',
            'support_email' => 'bantuan@example.test', 'founder_quota' => 250,
        ])->assertRedirect();

        $this->app['auth']->forgetGuards();
        $this->get('/privacy')->assertInertia(fn (Assert $page) => $page->where('contactEmail', 'bantuan@example.test'));
    }

    public function test_account_payment_is_private_and_founder_reports_start_high(): void
    {
        $this->rina->update(['package_id' => Package::where('code', 'ruangin_pro_lifetime')->value('id')]);
        $pay = $this->submit($this->rina, ['category' => 'account_payment', 'title' => 'Pro belum aktif setelah bayar']);
        $idea = $this->submit($this->budi);

        $this->as($this->rina)->getJson("/api/v1/feedback/{$pay}")->assertOk()
            ->assertJsonPath('feedback.is_private', true)
            ->assertJsonPath('feedback.category.label', 'Akun & Pembayaran');
        $this->as($this->budi)->getJson("/api/v1/feedback/{$pay}")->assertNotFound();
        $this->assertSame('high', Feedback::find($pay)->priority);
        $this->assertSame('normal', Feedback::find($idea)->priority);
    }

    public function test_admin_sets_pic_priority_and_internal_note_never_sent_to_the_app(): void
    {
        $id = $this->submit($this->rina);
        $this->submit($this->budi);

        $this->asAdmin()->put("/backend/feedback/{$id}/triage", ['priority' => 'urgent', 'assigned_to' => $this->rina->id])
            ->assertSessionHasErrors(['priority', 'assigned_to']);
        $this->asAdmin()->put("/backend/feedback/{$id}/triage", [
            'priority' => 'high', 'assigned_to' => $this->admin->id, 'internal_note' => 'Rahasia: cek log Play Console',
        ])->assertRedirect("/backend/feedback/{$id}");
        $this->assertDatabaseHas('activity_logs', ['action' => 'feedback.triage']);

        $this->asAdmin()->getJson('/backend/feedback/table?filters[priority]=high')->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.assignee.name', $this->admin->name);
        $this->asAdmin()->getJson("/backend/feedback/table?filters[assigned_to]={$this->admin->id}")->assertJsonPath('total', 1);
        $this->asAdmin()->get("/backend/feedback/{$id}")->assertInertia(fn (Assert $page) => $page
            ->where('feedback.internal_note', 'Rahasia: cek log Play Console')
            ->has('admins'));

        foreach (['/api/v1/feedback', "/api/v1/feedback/{$id}"] as $url) {
            $body = $this->as($this->rina)->getJson($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('Rahasia', $body);
            $this->assertStringNotContainsString('assigned_to', $body);
        }
    }

    public function test_offline_resend_with_same_client_uuid_creates_one_item(): void
    {
        $data = ['client_uuid' => 'c0ffee-1'];
        $first = $this->submit($this->rina, $data);

        $this->as($this->rina)->postJson('/api/v1/feedback', $data + [
            'category' => 'feature_idea', 'title' => 'Katalog Furnitur & Sanitari 3D', 'description' => 'Tambahkan objek kloset di Canvas 2D.',
        ])->assertOk()->assertJsonPath('feedback.id', $first);

        // Another user may reuse the same uuid string: separate item.
        $this->assertNotSame($first, $this->submit($this->budi, $data));
        $this->assertSame(2, Feedback::count());
    }

    /** Fake public disk; a real `local` disk on a test root so its signed URLs are served for real. */
    private function fakeDisks(): void
    {
        Storage::fake('public');
        $root = storage_path('framework/testing/disks/private');
        (new Filesystem)->cleanDirectory($root);
        config(['filesystems.disks.local.root' => $root]);
        Storage::forgetDisk('local');
    }

    public function test_screenshots_are_stored_and_returned(): void
    {
        $this->fakeDisks();
        $file = fn ($n) => UploadedFile::fake()->image("shot{$n}.jpg", 720, 1280);

        $this->as($this->rina)->post('/api/v1/feedback', [
            'category' => 'bug_report', 'title' => 'Crash saat ekspor', 'description' => 'Aplikasi tertutup saat ekspor PDF.',
            'screenshots' => [$file(1), $file(2), $file(3), $file(4)],
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('screenshots');

        $res = $this->as($this->rina)->post('/api/v1/feedback', [
            'category' => 'bug_report', 'title' => 'Crash saat ekspor', 'description' => 'Aplikasi tertutup saat ekspor PDF.',
            'screenshots' => [$file(1), $file(2)],
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->assertCount(2, $urls = $res->json('feedback.attachments'));
        $item = Feedback::findOrFail($res->json('feedback.id'));
        foreach ($item->attachments as $path) {
            Storage::disk('local')->assertExists($path);
            Storage::disk('public')->assertMissing($path);
        }

        // Bug report screenshots: signed URL that opens without a token, expires after 30 minutes.
        $this->app['auth']->forgetGuards();
        $this->assertStringContainsString('/private-files/feedback/', $urls[0]);
        $this->get($urls[0])->assertOk();
        $this->get(strtok($urls[0], '?'))->assertForbidden();
        $this->travel(31)->minutes();
        $this->get($urls[0])->assertForbidden();
        $this->travelBack();

        $this->asAdmin()->get(route('admin.feedback.show', $item))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('attachments', 2));

        // Public ideas keep plain public URLs.
        $idea = $this->as($this->rina)->post('/api/v1/feedback', [
            'category' => 'feature_idea', 'title' => 'Mode gelap', 'description' => 'Tolong tambahkan mode gelap.', 'screenshots' => [$file(1)],
        ], ['Accept' => 'application/json'])->assertCreated();
        Storage::disk('public')->assertExists(Feedback::findOrFail($idea->json('feedback.id'))->attachments[0]);
        $this->assertStringContainsString('/storage/feedback/', $idea->json('feedback.attachments.0'));
    }

    public function test_privatize_command_moves_old_private_attachments_and_is_rerunnable(): void
    {
        $this->fakeDisks();
        $bug = Feedback::create(['user_id' => $this->rina->id, 'category' => 'bug_report', 'title' => 'Lama', 'description' => 'Laporan lama', 'attachments' => ['feedback/1/a.jpg', 'feedback/1/gone.jpg']]);
        $idea = Feedback::create(['user_id' => $this->rina->id, 'category' => 'feature_idea', 'title' => 'Ide', 'description' => 'Ide publik', 'attachments' => ['feedback/2/b.jpg']]);
        Storage::disk('public')->put('feedback/1/a.jpg', 'bug-bytes');
        Storage::disk('public')->put('feedback/2/b.jpg', 'idea-bytes');

        $this->artisan('feedback:privatize-attachments')->assertSuccessful();
        $this->assertSame('bug-bytes', Storage::disk('local')->get('feedback/1/a.jpg'));
        Storage::disk('public')->assertMissing('feedback/1/a.jpg');
        Storage::disk('public')->assertExists('feedback/2/b.jpg');

        $this->artisan('feedback:privatize-attachments')->assertSuccessful();
        Storage::disk('local')->assertExists('feedback/1/a.jpg');
        $this->assertCount(2, $bug->fresh()->attachmentUrls());
        $this->assertStringContainsString('/storage/feedback/2/b.jpg', $idea->attachmentUrls()[0]);
    }

    public function test_users_report_feedback_and_comments_and_admin_reviews(): void
    {
        $id = $this->submit($this->rina);
        $commentId = $this->as($this->rina)->postJson("/api/v1/feedback/{$id}/comments", ['body' => 'Promo jualan, klik link ini'])
            ->json('comment.id');

        $this->as($this->budi)->postJson("/api/v1/feedback/{$id}/report", ['reason' => 'nope'])->assertUnprocessable();
        $this->as($this->budi)->postJson("/api/v1/feedback/{$id}/report", ['reason' => 'spam'])->assertCreated();
        $this->as($this->budi)->postJson("/api/v1/feedback/{$id}/report", ['reason' => 'abusive', 'note' => 'kasar'])->assertCreated();
        $this->as($this->budi)->postJson("/api/v1/feedback/{$id}/comments/{$commentId}/report", ['reason' => 'spam'])->assertCreated();
        $this->as($this->budi)->postJson("/api/v1/feedback/{$id}/comments/999999/report", ['reason' => 'spam'])->assertNotFound();
        $this->assertSame(2, ContentReport::count());

        $this->asAdmin()->get(route('admin.feedback.index'))->assertInertia(fn (Assert $page) => $page->where('reportedCount', 1));
        $this->asAdmin()->getJson(route('admin.feedback.table', ['reported' => 1]))->assertOk()
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.open_reports_count', 2);
        $this->asAdmin()->get(route('admin.feedback.show', $id))->assertInertia(fn (Assert $page) => $page
            ->where('reports.0.reason', 'Kasar / menyinggung')
            ->where('comments.0.reports.0.reason', 'Spam / iklan'));

        $this->asAdmin()->post(route('admin.feedback.reports.resolve', $id))->assertRedirect();
        $this->assertSame(0, ContentReport::whereNull('resolved_at')->count());
        $this->asAdmin()->getJson(route('admin.feedback.table', ['reported' => 1]))->assertJsonPath('total', 0);
    }

    public function test_upvote_is_idempotent_and_removable(): void
    {
        $id = $this->submit($this->rina);

        $this->as($this->budi)->postJson("/api/v1/feedback/{$id}/upvote")->assertOk()->assertExactJson(['upvotes_count' => 1, 'has_upvoted' => true]);
        $this->as($this->budi)->postJson("/api/v1/feedback/{$id}/upvote")->assertOk()->assertJsonPath('upvotes_count', 1);
        $this->as($this->rina)->postJson("/api/v1/feedback/{$id}/upvote")->assertOk()->assertJsonPath('upvotes_count', 2);
        $this->as($this->budi)->deleteJson("/api/v1/feedback/{$id}/upvote")->assertOk()->assertExactJson(['upvotes_count' => 1, 'has_upvoted' => false]);
        $this->as($this->budi)->deleteJson("/api/v1/feedback/{$id}/upvote")->assertOk()->assertJsonPath('upvotes_count', 1);

        $this->assertSame(1, Feedback::find($id)->upvotes_count);
        $this->as($this->budi)->postJson('/api/v1/feedback/999999/upvote')->assertNotFound();
    }

    public function test_comments_show_in_detail_and_count(): void
    {
        $id = $this->submit($this->rina);

        $this->as($this->budi)->postJson("/api/v1/feedback/{$id}/comments", ['body' => ''])->assertUnprocessable();
        $this->as($this->budi)->postJson("/api/v1/feedback/{$id}/comments", ['body' => 'Setuju, butuh banget kitchen set.'])
            ->assertCreated()
            ->assertJsonPath('comment.author.name', 'Budi Tukang')
            ->assertJsonPath('comment.is_mine', true)
            ->assertJsonPath('comment.is_staff', false)
            ->assertJsonPath('comments_count', 1);

        $this->asAdmin()->post("/backend/feedback/{$id}/comments", ['body' => 'Sedang kami kerjakan untuk rilis berikutnya.'])
            ->assertSessionHas('alertState', 'success');

        $this->as($this->rina)->getJson("/api/v1/feedback/{$id}")->assertOk()
            ->assertJsonPath('feedback.comments_count', 2)
            ->assertJsonPath('comments.0.body', 'Setuju, butuh banget kitchen set.')
            ->assertJsonPath('comments.0.is_mine', false)
            ->assertJsonPath('comments.1.is_staff', true)
            ->assertJsonPath('comments.1.author.name', 'Tim SketYuk!');
    }

    public function test_hidden_feedback_is_only_visible_to_its_author(): void
    {
        $id = $this->submit($this->rina);
        $this->asAdmin()->post("/backend/feedback/{$id}/toggle-hidden")->assertSessionHas('alertState', 'success');
        $this->assertTrue(Feedback::find($id)->is_hidden);

        $this->as($this->budi)->getJson('/api/v1/feedback')->assertJsonPath('meta.total', 0);
        $this->as($this->budi)->getJson("/api/v1/feedback/{$id}")->assertNotFound();
        $this->as($this->budi)->postJson("/api/v1/feedback/{$id}/upvote")->assertNotFound();
        $this->as($this->budi)->postJson("/api/v1/feedback/{$id}/comments", ['body' => 'halo'])->assertNotFound();

        $this->as($this->rina)->getJson('/api/v1/feedback')->assertJsonPath('meta.total', 1)->assertJsonPath('feedback.0.is_hidden', true);
        $this->as($this->rina)->getJson("/api/v1/feedback/{$id}")->assertOk();

        $this->asAdmin()->post("/backend/feedback/{$id}/toggle-hidden");
        $this->as($this->budi)->getJson('/api/v1/feedback')->assertJsonPath('meta.total', 1);
    }

    public function test_admin_triages_replies_moderates_and_deletes(): void
    {
        $id = $this->submit($this->rina);
        $this->as($this->budi)->postJson("/api/v1/feedback/{$id}/comments", ['body' => 'spam spam spam'])->assertCreated();
        $comment = FeedbackComment::where('feedback_id', $id)->sole();

        // List, badge and detail page.
        $this->asAdmin()->get('/backend/feedback')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Feedback/Index')
                ->where('summary.0.code', 'new')->where('summary.0.total', 1)
                ->where('menuBadges.menuFeedback', 1));
        $this->asAdmin()->getJson('/backend/feedback/table?filters[category]=feature_idea')->assertOk()->assertJsonPath('total', 1);
        $this->asAdmin()->get("/backend/feedback/{$id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Feedback/Show')->has('comments', 1));

        // Status change.
        $this->asAdmin()->put("/backend/feedback/{$id}/status", ['status' => 'bogus'])->assertSessionHasErrors('status');
        $this->asAdmin()->put("/backend/feedback/{$id}/status", ['status' => 'in_progress'])->assertRedirect("/backend/feedback/{$id}");
        $this->as($this->rina)->getJson("/api/v1/feedback/{$id}")->assertJsonPath('feedback.status.label', 'Dikerjakan');
        $this->assertDatabaseHas('activity_logs', ['action' => 'feedback.status']);

        // Hide the spam comment: gone from the app, counter drops; unhide restores it.
        $this->asAdmin()->post("/backend/feedback/{$id}/comments/{$comment->id}/toggle-hidden");
        $this->as($this->rina)->getJson("/api/v1/feedback/{$id}")->assertJsonPath('feedback.comments_count', 0)->assertJsonCount(0, 'comments');
        $this->asAdmin()->post("/backend/feedback/{$id}/comments/{$comment->id}/toggle-hidden");
        $this->assertSame(1, Feedback::find($id)->comments_count);

        // A comment from another item cannot be toggled through this one.
        $other = $this->submit($this->budi, ['title' => 'Mode gelap untuk aplikasi']);
        $this->asAdmin()->post("/backend/feedback/{$other}/comments/{$comment->id}/toggle-hidden")->assertNotFound();

        // Delete.
        $this->asAdmin()->delete("/backend/feedback/{$id}")->assertRedirect('/backend/feedback');
        $this->assertSoftDeleted('feedback', ['id' => $id]);
        $this->as($this->rina)->getJson("/api/v1/feedback/{$id}")->assertNotFound();
    }

    public function test_permissions_gate_the_admin_module(): void
    {
        $id = $this->submit($this->rina);

        $viewer = User::factory()->create();
        $viewer->roles()->attach(Role::where('slug', 'analyst-viewer')->firstOrFail());
        $this->asAdmin($viewer)->get('/backend/feedback')->assertOk();
        $this->asAdmin($viewer)->put("/backend/feedback/{$id}/status", ['status' => 'done'])->assertForbidden();
        $this->asAdmin($viewer)->post("/backend/feedback/{$id}/comments", ['body' => 'hai'])->assertForbidden();
        $this->asAdmin($viewer)->delete("/backend/feedback/{$id}")->assertForbidden();

        $finance = User::factory()->create();
        $finance->roles()->attach(Role::where('slug', 'finance-monetization')->firstOrFail());
        $this->asAdmin($finance)->get('/backend/feedback')->assertForbidden();
        $this->asAdmin($finance)->get('/backend/dashboard')
            ->assertInertia(fn (Assert $page) => $page->missing('menuBadges.menuFeedback'));
    }

    public function test_tickets_have_their_own_admin_menu(): void
    {
        $ticket = $this->submit($this->rina, ['category' => 'support_ticket', 'title' => 'Pro belum aktif']);
        $bug = $this->submit($this->budi, ['category' => 'bug_report', 'title' => 'Tombol simpan macet']);

        // Each list and each set of counters holds only its own items.
        $this->asAdmin()->getJson('/backend/tickets/table')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $ticket);
        $this->asAdmin()->getJson('/backend/feedback/table')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $bug);
        $this->asAdmin()->get('/backend/tickets')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Feedback/Index')->where('tickets', true)
            ->where('summary.0.total', 1)
            ->where('menuBadges.menuTicket', 1)->where('menuBadges.menuFeedback', 1));
        $this->asAdmin()->get('/backend/feedback')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->missing('tickets')
            ->where('summary.0.total', 1)
            ->where('categories', fn ($categories) => ! collect($categories)->contains('value', 'support_ticket')));
        $this->asAdmin()->get('/backend/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('stats.newFeedback', 1)->where('stats.openBugReports', 1)->where('stats.openTickets', 1));

        // The shared detail page leads back to the item's own menu.
        $this->asAdmin()->get("/backend/feedback/{$ticket}")->assertInertia(fn (Assert $page) => $page
            ->where('indexUrl', route('admin.tickets.index'))->where('breadcrumbs.1.text', 'Tiket')
            ->where('mainMenu', fn ($menu) => collect($menu)->where('active', true)->pluck('uniqid')->all() === ['menuTicket']));
        $this->asAdmin()->get("/backend/feedback/{$bug}")->assertInertia(fn (Assert $page) => $page
            ->where('indexUrl', route('admin.feedback.index'))->where('breadcrumbs.1.text', 'Masukan & Bug'));

        // Reply, status and delete still work on a ticket.
        $this->asAdmin()->post("/backend/feedback/{$ticket}/comments", ['body' => 'Sedang kami cek.'])->assertRedirect("/backend/feedback/{$ticket}");
        Mail::assertSent(FeedbackRepliedMail::class, fn ($m) => $m->hasTo('rina@example.test'));
        $this->asAdmin()->put("/backend/feedback/{$ticket}/status", ['status' => 'reviewing'])->assertRedirect("/backend/feedback/{$ticket}");
        $this->asAdmin()->get('/backend/tickets')->assertInertia(fn (Assert $page) => $page->where('menuBadges.menuTicket', 0));
        $this->asAdmin()->delete("/backend/feedback/{$ticket}")->assertRedirect('/backend/tickets');
        $this->assertSoftDeleted('feedback', ['id' => $ticket]);

        $finance = User::factory()->create();
        $finance->roles()->attach(Role::where('slug', 'finance-monetization')->firstOrFail());
        $this->asAdmin($finance)->get('/backend/tickets')->assertForbidden();
        $this->asAdmin($finance)->getJson('/backend/tickets/table')->assertForbidden();
    }

    public function test_support_tickets_are_private_with_private_screenshots(): void
    {
        $this->fakeDisks();
        $res = $this->as($this->rina)->post('/api/v1/feedback', [
            'category' => 'support_ticket', 'title' => 'Pro belum aktif', 'description' => 'Sudah bayar tapi masih paket gratis.',
            'screenshots' => [UploadedFile::fake()->image('bukti.jpg', 720, 1280)],
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('feedback.category.code', 'support_ticket')
            ->assertJsonPath('feedback.category.label', 'Tiket Pribadi')
            ->assertJsonPath('feedback.is_private', true);
        $ticket = Feedback::findOrFail($res->json('feedback.id'));
        Storage::disk('local')->assertExists($ticket->attachments[0]);
        Storage::disk('public')->assertMissing($ticket->attachments[0]);

        $this->as($this->budi)->getJson("/api/v1/feedback/{$ticket->id}")->assertNotFound();
        $this->as($this->budi)->getJson('/api/v1/feedback')->assertJsonPath('meta.total', 0);
        $this->as($this->budi)->getJson('/api/v1/feedback?category=support_ticket')->assertJsonPath('meta.total', 0);
        $this->as($this->rina)->getJson('/api/v1/feedback?category=support_ticket')
            ->assertJsonPath('meta.total', 1)->assertJsonPath('feedback.0.id', $ticket->id);

        $this->asAdmin()->get('/backend/dashboard')
            ->assertInertia(fn (Assert $page) => $page->where('stats.openTickets', 1)->where('stats.openBugReports', 0));
    }

    public function test_old_tagged_bug_reports_move_to_support_tickets(): void
    {
        $tagged = Feedback::create(['user_id' => $this->rina->id, 'category' => 'bug_report', 'title' => '[Tiket] Lupa password', 'description' => 'Tidak bisa masuk akun.']);
        $bug = Feedback::create(['user_id' => $this->rina->id, 'category' => 'bug_report', 'title' => 'Crash saat ekspor', 'description' => 'Aplikasi tertutup.']);

        (require database_path('migrations/2026_12_23_090000_move_tagged_bug_reports_to_support_tickets.php'))->up();

        $this->assertSame(['support_ticket', 'Lupa password'], [$tagged->fresh()->category, $tagged->fresh()->title]);
        $this->assertSame(['bug_report', 'Crash saat ekspor'], [$bug->fresh()->category, $bug->fresh()->title]);
    }

    public function test_resent_comment_with_same_client_uuid_is_saved_and_emailed_once(): void
    {
        AppSetting::setValue('admin_notification_email', 'tim@example.test');
        $id = $this->submit($this->rina);
        Mail::assertSent(FeedbackBugReportedMail::class, 1);
        $send = fn (array $extra = []) => $this->as($this->rina)
            ->postJson("/api/v1/feedback/{$id}/comments", ['body' => 'Tambahan: kitchen set juga'] + $extra);

        $first = $send(['client_uuid' => 'cm-1'])->assertCreated()->assertJsonPath('comments_count', 1);
        $send(['client_uuid' => 'cm-1'])->assertOk()
            ->assertJsonPath('comment.id', $first->json('comment.id'))
            ->assertJsonPath('comments_count', 1);
        $this->assertSame(1, FeedbackComment::count());
        Mail::assertSent(FeedbackBugReportedMail::class, 2);

        // Older apps send no client_uuid: every comment is kept.
        $send()->assertCreated();
        $send()->assertCreated()->assertJsonPath('comments_count', 3);

        // A deleted comment still answers its resend, and nothing is added.
        FeedbackComment::findOrFail($first->json('comment.id'))->delete();
        $send(['client_uuid' => 'cm-1'])->assertOk()->assertJsonPath('comment.id', $first->json('comment.id'));
        $this->assertSame(3, FeedbackComment::withTrashed()->count());

        // The same uuid on another item is a client bug, not a resend.
        $other = $this->submit($this->rina, ['title' => 'Mode gelap untuk Canvas']);
        $this->as($this->rina)->postJson("/api/v1/feedback/{$other}/comments", ['body' => 'Halo', 'client_uuid' => 'cm-1'])
            ->assertUnprocessable();

        // Another user may use the same uuid string.
        $this->as($this->budi)->postJson("/api/v1/feedback/{$id}/comments", ['body' => 'Setuju!', 'client_uuid' => 'cm-1'])
            ->assertCreated();
        Mail::assertSent(FeedbackBugReportedMail::class, 5);
    }

    public function test_resent_feedback_after_delete_or_race_answers_with_the_saved_copy(): void
    {
        $data = ['client_uuid' => 'fb-1'];
        $first = $this->submit($this->rina, $data);
        Feedback::findOrFail($first)->delete();

        $payload = $data + ['category' => 'feature_idea', 'title' => 'Katalog Furnitur 3D', 'description' => 'Tambahkan objek kloset di Canvas 2D.'];
        $this->as($this->rina)->postJson('/api/v1/feedback', $payload)->assertOk()->assertJsonPath('feedback.id', $first);

        // Two copies at once: the other request inserts between our lookup and our insert.
        $winner = null;
        Feedback::creating(function (Feedback $f) use (&$winner) {
            if ($winner === null && $f->client_uuid === 'fb-2') {
                $winner = Feedback::query()->insertGetId([
                    'user_id' => $f->user_id, 'client_uuid' => 'fb-2', 'category' => 'feature_idea', 'title' => 'Copy lain',
                    'description' => 'Masuk lebih dulu.', 'status' => 'new', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
        $this->as($this->rina)->postJson('/api/v1/feedback', ['client_uuid' => 'fb-2'] + $payload)
            ->assertOk()->assertJsonPath('feedback.id', $winner);
        $this->assertSame(1, Feedback::where('client_uuid', 'fb-2')->count());
    }
}
