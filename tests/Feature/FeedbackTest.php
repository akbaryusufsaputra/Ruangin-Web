<?php

namespace Tests\Feature;

use App\Models\Feedback;
use App\Models\FeedbackComment;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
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
        $this->assertCount(4, $res->json('filters.categories'));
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
        \App\Models\AppSetting::setValue('admin_notification_email', 'tim@example.test');

        $bug = $this->submit($this->budi, ['category' => 'bug_report', 'title' => 'Tombol simpan tidak merespons']);
        $this->submit($this->budi);

        Mail::assertSent(\App\Mail\FeedbackBugReportedMail::class, fn ($m) => $m->hasTo('tim@example.test') && $m->feedback->id === $bug);
        Mail::assertSent(\App\Mail\FeedbackBugReportedMail::class, 1);

        // Others see only the public idea; the author sees both, flagged private.
        $this->as($this->rina)->getJson('/api/v1/feedback')->assertJsonPath('meta.total', 1);
        $this->as($this->rina)->getJson("/api/v1/feedback/{$bug}")->assertNotFound();
        $this->as($this->rina)->postJson("/api/v1/feedback/{$bug}/upvote")->assertNotFound();
        $this->as($this->rina)->postJson("/api/v1/feedback/{$bug}/comments", ['body' => 'sama'])->assertNotFound();

        $this->as($this->budi)->getJson('/api/v1/feedback')->assertJsonPath('meta.total', 2);
        $this->as($this->budi)->getJson("/api/v1/feedback/{$bug}")->assertOk()->assertJsonPath('feedback.is_private', true);
        $this->as($this->budi)->postJson("/api/v1/feedback/{$bug}/comments", ['body' => 'Terjadi di Android 15'])->assertCreated();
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

    public function test_screenshots_are_stored_and_returned(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $file = fn ($n) => \Illuminate\Http\UploadedFile::fake()->image("shot{$n}.jpg", 720, 1280);

        $this->as($this->rina)->post('/api/v1/feedback', [
            'category' => 'bug_report', 'title' => 'Crash saat ekspor', 'description' => 'Aplikasi tertutup saat ekspor PDF.',
            'screenshots' => [$file(1), $file(2), $file(3), $file(4)],
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('screenshots');

        $res = $this->as($this->rina)->post('/api/v1/feedback', [
            'category' => 'bug_report', 'title' => 'Crash saat ekspor', 'description' => 'Aplikasi tertutup saat ekspor PDF.',
            'screenshots' => [$file(1), $file(2)],
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->assertCount(2, $res->json('feedback.attachments'));
        $item = Feedback::findOrFail($res->json('feedback.id'));
        foreach ($item->attachments as $path) {
            \Illuminate\Support\Facades\Storage::disk('public')->assertExists($path);
        }

        $this->asAdmin()->get(route('admin.feedback.show', $item))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('attachments', 2));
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
        $this->assertSame(2, \App\Models\ContentReport::count());

        $this->asAdmin()->get(route('admin.feedback.index'))->assertInertia(fn (Assert $page) => $page->where('reportedCount', 1));
        $this->asAdmin()->getJson(route('admin.feedback.table', ['reported' => 1]))->assertOk()
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.open_reports_count', 2);
        $this->asAdmin()->get(route('admin.feedback.show', $id))->assertInertia(fn (Assert $page) => $page
            ->where('reports.0.reason', 'Kasar / menyinggung')
            ->where('comments.0.reports.0.reason', 'Spam / iklan'));

        $this->asAdmin()->post(route('admin.feedback.reports.resolve', $id))->assertRedirect();
        $this->assertSame(0, \App\Models\ContentReport::whereNull('resolved_at')->count());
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
}
