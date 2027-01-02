<?php

namespace App\Services\GooglePlay;

use App\Services\Google\ServiceAccountToken;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Minimal Google Play Developer API (androidpublisher v3) client.
 * Authenticates as a service account with a self-signed JWT (RS256) — no SDK needed.
 *
 * @see https://developers.google.com/android-publisher/api-ref/rest/v3/purchases.products
 * @see https://developers.google.com/android-publisher/api-ref/rest/v3/purchases.subscriptionsv2
 */
class GooglePlayClient
{
    private const BASE = 'https://androidpublisher.googleapis.com/androidpublisher/v3/applications';

    private const SCOPE = 'https://www.googleapis.com/auth/androidpublisher';

    public function __construct(
        private readonly ?string $packageName,
        private readonly ?string $serviceAccountPath,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            config('services.google_play.package_name'),
            config('services.google_play.service_account_json'),
        );
    }

    public function isConfigured(): bool
    {
        return filled($this->packageName) && filled($this->serviceAccountPath) && is_readable((string) $this->serviceAccountPath);
    }

    public function packageName(): string
    {
        return (string) $this->packageName;
    }

    /** One-time product (pass, lifetime, unlock). purchaseState: 0 purchased, 1 canceled, 2 pending. */
    public function getProductPurchase(string $productId, string $token): array
    {
        return $this->get("/purchases/products/{$productId}/tokens/{$token}");
    }

    /** Subscription (v2): subscriptionState, lineItems[].expiryTime, latestOrderId, … */
    public function getSubscription(string $token): array
    {
        return $this->get("/purchases/subscriptionsv2/tokens/{$token}");
    }

    /** One order: state (PROCESSED, REFUNDED, …) and total, the amount really paid. */
    public function getOrder(string $orderId): array
    {
        return $this->get('/orders/'.rawurlencode($orderId));
    }

    /** Refunds and chargebacks since $startMs (at most 30 days ago), subscriptions included. */
    public function voidedPurchases(int $startMs, ?string $pageToken = null): array
    {
        return $this->get('/purchases/voidedpurchases?'.http_build_query(array_filter(['startTime' => $startMs, 'type' => 1, 'token' => $pageToken])));
    }

    public function acknowledgeProduct(string $productId, string $token): void
    {
        $this->post("/purchases/products/{$productId}/tokens/{$token}:acknowledge");
    }

    /** Consumable products (passes) must be consumed so the user can buy them again. */
    public function consumeProduct(string $productId, string $token): void
    {
        $this->post("/purchases/products/{$productId}/tokens/{$token}:consume");
    }

    public function acknowledgeSubscription(string $subscriptionId, string $token): void
    {
        $this->post("/purchases/subscriptions/{$subscriptionId}/tokens/{$token}:acknowledge");
    }

    private function get(string $path): array
    {
        return $this->http()->get($this->url($path))->throw()->json() ?? [];
    }

    private function post(string $path): void
    {
        $this->http()->post($this->url($path), (object) [])->throw();
    }

    private function url(string $path): string
    {
        return self::BASE.'/'.rawurlencode($this->packageName()).$path;
    }

    private function http(): PendingRequest
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Google Play belum dikonfigurasi (GOOGLE_PLAY_PACKAGE_NAME / GOOGLE_PLAY_SERVICE_ACCOUNT_JSON).');
        }

        // Retry network hiccups and Google 5xx only; a 4xx is an answer, not a glitch.
        return Http::withToken(ServiceAccountToken::get((string) $this->serviceAccountPath, self::SCOPE, 'Google Play'))->acceptJson()->timeout(15)->retry(
            2,
            300,
            fn (\Throwable $e) => $e instanceof ConnectionException || ($e instanceof RequestException && $e->response->serverError()),
            throw: false,
        );
    }
}
