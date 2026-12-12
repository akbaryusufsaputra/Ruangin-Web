<?php

namespace App\Services;

use App\Models\AppSetting;
use Illuminate\Http\Request;

/**
 * Minimum app version ("wajib update").
 *
 * Versions are compared by build number (Android versionCode = CI run number),
 * never by version name. The app sends its build in the X-App-Build header and
 * reads the thresholds from GET /api/v1/config (`app.*`).
 *
 * - min_build:    below it the app must update; with sync_block on, the sync
 *                 endpoints refuse writes from it (HTTP 426).
 * - latest_build: below it the app only shows a dismissible update hint.
 *
 * Values come from the admin panel (app_settings), else from .env.
 * Requests without X-App-Build (apps from before this check) are never refused.
 */
class AppVersionPolicy
{
    public const HEADER_BUILD = 'X-App-Build';

    public const HEADER_PLATFORM = 'X-App-Platform';

    public const DEFAULT_MESSAGE = 'Versi aplikasi ini sudah terlalu lama. Update dulu supaya data proyekmu tidak hilang.';

    /** app_settings key => env-backed default. */
    public static function defaults(): array
    {
        return [
            'app_min_build' => (int) config('services.mobile_app.min_build', 0),
            'app_latest_build' => (int) config('services.mobile_app.latest_build', 0),
            'app_update_message' => self::DEFAULT_MESSAGE,
            'app_sync_block_enabled' => (bool) config('services.mobile_app.sync_block', false),
        ];
    }

    public function minBuild(): int
    {
        return max(0, (int) $this->setting('app_min_build'));
    }

    public function latestBuild(): int
    {
        return max($this->minBuild(), (int) $this->setting('app_latest_build'));
    }

    public function message(): string
    {
        return trim((string) $this->setting('app_update_message')) ?: self::DEFAULT_MESSAGE;
    }

    public function syncBlockEnabled(): bool
    {
        return filter_var($this->setting('app_sync_block_enabled'), FILTER_VALIDATE_BOOLEAN);
    }

    public function updateUrl(): string
    {
        return AppSetting::playStoreUrl();
    }

    /** The `app` block of GET /api/v1/config. */
    public function configPayload(): array
    {
        return [
            'min_build' => $this->minBuild(),
            'latest_build' => $this->latestBuild(),
            'update_url' => $this->updateUrl(),
            'message' => $this->message(),
        ];
    }

    /** Build number the app sent, or null when the header is missing or not a number (old app). */
    public static function buildFrom(Request $request): ?int
    {
        $raw = trim((string) $request->header(self::HEADER_BUILD, ''));

        return ctype_digit($raw) ? (int) $raw : null;
    }

    /** True when the app identified itself with a build below min_build. */
    public function isBelowMinimum(?int $build): bool
    {
        return $build !== null && $build < $this->minBuild();
    }

    private function setting(string $key): mixed
    {
        $default = self::defaults()[$key];
        $value = AppSetting::getValue($key);

        return $value === null || $value === '' ? $default : $value;
    }
}
