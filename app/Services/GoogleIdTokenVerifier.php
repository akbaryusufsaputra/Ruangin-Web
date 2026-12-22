<?php

namespace App\Services;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Verifies a Google Sign-In ID token (JWT) sent by the SketYuk! app.
 * Spec: SketYuk! app repo, docs/api/google_auth_api.md.
 */
class GoogleIdTokenVerifier
{
    private const CERTS_URL = 'https://www.googleapis.com/oauth2/v3/certs';

    private const CACHE_KEY = 'google_oauth_jwks';

    private const ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];

    /**
     * @return array{sub: string, email: string, name: ?string}|null
     *                                                               Verified claims, or null when the token must be refused.
     */
    public function verify(string $idToken): ?array
    {
        $audiences = $this->allowedAudiences();
        if ($audiences === []) {
            Log::error('GOOGLE_CLIENT_ID belum diatur: login Google ditolak.');

            return null;
        }

        $jwks = $this->jwks();
        if ($jwks === null) {
            return null;
        }

        try {
            JWT::$leeway = 60;
            $claims = (array) JWT::decode($idToken, JWK::parseKeySet($jwks, 'RS256'));
        } catch (\Throwable $e) {
            Log::info('Google ID token ditolak: '.$e->getMessage());

            return null;
        }

        $verified = $claims['email_verified'] ?? false;
        if (! in_array($claims['iss'] ?? null, self::ISSUERS, true)
            || ! in_array($claims['aud'] ?? null, $audiences, true)
            || ! ($verified === true || $verified === 'true')
            || empty($claims['sub'])
            || empty($claims['email'])) {
            return null;
        }

        return [
            'sub' => (string) $claims['sub'],
            'email' => strtolower(trim((string) $claims['email'])),
            'name' => isset($claims['name']) ? trim((string) $claims['name']) : null,
        ];
    }

    /** @return list<string> */
    private function allowedAudiences(): array
    {
        $raw = (string) config('services.google.client_id', '');

        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    /** Google's public keys, cached as long as Google's Cache-Control allows. */
    private function jwks(): ?array
    {
        $cached = Cache::get(self::CACHE_KEY);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $res = Http::timeout(10)->get(self::CERTS_URL);
        } catch (\Throwable $e) {
            Log::warning('Gagal mengambil kunci publik Google: '.$e->getMessage());

            return null;
        }
        if (! $res->successful() || ! is_array($res->json('keys'))) {
            Log::warning('Kunci publik Google tidak valid (HTTP '.$res->status().').');

            return null;
        }

        $ttl = 3600;
        if (preg_match('/max-age=(\d+)/', (string) $res->header('Cache-Control'), $m)) {
            $ttl = max(60, (int) $m[1]);
        }
        $jwks = $res->json();
        Cache::put(self::CACHE_KEY, $jwks, $ttl);

        return $jwks;
    }
}
