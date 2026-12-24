<?php

namespace App\Services\Google;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** OAuth access token for a Google service account, from a self-signed JWT (RS256). No SDK needed. */
class ServiceAccountToken
{
    /** Cached until shortly before the token expires. $label names the service in error messages. */
    public static function get(string $keyPath, string $scope, string $label): string
    {
        $key = self::key($keyPath);
        if (empty($key['client_email']) || empty($key['private_key'])) {
            throw new RuntimeException("File service account {$label} tidak valid.");
        }

        return Cache::remember('google-token:'.md5($key['client_email'].'|'.$scope), 3300, function () use ($key, $scope, $label): string {
            $tokenUri = $key['token_uri'] ?? 'https://oauth2.googleapis.com/token';
            $now = time();
            $segments = [
                self::b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
                self::b64(json_encode([
                    'iss' => $key['client_email'],
                    'scope' => $scope,
                    'aud' => $tokenUri,
                    'iat' => $now,
                    'exp' => $now + 3600,
                ])),
            ];
            if (! openssl_sign(implode('.', $segments), $signature, $key['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException("Gagal menandatangani JWT service account {$label}.");
            }
            $segments[] = self::b64($signature);

            try {
                return Http::asForm()->timeout(15)->post($tokenUri, [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => implode('.', $segments),
                ])->throw()->json('access_token');
            } catch (RequestException $e) {
                throw new RuntimeException("Gagal mendapatkan access token {$label}: ".$e->getMessage(), previous: $e);
            }
        });
    }

    /** The key file's content, or an empty array when it cannot be read. */
    public static function key(?string $path): array
    {
        if (blank($path) || ! is_readable($path)) {
            return [];
        }

        return json_decode((string) file_get_contents($path), true) ?: [];
    }

    private static function b64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
