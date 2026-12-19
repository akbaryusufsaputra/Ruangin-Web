<?php

namespace App\Services\Security;

use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Signs user.entitlement with Ed25519 so the app can trust its Pro status offline
 * and a tampered phone database can no longer make an account Pro.
 *
 *   v1.<base64url(payload JSON)>.<base64url(64-byte signature)>
 *
 * The signed message is the ASCII of "v1.<base64url(payload JSON)>". Payload:
 * {sub, iat, exp, ent} where ent is exactly user.entitlement. Verified in the app by
 * sketyuk_app/lib/core/security/signed_entitlement.dart (RFC 8032, same as libsodium).
 */
class EntitlementSigner
{
    public const VERSION = 'v1';

    public function __construct(
        private readonly ?string $secretKeyB64,
        private readonly int $ttlDays = 37,
        private readonly int $graceDays = 7,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            config('security.entitlement.signing_key'),
            (int) config('security.entitlement.ttl_days', 37),
            (int) config('security.entitlement.grace_days', 7),
        );
    }

    public function isConfigured(): bool
    {
        return $this->secretKey() !== null;
    }

    /**
     * Token for this exact entitlement array, or null when no key is configured
     * (the app then treats the account as Free, so production must set the key).
     */
    public function sign(User $user, array $ent, ?int $now = null): ?string
    {
        $secret = $this->secretKey();
        if ($secret === null) {
            Log::error('ENTITLEMENT_SIGNING_KEY belum diatur atau tidak valid: entitlement_token tidak dikirim.');

            return null;
        }

        $now ??= time();
        $exp = $now + $this->ttlDays * 86400;
        if (! empty($ent['expires_at']) && empty($ent['is_lifetime'])) {
            $expiresAt = strtotime((string) $ent['expires_at']);
            if ($expiresAt !== false) {
                $exp = min($exp, $expiresAt + $this->graceDays * 86400);
            }
        }

        $head = self::VERSION.'.'.self::b64(json_encode([
            'sub' => $user->getKey(),
            'iat' => $now,
            'exp' => $exp,
            'ent' => $ent,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return $head.'.'.self::b64(sodium_crypto_sign_detached($head, $secret));
    }

    /** base64 public key (32 bytes) to hand to the app build (ENTITLEMENT_PUBLIC_KEYS). */
    public function publicKey(): ?string
    {
        $secret = $this->secretKey();

        return $secret === null ? null : base64_encode(sodium_crypto_sign_publickey_from_secretkey($secret));
    }

    /**
     * Checks a token against a base64 public key and returns its payload, or null.
     * Used by tests and by `php artisan security:entitlement-keygen --verify`.
     */
    public static function verify(string $token, string $publicKeyB64): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3 || $parts[0] !== self::VERSION) {
            return null;
        }
        $publicKey = base64_decode($publicKeyB64, true);
        $signature = self::unb64($parts[2]);
        if ($publicKey === false || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            || $signature === null || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return null;
        }
        if (! sodium_crypto_sign_verify_detached($signature, $parts[0].'.'.$parts[1], $publicKey)) {
            return null;
        }
        $payload = json_decode((string) self::unb64($parts[1]), true);

        return is_array($payload) ? $payload : null;
    }

    private function secretKey(): ?string
    {
        if (! function_exists('sodium_crypto_sign_detached')) {
            Log::error('Ekstensi PHP sodium belum aktif: entitlement_token tidak bisa ditandatangani.');

            return null;
        }
        $raw = base64_decode(trim((string) $this->secretKeyB64), true);

        return ($raw !== false && strlen($raw) === SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) ? $raw : null;
    }

    public static function b64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function unb64(string $data): ?string
    {
        $data = strtr($data, '-_', '+/');
        $raw = base64_decode(str_pad($data, (int) ceil(strlen($data) / 4) * 4, '='), true);

        return $raw === false ? null : $raw;
    }
}
