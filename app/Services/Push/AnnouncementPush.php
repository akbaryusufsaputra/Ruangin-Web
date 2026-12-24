<?php

namespace App\Services\Push;

use App\Models\ContentItem;
use App\Services\Google\ServiceAccountToken;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Sends an announcement as a phone notification through Firebase Cloud Messaging (HTTP v1).
 *
 * The app subscribes each phone to the topic of its language, so no device list is kept here.
 * The app's Dev build only listens to TEST_TOPIC.
 *
 * @see https://firebase.google.com/docs/reference/fcm/rest/v1/projects.messages
 */
class AnnouncementPush
{
    /** Topic per app language. Must match push_service.dart in the app. */
    private const TOPICS = ['id' => 'pengumuman_id', 'en' => 'pengumuman_en'];

    private const TEST_TOPIC = 'pengumuman_tes';

    /** Android notification channel created by the app; it carries the sound and the heads-up banner. */
    private const CHANNEL = 'pengumuman';

    /** A phone that was off this long no longer gets the notification. */
    private const TTL_SECONDS = 3 * 86_400;

    public function isConfigured(): bool
    {
        return filled($this->projectId());
    }

    /**
     * Sends $item once if it is live and still waiting. Returns whether it was sent by this call.
     *
     * The row is claimed first, so the save button and the scheduler never both notify everyone.
     * A failure is stored in push_error and is NOT retried by itself: after a timeout Google may
     * already have delivered it. Saving the announcement again tries once more.
     */
    public function sendIfDue(ContentItem $item): bool
    {
        $claimed = ContentItem::query()->live()->whereKey($item->getKey())
            ->where('content_type', 'announcement')
            ->where('push', true)->whereNull('push_sent_at')->whereNull('push_error')
            ->update(['push_sent_at' => now()]);
        if (! $claimed) {
            return false;
        }

        try {
            $this->send(
                $item->lang
                    ? ['topic' => self::TOPICS[$item->lang]]
                    : ['condition' => implode(' || ', array_map(fn ($t) => "'{$t}' in topics", self::TOPICS))],
                (string) $item->id, $item->title, (string) $item->body, $item->popup,
            );
        } catch (Throwable $e) {
            report($e);
            $item->forceFill(['push_sent_at' => null, 'push_error' => Str::limit($this->explain($e), 250)])->save();

            return false;
        }
        $item->refresh();

        return true;
    }

    /** Only phones with the app's Dev build get this one. */
    public function sendTest(string $title, string $body, bool $popup): void
    {
        $this->send(['topic' => self::TEST_TOPIC], 'tes-'.now()->getTimestampMs(), $title, $body, $popup);
    }

    /** What the admin should read when sending failed. */
    public function explain(Throwable $e): string
    {
        return match (true) {
            $e instanceof ConnectionException => 'Server Google tidak terjangkau. Coba lagi sebentar.',
            $e instanceof RequestException && in_array($e->response->status(), [401, 403], true) => 'Google menolak kunci server. Beri akun layanannya peran "Firebase Cloud Messaging API Admin".',
            $e instanceof RequestException => 'Google menolak pengiriman (kode '.$e->response->status().').',
            default => $e->getMessage(),
        };
    }

    private function send(array $target, string $id, string $title, string $body, bool $popup): void
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Firebase belum dipasang di server.');
        }
        // No automatic retry: a lost answer would notify everyone twice.
        Http::withToken(ServiceAccountToken::get(
            (string) config('services.fcm.service_account_json'),
            'https://www.googleapis.com/auth/firebase.messaging',
            'Firebase',
        ))->acceptJson()->timeout(15)
            ->post("https://fcm.googleapis.com/v1/projects/{$this->projectId()}/messages:send", [
                'message' => $target + [
                    // A message holds 4 KB at most; the app reads the full text from /config.
                    'notification' => array_filter(['title' => $title, 'body' => Str::limit($body, 500)]),
                    'data' => ['notice_id' => $id, 'popup' => $popup ? '1' : '0'],
                    'android' => [
                        'priority' => 'HIGH',
                        'ttl' => self::TTL_SECONDS.'s',
                        'notification' => ['channel_id' => self::CHANNEL, 'sound' => 'default'],
                    ],
                ],
            ])->throw();
    }

    private function projectId(): ?string
    {
        $key = ServiceAccountToken::key(config('services.fcm.service_account_json'));

        return $key ? (config('services.fcm.project_id') ?: ($key['project_id'] ?? null)) : null;
    }
}
