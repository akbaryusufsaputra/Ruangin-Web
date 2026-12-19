<?php

namespace Tests\Feature;

use App\Models\Package;
use App\Models\Role;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Security\EntitlementSigner;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Concerns\FakesGooglePlay;
use Tests\TestCase;

/**
 * Pentest hardening (SECURITY_BACKEND_HANDOVER.md): signed entitlement, purchase binding,
 * Sanctum token lifetime, rate limits, security headers.
 */
class SecurityHardeningTest extends TestCase
{
    use FakesGooglePlay, RefreshDatabase;

    private string $publicKey;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(DatabaseSeeder::class);

        $pair = sodium_crypto_sign_keypair();
        $this->publicKey = base64_encode(sodium_crypto_sign_publickey($pair));
        config(['security.entitlement.signing_key' => base64_encode(sodium_crypto_sign_secretkey($pair))]);

        $this->fakeGooglePlay();

        $this->user = User::factory()->create(['email' => 'pro@example.test', 'password' => 'password123', 'user_type' => 'mobile']);
        $this->user->roles()->attach(Role::where('slug', 'staff')->value('id'));
        $this->user->assignPackageManually(Package::where('code', 'ruangin_pro_lifetime')->firstOrFail(), sendMail: false);
    }

    // ---- 1. Signed entitlement ------------------------------------------------------------

    public function test_every_user_response_carries_a_valid_ed25519_entitlement_token(): void
    {
        $login = $this->postJson('/api/v1/auth/login', ['email' => 'pro@example.test', 'password' => 'password123'])->assertOk();

        $payload = EntitlementSigner::verify($login->json('user.entitlement_token'), $this->publicKey);
        $this->assertNotNull($payload, 'token must verify with the public key');
        $this->assertSame($this->user->id, $payload['sub']);
        $this->assertSame($login->json('user.entitlement'), $payload['ent']);
        $this->assertTrue($payload['ent']['is_pro']);
        $this->assertSame(37 * 86400, $payload['exp'] - $payload['iat']);

        $me = $this->withToken($login->json('token'))->getJson('/api/v1/auth/me')->assertOk();
        $this->assertNotNull(EntitlementSigner::verify($me->json('user.entitlement_token'), $this->publicKey));

        // A tampered payload (e.g. is_pro flipped) no longer verifies.
        [$v, $body, $sig] = explode('.', $me->json('user.entitlement_token'));
        $forged = json_decode(base64_decode(strtr($body, '-_', '+/')), true);
        $forged['ent']['is_pro'] = ! $forged['ent']['is_pro'];
        $this->assertNull(EntitlementSigner::verify($v.'.'.EntitlementSigner::b64(json_encode($forged)).'.'.$sig, $this->publicKey));
    }

    public function test_time_limited_package_token_expires_a_week_after_the_package(): void
    {
        $this->user->assignPackageManually(Package::where('code', 'ruangin_pro_monthly')->firstOrFail(), customExpiresAt: now()->addDays(3), sendMail: false);

        $res = $this->postJson('/api/v1/auth/login', ['email' => 'pro@example.test', 'password' => 'password123'])->assertOk();
        $payload = EntitlementSigner::verify($res->json('user.entitlement_token'), $this->publicKey);

        $this->assertEqualsWithDelta(now()->addDays(3 + 7)->timestamp, $payload['exp'], 5);
    }

    public function test_without_a_signing_key_no_token_is_sent(): void
    {
        config(['security.entitlement.signing_key' => null]);

        $this->postJson('/api/v1/auth/login', ['email' => 'pro@example.test', 'password' => 'password123'])
            ->assertOk()
            ->assertJsonPath('user.entitlement_token', null);
    }

    public function test_entitlement_check_command_confirms_the_app_key_and_user_tokens(): void
    {
        $free = User::factory()->create(['user_type' => 'mobile']);

        $this->artisan('security:entitlement-check', ['public_keys' => 'old-key,'.$this->publicKey, '--user' => [$this->user->id, $free->id]])
            ->expectsOutputToContain('Kunci server cocok dengan kunci di app')
            ->expectsOutputToContain('Semua cek lolos')
            ->assertSuccessful();

        $other = base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));
        $this->artisan('security:entitlement-check', ['public_keys' => $other, '--user' => [$this->user->id]])
            ->expectsOutputToContain('TIDAK ada di ENTITLEMENT_PUBLIC_KEYS')
            ->expectsOutputToContain('JANGAN rilis')
            ->assertFailed();
    }

    // ---- 2. Pentest checklist -----------------------------------------------------------

    public function test_redeem_refuses_a_new_purchase_not_bound_to_an_account(): void
    {
        $token = $this->login()->json('token');
        $this->playProduct('tok-unbound', ['orderId' => 'GPA.7777', 'obfuscatedExternalAccountId' => null]);

        $this->withToken($token)
            ->postJson('/api/v1/purchases/google-play', ['product_id' => 'ruangin_pro_lifetime', 'purchase_token' => 'tok-unbound'])
            ->assertForbidden();
        $this->assertFalse(Transaction::where('purchase_token', 'tok-unbound')->exists());
    }

    public function test_sanctum_tokens_expire_slide_and_die_on_password_change(): void
    {
        $token = $this->login()->json('token');
        $model = PersonalAccessToken::findToken($token);
        $this->assertEqualsWithDelta(now()->addDays(60)->timestamp, $model->expires_at->timestamp, 5);

        $this->travel(30)->days();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();
        $this->assertEqualsWithDelta(now()->addDays(60)->timestamp, $model->fresh()->expires_at->timestamp, 5);

        $this->user->update(['password' => 'new-password-456']);
        $this->assertSame(0, $this->user->tokens()->count());
    }

    public function test_expired_token_is_refused(): void
    {
        $token = $this->login()->json('token');
        $this->travel(61)->days();

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_login_is_limited_to_five_per_minute_per_email(): void
    {
        foreach (range(1, 5) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
                ->postJson('/api/v1/auth/login', ['email' => 'pro@example.test', 'password' => 'wrong'])
                ->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
            ->postJson('/api/v1/auth/login', ['email' => 'pro@example.test', 'password' => 'password123'])
            ->assertTooManyRequests();
    }

    public function test_security_headers_are_sent(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN');

        $this->get('https://localhost/api/v1/health')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    // ---- helpers ------------------------------------------------------------------------

    private function login()
    {
        return $this
            ->postJson('/api/v1/auth/login', ['email' => 'pro@example.test', 'password' => 'password123'])
            ->assertOk();
    }
}
