<?php

namespace Tests\Feature;

use App\Mail\PackageExpiringSoonMail;
use App\Mail\PackageUpgradedMail;
use App\Mail\WelcomeRegisteredMail;
use App\Models\Package;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * POST /api/v1/auth/google. Signs real RS256 ID tokens with a throwaway key
 * and serves its public key as Google's JWKS, so the full verification runs.
 */
class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = 'web-client.apps.googleusercontent.com';

    private string $privateKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Mail::fake();
        config(['services.google.client_id' => self::CLIENT_ID]);

        [$key, $this->privateKey] = $this->newRsaKey();
        $rsa = openssl_pkey_get_details($key)['rsa'];
        $b64 = fn (string $bin) => rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');

        Http::fake([
            'www.googleapis.com/oauth2/v3/certs' => Http::response([
                'keys' => [[
                    'kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => 'test-kid',
                    'n' => $b64($rsa['n']), 'e' => $b64($rsa['e']),
                ]],
            ], 200, ['Cache-Control' => 'public, max-age=3600']),
        ]);
    }

    /**
     * Throwaway RSA key. Windows PHP builds (e.g. Laragon) need openssl.cnf
     * passed explicitly; it ships in extras/ssl next to php.exe.
     *
     * @return array{0: \OpenSSLAsymmetricKey, 1: string} key and its PEM
     */
    private function newRsaKey(): array
    {
        $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $cnf = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        if (! getenv('OPENSSL_CONF') && is_file($cnf)) {
            $options['config'] = $cnf;
        }

        $key = openssl_pkey_new($options);
        $this->assertNotFalse($key, 'openssl_pkey_new failed: '.openssl_error_string());
        openssl_pkey_export($key, $pem, null, $options);

        return [$key, $pem];
    }

    private function idToken(array $overrides = []): string
    {
        $claims = array_merge([
            'iss' => 'https://accounts.google.com',
            'aud' => self::CLIENT_ID,
            'sub' => '1122334455',
            'email' => 'Sari@Gmail.com',
            'email_verified' => true,
            'name' => 'Sari Google',
            'iat' => time(),
            'exp' => time() + 3600,
        ], $overrides);

        return JWT::encode($claims, $this->privateKey, 'RS256', 'test-kid');
    }

    public function test_first_google_login_registers_a_mobile_user_with_a_two_day_pro_trial(): void
    {
        $res = $this->postJson('/api/v1/auth/google', [
            'id_token' => $this->idToken(),
            'device_name' => 'Pixel 7',
            'device_id' => 'android-id-1',
        ]);

        $res->assertOk()
            ->assertJsonPath('is_new_user', true)
            ->assertJsonPath('trial_granted', true)
            ->assertJsonPath('user.email', 'sari@gmail.com')
            ->assertJsonPath('user.name', 'Sari Google')
            ->assertJsonPath('user.user_type', 'mobile')
            ->assertJsonPath('user.entitlement.package_code', 'pro_pass_2d')
            ->assertJsonPath('user.entitlement.is_pro', true)
            ->assertJsonPath('user.entitlement.is_lifetime', false)
            ->assertJsonStructure(['token', 'token_type', 'user' => ['id', 'entitlement' => ['expires_at']]]);

        $user = User::where('email', 'sari@gmail.com')->firstOrFail();
        $this->assertTrue($user->package_expires_at->between(now()->addDays(2)->subMinute(), now()->addDays(2)->addMinute()));
        $this->assertDatabaseHas('trial_claims', ['google_sub' => '1122334455', 'device_id' => 'android-id-1', 'user_id' => $user->id]);
        Mail::assertNotSent(PackageUpgradedMail::class);

        $user = User::where('email', 'sari@gmail.com')->firstOrFail();
        $this->assertSame('1122334455', $user->google_id);
        $this->assertNotNull($user->email_verified_at);
        Mail::assertSent(WelcomeRegisteredMail::class);

        $this->withToken($res->json('token'))
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'sari@gmail.com');
    }

    public function test_second_google_login_reuses_the_account(): void
    {
        $this->postJson('/api/v1/auth/google', ['id_token' => $this->idToken()])->assertOk();

        $this->postJson('/api/v1/auth/google', ['id_token' => $this->idToken(['email' => 'renamed@gmail.com'])])
            ->assertOk()
            ->assertJsonPath('is_new_user', false)
            ->assertJsonPath('trial_granted', false)
            ->assertJsonPath('user.email', 'sari@gmail.com');

        $this->assertSame(1, User::where('google_id', '1122334455')->count());
    }

    public function test_web_google_login_never_creates_an_account(): void
    {
        $this->postJson('/api/v1/auth/google/existing', ['id_token' => $this->idToken()])
            ->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'sari@gmail.com']);

        $this->postJson('/api/v1/auth/google', ['id_token' => $this->idToken()])->assertOk();

        $this->postJson('/api/v1/auth/google/existing', ['id_token' => $this->idToken()])
            ->assertOk()
            ->assertJsonPath('is_new_user', false)
            ->assertJsonStructure(['token']);
    }

    public function test_google_login_links_existing_email_account(): void
    {
        $this->postJson('/api/v1/auth/google', [
            'id_token' => $this->idToken(['email' => 'staff@sketyuk.local', 'sub' => '999']),
        ])
            ->assertOk()
            ->assertJsonPath('is_new_user', false)
            ->assertJsonPath('user.email', 'staff@sketyuk.local');

        $this->assertSame('999', User::where('email', 'staff@sketyuk.local')->value('google_id'));

        // The old password still works.
        $this->postJson('/api/v1/auth/login', [
            'email' => 'staff@sketyuk.local',
            'password' => 'password123',
        ])->assertOk();
    }

    /** Anyone can sign up with somebody else's email; the owner then arrives through Google. */
    public function test_google_login_locks_out_whoever_registered_an_unverified_email(): void
    {
        $intruder = $this->postJson('/api/v1/auth/register', [
            'name' => 'Penitip', 'email' => 'sari@gmail.com', 'password' => 'rahasia-penitip',
        ])->assertCreated()->json('token');
        $user = User::where('email', 'sari@gmail.com')->firstOrFail();
        $project = Project::create(['user_id' => $user->id, 'client_uuid' => (string) Str::uuid(), 'name' => 'Rumah Sari']);
        $user->assignPackageManually(Package::where('code', 'ruangin_pro_monthly')->firstOrFail(), amountPaidIdr: 0);
        DB::table('sessions')->insert([
            'id' => 'sesi-penitip', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time(),
        ]);

        $owner = $this->postJson('/api/v1/auth/google', ['id_token' => $this->idToken()])
            ->assertOk()->assertJsonPath('is_new_user', false)->json('token');

        $this->postJson('/api/v1/auth/login', ['email' => 'sari@gmail.com', 'password' => 'rahasia-penitip'])
            ->assertUnprocessable();
        $this->meStatus($intruder, 401);
        $this->meStatus($owner, 200);
        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-penitip']);

        // Same account: its project and package are untouched.
        $this->assertSame($user->id, $project->fresh()->user_id);
        $this->assertSame('ruangin_pro_monthly', $user->fresh()->package->code);

        // The next Google login signs nobody out.
        $this->postJson('/api/v1/auth/google', ['id_token' => $this->idToken()])->assertOk();
        $this->meStatus($owner, 200);
    }

    public function test_google_login_keeps_the_password_of_a_verified_email(): void
    {
        $token = $this->postJson('/api/v1/auth/register', [
            'name' => 'Sari', 'email' => 'sari@gmail.com', 'password' => 'rahasia-sari',
        ])->json('token');
        $user = User::where('email', 'sari@gmail.com')->firstOrFail();

        // A reset link sent to the address proves that its owner chose the password.
        $this->post('/reset-password', [
            'token' => Password::createToken($user), 'email' => 'sari@gmail.com',
            'password' => 'rahasia-baru', 'password_confirmation' => 'rahasia-baru',
        ])->assertSessionHasNoErrors();
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->meStatus($token, 401);

        $this->postJson('/api/v1/auth/google', ['id_token' => $this->idToken()])->assertOk();
        $this->postJson('/api/v1/auth/login', ['email' => 'sari@gmail.com', 'password' => 'rahasia-baru'])->assertOk();
    }

    public function test_locked_out_owner_sets_a_password_again_with_a_reset_link(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Sari', 'email' => 'sari@gmail.com', 'password' => 'rahasia-lama',
        ])->assertCreated();
        $this->postJson('/api/v1/auth/google', ['id_token' => $this->idToken()])->assertOk();

        $this->post('/reset-password', [
            'token' => Password::createToken(User::where('email', 'sari@gmail.com')->firstOrFail()),
            'email' => 'sari@gmail.com',
            'password' => 'rahasia-baru', 'password_confirmation' => 'rahasia-baru',
        ])->assertSessionHasNoErrors();

        $this->postJson('/api/v1/auth/login', ['email' => 'sari@gmail.com', 'password' => 'rahasia-baru'])->assertOk();
    }

    /** Panel accounts are made by an admin, never by self sign-up, so nobody can plant one. */
    public function test_google_login_keeps_the_password_of_a_panel_account(): void
    {
        $staff = User::where('email', 'staff@sketyuk.local')->firstOrFail();
        $staff->forceFill(['user_type' => 'admin', 'email_verified_at' => null])->saveQuietly();

        $this->postJson('/api/v1/auth/google', ['id_token' => $this->idToken(['email' => 'staff@sketyuk.local'])])->assertOk();
        $this->postJson('/api/v1/auth/login', ['email' => 'staff@sketyuk.local', 'password' => 'password123'])->assertOk();
    }

    private function meStatus(string $token, int $status): void
    {
        $this->app['auth']->forgetGuards(); // the guard remembers the user between requests
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertStatus($status);
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
    }
    public function test_refuses_tokens_that_fail_verification(): void
    {
        $bad = [
            'wrong audience' => $this->idToken(['aud' => 'someone-else.apps.googleusercontent.com']),
            'wrong issuer' => $this->idToken(['iss' => 'https://evil.example.com']),
            'expired' => $this->idToken(['iat' => time() - 7200, 'exp' => time() - 3600]),
            'email not verified' => $this->idToken(['email_verified' => false]),
            'garbage' => 'not-a-jwt',
        ];

        foreach ($bad as $case => $token) {
            $this->postJson('/api/v1/auth/google', ['id_token' => $token])
                ->assertStatus(401, "case: {$case}")
                ->assertJsonPath('message', 'Login Google tidak valid. Coba lagi.');
        }
        $this->assertDatabaseMissing('users', ['email' => 'sari@gmail.com']);
    }

    public function test_refuses_a_token_signed_by_another_key(): void
    {
        [, $otherPem] = $this->newRsaKey();
        $forged = JWT::encode([
            'iss' => 'https://accounts.google.com', 'aud' => self::CLIENT_ID, 'sub' => '1',
            'email' => 'x@gmail.com', 'email_verified' => true, 'exp' => time() + 3600,
        ], $otherPem, 'RS256', 'test-kid');

        $this->postJson('/api/v1/auth/google', ['id_token' => $forged])->assertStatus(401);
    }

    public function test_inactive_account_is_refused(): void
    {
        User::where('email', 'staff@sketyuk.local')->update(['is_active' => false]);

        $this->postJson('/api/v1/auth/google', [
            'id_token' => $this->idToken(['email' => 'staff@sketyuk.local']),
        ])->assertStatus(403);
    }

    public function test_google_login_respects_role_allow_mobile_login(): void
    {
        \App\Models\Role::where('slug', 'staff')->update(['allow_mobile_login' => false]);

        // New account: refused before anything is created.
        $this->postJson('/api/v1/auth/google', ['id_token' => $this->idToken()])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'sari@gmail.com']);

        // Existing panel account linked by email: refused too.
        $this->postJson('/api/v1/auth/google', [
            'id_token' => $this->idToken(['sub' => '999', 'email' => 'admin@sketyuk.local']),
        ])->assertForbidden();
    }

    public function test_google_account_is_deleted_with_a_matching_google_id_token(): void
    {
        $token = $this->postJson('/api/v1/auth/google', ['id_token' => $this->idToken()])->json('token');

        // A token for another Google user does not confirm.
        $this->withToken($token)->deleteJson('/api/v1/auth/account', ['id_token' => $this->idToken(['sub' => '999'])])
            ->assertUnprocessable();

        $this->withToken($token)->deleteJson('/api/v1/auth/account', ['id_token' => $this->idToken()])->assertOk();

        $user = User::withTrashed()->where('email', 'like', 'deleted+%sari@gmail.com')->sole();
        $this->assertTrue($user->trashed());
        $this->assertNull($user->google_id);

        // Same Google account can sign up again as a fresh user, but without a second trial.
        $this->assertDatabaseHas('trial_claims', ['google_sub' => '1122334455']);
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/google', ['id_token' => $this->idToken(), 'device_id' => 'another-phone'])
            ->assertOk()
            ->assertJsonPath('is_new_user', true)
            ->assertJsonPath('trial_granted', false)
            ->assertJsonPath('user.entitlement.package_code', 'free');
    }

    public function test_trial_is_given_once_per_device(): void
    {
        $this->postJson('/api/v1/auth/google', ['id_token' => $this->idToken(), 'device_id' => 'android-id-1'])
            ->assertJsonPath('trial_granted', true);

        // Another Google account on the same phone.
        $this->postJson('/api/v1/auth/google', [
            'id_token' => $this->idToken(['sub' => '777', 'email' => 'budi@gmail.com']),
            'device_id' => 'android-id-1',
        ])
            ->assertOk()
            ->assertJsonPath('is_new_user', true)
            ->assertJsonPath('trial_granted', false)
            ->assertJsonPath('user.entitlement.package_code', 'free');

        // Different phone, different account: gets it.
        $this->postJson('/api/v1/auth/google', [
            'id_token' => $this->idToken(['sub' => '888', 'email' => 'citra@gmail.com']),
            'device_id' => 'android-id-2',
        ])->assertJsonPath('trial_granted', true);
    }

    public function test_device_claim_survives_hard_deleting_the_account(): void
    {
        $this->postJson('/api/v1/auth/google', ['id_token' => $this->idToken(), 'device_id' => 'android-id-1'])->assertOk();
        User::where('email', 'sari@gmail.com')->firstOrFail()->forceDelete();

        $this->assertDatabaseHas('trial_claims', ['google_sub' => '1122334455', 'device_id' => 'android-id-1', 'user_id' => null]);
        $this->postJson('/api/v1/auth/google', ['id_token' => $this->idToken()])
            ->assertJsonPath('is_new_user', true)
            ->assertJsonPath('trial_granted', false);
    }

    public function test_existing_accounts_and_email_signups_without_device_get_no_trial(): void
    {
        // Linking an existing email account is not a new sign-up.
        $this->postJson('/api/v1/auth/google', [
            'id_token' => $this->idToken(['email' => 'staff@sketyuk.local', 'sub' => '999']),
            'device_id' => 'android-id-9',
        ])->assertJsonPath('is_new_user', false)->assertJsonPath('trial_granted', false);

        // Email sign-up without device_id: no way to limit throwaway accounts, so no trial.
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Email User', 'email' => 'email@example.test', 'password' => 'password123',
        ])->assertCreated()
            ->assertJsonPath('trial_granted', false)
            ->assertJsonPath('user.entitlement.package_code', 'free');

        $this->assertDatabaseCount('trial_claims', 0);
    }

    public function test_email_signup_with_device_gets_the_trial_once_per_device(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Email User', 'email' => 'email@example.test', 'password' => 'password123', 'device_id' => 'android-id-5',
        ])->assertCreated()
            ->assertJsonPath('trial_granted', true)
            ->assertJsonPath('user.entitlement.package_code', 'pro_pass_2d')
            ->assertJsonPath('user.entitlement.is_pro', true);

        $user = User::where('email', 'email@example.test')->firstOrFail();
        $this->assertEqualsWithDelta(now()->addDays(2)->timestamp, $user->package_expires_at->timestamp, 60);
        $this->assertDatabaseHas('trial_claims', ['google_sub' => null, 'device_id' => 'android-id-5', 'user_id' => $user->id]);
        $this->assertDatabaseHas('package_histories', ['user_id' => $user->id, 'payment_method' => 'trial_email', 'amount_paid_idr' => 0]);
        Mail::assertNotSent(PackageUpgradedMail::class);

        // Same phone, second email account: free.
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Akun Kedua', 'email' => 'kedua@example.test', 'password' => 'password123', 'device_id' => 'android-id-5',
        ])->assertCreated()->assertJsonPath('trial_granted', false)->assertJsonPath('user.entitlement.package_code', 'free');

        // Same phone, then Google: the device already used its trial.
        $this->postJson('/api/v1/auth/google', ['id_token' => $this->idToken(), 'device_id' => 'android-id-5'])
            ->assertJsonPath('is_new_user', true)->assertJsonPath('trial_granted', false);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Akun Ketiga', 'email' => 'ketiga@example.test', 'password' => 'password123', 'device_id' => str_repeat('a', 129),
        ])->assertStatus(422)->assertJsonValidationErrors('device_id');
    }

    public function test_device_used_for_a_google_trial_gives_no_email_trial(): void
    {
        $this->postJson('/api/v1/auth/google', ['id_token' => $this->idToken(), 'device_id' => 'android-id-6'])
            ->assertJsonPath('trial_granted', true);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Email User', 'email' => 'email@example.test', 'password' => 'password123', 'device_id' => 'android-id-6',
        ])->assertCreated()->assertJsonPath('trial_granted', false);

        // A different phone still gets one.
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Lain HP', 'email' => 'lain@example.test', 'password' => 'password123', 'device_id' => 'android-id-7',
        ])->assertCreated()->assertJsonPath('trial_granted', true);
    }

    public function test_trial_expires_to_free_without_a_reminder_email(): void
    {
        $this->postJson('/api/v1/auth/google', ['id_token' => $this->idToken()])->assertJsonPath('trial_granted', true);

        Artisan::call('packages:remind-expiring');
        Mail::assertNotSent(PackageExpiringSoonMail::class);

        $this->travel(2)->days();
        $this->travel(1)->minutes();
        Artisan::call('packages:expire-overdue');
        $this->assertSame('free', User::where('email', 'sari@gmail.com')->firstOrFail()->package->code);
    }

    public function test_device_id_is_validated(): void
    {
        $this->postJson('/api/v1/auth/google', ['id_token' => $this->idToken(), 'device_id' => str_repeat('a', 129)])
            ->assertStatus(422)->assertJsonValidationErrors('device_id');
    }

    public function test_refuses_everything_when_client_id_is_not_configured(): void
    {
        config(['services.google.client_id' => null]);

        $this->postJson('/api/v1/auth/google', ['id_token' => $this->idToken()])->assertStatus(401);
    }

    public function test_requires_id_token(): void
    {
        $this->postJson('/api/v1/auth/google', [])->assertStatus(422);
    }
}
