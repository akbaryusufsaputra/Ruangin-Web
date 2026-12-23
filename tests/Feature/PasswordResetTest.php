<?php

namespace Tests\Feature;

use App\Mail\ResetPasswordMail;
use App\Models\User;
use App\Providers\FortifyServiceProvider;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** "Lupa password?" in the app opens /forgot-password (HANDOVER_BACKEND_SUPPORT.md no. 2). */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private User $mobile;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed(DatabaseSeeder::class);
        $this->mobile = User::factory()->create(['email' => 'hp@example.test', 'password' => 'lama12345', 'user_type' => 'mobile']);
    }

    public function test_link_request_shows_the_same_message_whether_or_not_the_email_exists(): void
    {
        $this->get('/forgot-password')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Auth/ForgotPassword')->missing('whatsappNumber'));

        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'HP@example.test'])
            ->assertRedirect('/forgot-password')->assertSessionHasNoErrors()
            ->assertSessionHas('status', FortifyServiceProvider::RESET_LINK_MESSAGE);

        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'tidak-ada@example.test'])
            ->assertRedirect('/forgot-password')->assertSessionHasNoErrors()
            ->assertSessionHas('status', FortifyServiceProvider::RESET_LINK_MESSAGE);

        // Second request for the same account is throttled by the broker; still the same answer.
        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'hp@example.test'])
            ->assertSessionHasNoErrors()->assertSessionHas('status', FortifyServiceProvider::RESET_LINK_MESSAGE);

        $this->postJson('/forgot-password', ['email' => 'tidak-ada-2@example.test'])
            ->assertOk()->assertJsonPath('message', FortifyServiceProvider::RESET_LINK_MESSAGE);

        Notification::assertSentToTimes($this->mobile, ResetPassword::class, 1);
    }

    public function test_reset_email_is_indonesian_branded_and_never_mentions_admin(): void
    {
        $this->post('/forgot-password', ['email' => 'hp@example.test']);

        Notification::assertSentTo($this->mobile, ResetPassword::class, function (ResetPassword $notification) {
            $mail = $notification->toMail($this->mobile);
            $this->assertInstanceOf(ResetPasswordMail::class, $mail);
            $this->assertTrue($mail->hasTo('hp@example.test'));
            $mail->assertHasSubject('Ganti password akun SketYuk!');
            $mail->assertSeeInHtml('Tim SketYuk!');
            $mail->assertSeeInHtml('/reset-password/'.$notification->token);
            $this->assertStringNotContainsStringIgnoringCase('admin', $mail->render());

            return true;
        });
    }

    public function test_mobile_user_lands_on_the_open_the_app_page_and_is_signed_out_everywhere(): void
    {
        $this->mobile->createToken('android');
        $token = Password::createToken($this->mobile);

        $this->get("/reset-password/{$token}?email=hp@example.test")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Auth/ResetPassword')->where('email', 'hp@example.test'));

        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'hp@example.test',
            'password' => 'baru12345',
            'password_confirmation' => 'baru12345',
        ])->assertRedirect(route('password.changed'));

        $this->assertTrue(Hash::check('baru12345', $this->mobile->fresh()->password));
        $this->assertSame(0, $this->mobile->tokens()->count());

        $this->get(route('password.changed'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Auth/PasswordChanged')->where('appName', 'SketYuk!'));
    }

    public function test_admin_still_goes_to_the_admin_login_after_reset(): void
    {
        $admin = User::where('email', 'admin@sketyuk.local')->firstOrFail();
        $token = Password::createToken($admin);

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $admin->email,
            'password' => 'baru12345',
            'password_confirmation' => 'baru12345',
        ])->assertRedirect(route('login'));
    }

    public function test_invalid_token_gets_an_indonesian_error(): void
    {
        $this->from('/reset-password/salah')->post('/reset-password', [
            'token' => 'salah',
            'email' => 'hp@example.test',
            'password' => 'baru12345',
            'password_confirmation' => 'baru12345',
        ])->assertSessionHasErrors(['email' => 'Link ganti password tidak valid atau sudah kedaluwarsa. Minta link baru dari halaman Lupa Password.']);

        $this->assertTrue(Hash::check('lama12345', $this->mobile->fresh()->password));
    }
}
