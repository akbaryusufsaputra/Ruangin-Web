<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Services\GooglePlay\GooglePlayClient;
use Illuminate\Support\Facades\Http;

/**
 * Points the real GooglePlayClient at a throwaway service-account key and fakes
 * Google's HTTP endpoints, so tests run the actual verify / acknowledge code path.
 *
 * Register purchases with playProduct() / playSubscription() before calling the API.
 */
trait FakesGooglePlay
{
    protected array $playResponses = [];

    protected array $playCalls = [];

    protected function fakeGooglePlay(): void
    {
        $path = storage_path('framework/testing-play-sa.json');
        @mkdir(dirname($path), 0777, true);
        // Windows PHP builds have no default openssl.cnf; a minimal one is enough for key generation.
        $cnf = storage_path('framework/testing-openssl.cnf');
        file_put_contents($cnf, "[req]\ndistinguished_name = dn\n[dn]\n");
        $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => $cnf];
        $key = openssl_pkey_new($options);
        openssl_pkey_export($key, $pem, null, $options);
        file_put_contents($path, json_encode([
            'client_email' => 'ruangin-test@example.iam.gserviceaccount.com',
            'private_key' => $pem,
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ]));

        config([
            'services.google_play.package_name' => 'id.ruangin.test',
            'services.google_play.service_account_json' => $path,
            'services.google_play.rtdn_token' => 'rtdn-secret',
        ]);
        $this->app->forgetInstance(GooglePlayClient::class);

        Http::fake(function ($request) {
            $url = $request->url();
            $this->playCalls[] = $request->method().' '.$url;

            if (str_starts_with($url, 'https://oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'fake-token', 'expires_in' => 3600]);
            }
            if ($request->method() === 'POST') {
                return Http::response('', 204); // acknowledge / consume
            }
            foreach ($this->playResponses as $needle => $body) {
                if (str_contains($url, $needle)) {
                    return Http::response($body);
                }
            }

            return Http::response(['error' => ['code' => 404, 'message' => 'not found']], 404);
        });
    }

    protected function playProduct(string $token, array $data): void
    {
        $this->playResponses["/tokens/{$token}"] = $data + [
            'purchaseState' => 0,
            'acknowledgementState' => 0,
            'purchaseTimeMillis' => (string) (now()->getTimestampMs()),
            // The app binds every purchase to the buyer; pass null explicitly to test an unbound one.
            'obfuscatedExternalAccountId' => $this->defaultPlayAccountId(),
        ];
    }

    protected function playSubscription(string $token, string $productId, string $state, string $expiry, string $orderId, ?string $accountId = null): void
    {
        $this->playResponses["/subscriptionsv2/tokens/{$token}"] = array_filter([
            'subscriptionState' => $state,
            'latestOrderId' => $orderId,
            'startTime' => now()->subMinute()->toIso8601ZuluString(),
            'acknowledgementState' => 'ACKNOWLEDGEMENT_STATE_PENDING',
            'lineItems' => [['productId' => $productId, 'expiryTime' => $expiry]],
            'externalAccountIdentifiers' => ($accountId ??= $this->defaultPlayAccountId()) ? ['obfuscatedExternalAccountId' => $accountId] : null,
        ]);
    }

    /** Account id the app would bind a purchase to: the test's $this->user, when there is one. */
    protected function defaultPlayAccountId(): ?string
    {
        return isset($this->user) && $this->user instanceof User ? $this->user->playAccountId() : null;
    }

    protected function playCalled(string $needle): bool
    {
        return collect($this->playCalls)->contains(fn ($c) => str_contains($c, $needle));
    }

    protected function rtdn(array $notification): array
    {
        return ['message' => ['data' => base64_encode(json_encode(['packageName' => 'id.ruangin.test'] + $notification))]];
    }
}
