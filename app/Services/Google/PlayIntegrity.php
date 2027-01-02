<?php

namespace App\Services\Google;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Reads the Play Integrity proof the app sends (spec: SketYuk! app repo,
 * docs/SECURITY_BACKEND_HANDOVER.md, part 2): a genuine app from Play on a genuine phone.
 *
 * security.integrity.mode: off (not read), log (read and logged, nothing refused), enforce.
 * Needs the Play Integrity API in the Google Cloud project and a service account with access.
 */
class PlayIntegrity
{
    private const SCOPE = 'https://www.googleapis.com/auth/playintegrity';

    private const MAX_AGE = 300;

    public function allows(Request $request, string $action): bool
    {
        $mode = config('security.integrity.mode', 'off');
        if (! in_array($mode, ['log', 'enforce'], true)) {
            return true;
        }
        $problem = $this->problem($request, $action);
        if ($problem !== null) {
            Log::info("Play Integrity tidak lolos ({$mode}).", ['action' => $action, 'problem' => $problem]);
        }

        return $mode === 'log' || $problem === null;
    }

    private function problem(Request $request, string $action): ?string
    {
        $token = (string) $request->header('X-Integrity-Token');
        $install = (string) $request->header('X-Install-Id');
        $ts = (string) $request->header('X-Integrity-Ts');
        if ($token === '' || $install === '') {
            return 'missing';
        }
        if ($request->header('X-Integrity-Action') !== $action || abs(now()->timestamp - (int) $ts) > self::MAX_AGE) {
            return 'stale';
        }

        try {
            $v = $this->decode($token);
        } catch (\Throwable $e) {
            return 'unreadable: '.class_basename($e);
        }

        return match (true) {
            ($v['requestDetails']['requestPackageName'] ?? null) !== config('services.google_play.package_name') => 'package',
            ! hash_equals(hash('sha256', "{$action}|{$install}|{$ts}"), (string) ($v['requestDetails']['requestHash'] ?? '')) => 'hash',
            ($v['appIntegrity']['appRecognitionVerdict'] ?? null) !== 'PLAY_RECOGNIZED' => 'app',
            ! in_array('MEETS_DEVICE_INTEGRITY', $v['deviceIntegrity']['deviceRecognitionVerdict'] ?? [], true) => 'device',
            // One proof, one use.
            ! Cache::add('integrity-used:'.hash('sha256', $token), 1, self::MAX_AGE * 2) => 'reused',
            default => null,
        };
    }

    protected function decode(string $token): array
    {
        $package = rawurlencode((string) config('services.google_play.package_name'));
        $access = ServiceAccountToken::get((string) config('security.integrity.service_account_json'), self::SCOPE, 'Play Integrity');

        return Http::withToken($access)->acceptJson()->timeout(8)
            ->post("https://playintegrity.googleapis.com/v1/{$package}:decodeIntegrityToken", ['integrity_token' => $token])
            ->throw()->json('tokenPayloadExternal') ?? [];
    }
}
