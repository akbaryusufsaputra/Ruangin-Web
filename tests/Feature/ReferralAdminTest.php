<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Package;
use App\Models\Referral;
use App\Models\ReferralCode;
use App\Models\Role;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Referral\Referrals;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** Panel "Kode Undangan" and the two-step verification that guards it. */
class ReferralAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@sketyuk.local')->firstOrFail();
    }

    private function otp(User $user): string
    {
        return app(Google2FA::class)->getCurrentOtp(decrypt($user->fresh()->two_factor_secret));
    }

    /** Sets up the authenticator app the way a person does. */
    private function enrol(User $user): array
    {
        $this->actingAs($user)->post('/backend/user/two-factor', ['password' => 'password123'])->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/backend/user/two-factor')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('confirmed', false)->where('setup.qr', fn (string $svg) => str_starts_with($svg, '<svg'))->where('setup.key', fn (string $key) => strlen($key) === 32));
        $res = $this->post('/backend/user/two-factor/confirm', ['code' => $this->otp($user)])->assertRedirect()->assertSessionHasNoErrors();

        return $res->getSession()->get('recovery_codes');
    }

    private function form(array $change = []): array
    {
        return $change + ['name' => 'Video RAB 3 menit', 'air_date' => now('Asia/Jakarta')->addDay()->toDateString(), 'max_uses' => 100];
    }

    public function test_only_super_admin_and_admin_may_open_it(): void
    {
        foreach (Role::whereIn('type', config('role.panel_types'))->get() as $role) {
            $user = User::factory()->create(['user_type' => 'admin']);
            $user->roles()->sync([$role->id]);
            $allowed = in_array($role->slug, ['super-admin', 'admin'], true);
            $this->actingAs($user)->get('/backend/referral-codes')->assertStatus($allowed ? 200 : 403);
            $create = $this->post('/backend/referral-codes', $this->form());
            $allowed ? $create->assertRedirect('/backend/user/two-factor') : $create->assertForbidden();
        }
        $this->assertSame(0, ReferralCode::count());
    }

    public function test_writing_needs_two_step_verification_and_expires(): void
    {
        $this->actingAs($this->admin)->get('/backend/referral-codes/create')->assertRedirect('/backend/user/two-factor');
        $this->enrol($this->admin);
        $this->get('/backend/referral-codes/create')->assertOk();

        $this->travel(31)->minutes();
        $this->post('/backend/referral-codes', $this->form())->assertRedirect('/backend/user/two-factor');
        $this->post('/backend/user/two-factor/verify', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/backend/referral-codes', $this->form())->assertRedirect('/backend/user/two-factor');
        $this->assertSame(0, ReferralCode::count());

        $this->travel(1)->minutes();
        $this->post('/backend/user/two-factor/verify', ['code' => $this->otp($this->admin)])->assertSessionHasNoErrors();
        $this->post('/backend/referral-codes', $this->form())->assertRedirect('/backend/referral-codes');
        $this->assertSame(1, ReferralCode::count());
    }

    public function test_enrolling_and_removing_need_the_password(): void
    {
        $this->actingAs($this->admin)->post('/backend/user/two-factor', ['password' => 'salah'])->assertSessionHasErrors('password');
        $this->assertNull($this->admin->fresh()->two_factor_secret);

        $this->enrol($this->admin);
        // A stolen session cannot replace or remove it.
        $secret = $this->admin->fresh()->two_factor_secret;
        $this->post('/backend/user/two-factor', ['password' => 'password123'])->assertForbidden();
        $this->delete('/backend/user/two-factor', ['password' => 'password123', 'code' => '000000'])->assertSessionHasErrors('code');
        $this->assertSame($secret, $this->admin->fresh()->two_factor_secret);

        $this->travel(1)->minutes();
        $this->delete('/backend/user/two-factor', ['password' => 'password123', 'code' => $this->otp($this->admin)])->assertSessionHasNoErrors();
        $this->assertNull($this->admin->fresh()->two_factor_secret);
    }

    public function test_recovery_code_works_once_and_secrets_stay_hidden(): void
    {
        $codes = $this->enrol($this->admin);
        $this->assertCount(8, $codes);
        $this->travel(31)->minutes();
        $this->post('/backend/user/two-factor/verify', ['code' => $codes[0]])->assertSessionHasNoErrors();
        $this->travel(31)->minutes();
        $this->post('/backend/user/two-factor/verify', ['code' => $codes[0]])->assertSessionHasErrors('code');

        $secret = decrypt($this->admin->fresh()->two_factor_secret);
        $page = $this->get('/backend/user/two-factor')->assertOk()->getContent();
        foreach ([$secret, $codes[1], 'two_factor_secret'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $page);
        }
    }

    public function test_guessing_the_six_digits_is_throttled(): void
    {
        $this->enrol($this->admin);
        $this->travel(31)->minutes();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/backend/user/two-factor/verify', ['code' => '00000'.$i]);
        }
        $this->post('/backend/user/two-factor/verify', ['code' => '000009'])->assertStatus(429);
    }

    public function test_video_code_is_created_edited_switched_off_and_logged(): void
    {
        $this->enrol($this->admin);
        $this->post('/backend/referral-codes', $this->form(['name' => '', 'max_uses' => 0]))->assertSessionHasErrors(['name', 'max_uses']);
        $this->post('/backend/referral-codes', $this->form(['code' => 'PILIHAN1', 'kind' => 'user', 'user_id' => $this->admin->id]))->assertRedirect('/backend/referral-codes');

        $code = ReferralCode::sole();
        $this->assertSame(['video', null, $this->admin->id, 100], [$code->kind, $code->user_id, $code->created_by, $code->max_uses]);
        $this->assertNotSame('PILIHAN1', $code->code);

        $code->forceFill(['uses' => 5])->save();
        $this->put("/backend/referral-codes/{$code->id}", $this->form(['max_uses' => 4]))->assertSessionHasErrors('max_uses');
        $this->put("/backend/referral-codes/{$code->id}", $this->form(['max_uses' => 50]))->assertSessionHasNoErrors();
        $this->assertSame(50, $code->fresh()->max_uses);
        $log = ActivityLog::where('action', 'referral.code_updated')->sole();
        $this->assertSame([100, 50, $this->admin->id], [$log->properties['old']['max_uses'], $log->properties['new']['max_uses'], $log->user_id]);

        $this->post("/backend/referral-codes/{$code->id}/toggle")->assertRedirect();
        $this->assertNotNull($code->fresh()->disabled_at);
        $this->post("/backend/referral-codes/{$code->id}/toggle")->assertRedirect();
        $this->assertNull($code->fresh()->disabled_at);
        $this->assertSame(2, ActivityLog::where('action', 'referral.code_toggled')->count());
    }

    public function test_user_codes_cannot_be_edited_here(): void
    {
        $this->enrol($this->admin);
        $own = app(Referrals::class)->codeFor(User::factory()->create());
        $this->put("/backend/referral-codes/{$own->id}", $this->form())->assertNotFound();
        $this->assertSame([], $this->getJson('/backend/referral-codes/table')->json('data'));
    }

    public function test_only_super_admin_turns_the_feature_on(): void
    {
        $plain = User::where('email', 'koordinator@sketyuk.local')->firstOrFail();
        $this->enrol($plain);
        $this->post('/backend/referral-codes/switch', ['enabled' => true])->assertForbidden();
        $this->assertFalse(Referrals::enabled());

        $this->enrol($this->admin);
        $this->post('/backend/referral-codes/switch', ['enabled' => true])->assertRedirect();
        $this->assertTrue(Referrals::enabled());
        $this->assertTrue(ActivityLog::where('action', 'referral.switched')->exists());
    }

    public function test_deleting_an_account_closes_its_code_and_forgets_its_phones(): void
    {
        $user = User::factory()->create();
        $code = app(Referrals::class)->codeFor($user);
        UserDevice::create(['user_id' => $user->id, 'hash' => UserDevice::hash('device', 'hp-1')]);
        $this->assertTrue($code->fresh()->isOpen());

        $user->deleteAccount('app');
        $this->assertFalse($code->fresh()->isOpen());
        $this->assertSame(0, UserDevice::where('user_id', $user->id)->count());
    }

    public function test_numbers_per_code(): void
    {
        $code = ReferralCode::create(['code' => 'VDEA2345', 'kind' => 'video', 'name' => 'Video A', 'air_date' => now()->toDateString(), 'max_uses' => 10]);
        foreach ([[39000, 'approved'], [39000, 'refunded'], [0, 'approved']] as $i => [$paid, $status]) {
            $friend = User::factory()->create();
            Referral::create(['referral_code_id' => $code->id, 'friend_id' => $friend->id, 'device_hash' => "d{$i}", 'google_sub' => "s{$i}"]);
            Transaction::create(['user_id' => $friend->id, 'package_id' => Package::where('code', 'ruangin_pro_monthly')->value('id'), 'source' => 'google_play', 'status' => $status, 'amount_idr' => 39000, 'amount_paid_idr' => $paid, 'requested_at' => now(), 'approved_at' => now()]);
        }
        $row = $this->actingAs($this->admin)->getJson('/backend/referral-codes/table')->assertOk()->json('data.0');
        $this->assertSame([3, 1, 39000, 'active'], [$row['signups'], $row['buyers'], $row['revenue'], $row['state']]);
        $this->get('/backend/referral-codes')->assertInertia(fn (Assert $p) => $p->component('Admin/ReferralCode/Index')->where('enabled', false)->has('totals'));
    }
}
