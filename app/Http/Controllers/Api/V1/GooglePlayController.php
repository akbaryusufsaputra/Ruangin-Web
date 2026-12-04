<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\GooglePlay\GooglePlayClient;
use App\Services\GooglePlay\PlayPurchaseException;
use App\Services\GooglePlay\PlayPurchaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class GooglePlayController extends Controller
{
    public function __construct(
        private readonly PlayPurchaseService $purchases,
        private readonly GooglePlayClient $play,
    ) {}

    /**
     * The app calls this right after a successful BillingClient purchase, and again on
     * "restore purchases" (queryPurchasesAsync). Safe to repeat: one order = one transaction.
     */
    public function redeem(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'string', 'max:100'],
            'purchase_token' => ['required', 'string', 'max:512'],
        ]);

        if (! $this->play->isConfigured()) {
            return response()->json(['message' => 'Pembayaran Google Play belum dikonfigurasi di server.'], 503);
        }

        /** @var User $user */
        $user = $request->user();

        try {
            $trx = $this->purchases->redeem($user, $data['product_id'], $data['purchase_token']);
        } catch (PlayPurchaseException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status);
        }

        $pending = $trx->status === 'pending';

        return response()->json([
            'message' => $pending
                ? 'Pembayaran masih diproses Google Play. Paket aktif otomatis setelah pembayaran selesai.'
                : 'Pembelian berhasil. Paket sudah aktif.',
            'transaction' => $trx->load('package')->toApiArray(),
            'user' => AuthController::formatUserPayload($user->fresh(['package', 'roles'])),
        ], $pending ? 202 : 200);
    }

    /**
     * Real-time developer notifications: Play → Pub/Sub push → here.
     * Push URL: https://<host>/api/v1/google-play/rtdn?token=<GOOGLE_PLAY_RTDN_TOKEN>
     * Any 2xx acks the message; a 5xx makes Pub/Sub retry it.
     */
    public function notify(Request $request): Response|JsonResponse
    {
        $secret = (string) config('services.google_play.rtdn_token');
        if ($secret === '' || ! hash_equals($secret, (string) $request->query('token'))) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $payload = json_decode(base64_decode((string) $request->input('message.data')), true);
        if (! is_array($payload)) {
            return response()->noContent();
        }

        $packageName = config('services.google_play.package_name');
        if ($packageName && ($payload['packageName'] ?? $packageName) !== $packageName) {
            return response()->noContent();
        }

        $sub = $payload['subscriptionNotification'] ?? null;
        $oneTime = $payload['oneTimeProductNotification'] ?? null;
        $voided = $payload['voidedPurchaseNotification'] ?? null;

        if ($voided) {
            $this->purchases->refund((string) $voided['purchaseToken'], $voided['orderId'] ?? null);
        } elseif ($token = $sub['purchaseToken'] ?? $oneTime['purchaseToken'] ?? null) {
            $this->purchases->syncToken((string) $token);
        }

        Log::info('Google Play RTDN diproses.', ['type' => $sub['notificationType'] ?? $oneTime['notificationType'] ?? ($voided ? 'voided' : 'test')]);

        return response()->noContent();
    }
}
