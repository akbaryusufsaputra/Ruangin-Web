<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\V1\AuthController;
use App\Models\User;
use App\Services\Security\EntitlementSigner;
use Illuminate\Console\Command;

/**
 * Pre-release check that the server signs entitlement tokens the app will accept:
 *
 *   php artisan security:entitlement-check "<ENTITLEMENT_PUBLIC_KEYS from GitHub>" --user=12 --user=34
 *
 * 1. the server's ENTITLEMENT_SIGNING_KEY matches one of the public keys in the app build;
 * 2. for each user, the token exactly as /auth/me builds it verifies, sub == user.id,
 *    ent == user.entitlement, and a tampered copy is rejected.
 */
class EntitlementCheckCommand extends Command
{
    protected $signature = 'security:entitlement-check
        {public_keys : Isi ENTITLEMENT_PUBLIC_KEYS di GitHub (boleh beberapa, dipisah koma)}
        {--user=* : ID user yang dicek (sebaiknya satu akun Pro dan satu akun Gratis)}
        {--print-token : Tampilkan token supaya bisa ditempel ke test app}';

    protected $description = 'Pastikan kunci server cocok dengan kunci di app dan token user lolos verifikasi';

    public function handle(EntitlementSigner $signer): int
    {
        $ok = true;
        $appKeys = array_values(array_filter(array_map('trim', explode(',', (string) $this->argument('public_keys')))));

        $serverKey = $signer->publicKey();
        if ($serverKey === null) {
            $this->error('GAGAL  ENTITLEMENT_SIGNING_KEY belum diatur/tidak valid, atau ekstensi sodium mati.');

            return self::FAILURE;
        }

        if (in_array($serverKey, $appKeys, true)) {
            $this->info('OK     Kunci server cocok dengan kunci di app.');
        } else {
            $this->error('GAGAL  Kunci server TIDAK ada di ENTITLEMENT_PUBLIC_KEYS. Semua user Pro akan tampak Gratis.');
            $this->line('       Kunci publik server: '.$serverKey);
            $ok = false;
        }

        foreach ((array) $this->option('user') as $id) {
            $user = User::with(['package', 'roles'])->find($id);
            if ($user === null) {
                $this->error("GAGAL  User {$id} tidak ditemukan.");
                $ok = false;

                continue;
            }

            $payload = AuthController::formatUserPayload($user);
            $token = (string) $payload['entitlement_token'];
            $label = "User {$user->id} (".($payload['entitlement']['is_pro'] ? 'Pro' : 'Gratis').", {$payload['entitlement']['package_code']})";

            $verified = null;
            foreach ($appKeys as $key) {
                $verified ??= EntitlementSigner::verify($token, $key);
            }

            [$version, $body, $signature] = array_pad(explode('.', $token), 3, '');
            $forged = json_decode((string) base64_decode(strtr($body, '-_', '+/')), true) ?: [];
            $forged['ent']['is_pro'] = ! ($forged['ent']['is_pro'] ?? false);
            $tampered = $version.'.'.EntitlementSigner::b64(json_encode($forged)).'.'.$signature;
            $tamperRejected = collect($appKeys)->every(fn ($key) => EntitlementSigner::verify($tampered, $key) === null);

            $checks = [
                'tanda tangan lolos dengan kunci app' => $verified !== null,
                'sub sama dengan user.id' => ($verified['sub'] ?? null) === $user->id,
                'ent sama dengan user.entitlement' => ($verified['ent'] ?? null) === $payload['entitlement'],
                'exp di masa depan' => ($verified['exp'] ?? 0) > time(),
                'token yang diubah ditolak' => $tamperRejected,
            ];

            foreach ($checks as $name => $passed) {
                $passed ? $this->info("OK     {$label}: {$name}") : $this->error("GAGAL  {$label}: {$name}");
                $ok = $ok && $passed;
            }

            if ($this->option('print-token')) {
                $this->line("       Token: {$token}");
            }
        }

        $this->newLine();
        $ok ? $this->info('Semua cek lolos. Aman untuk rilis app yang mewajibkan tanda tangan.')
            : $this->error('Ada cek yang gagal. JANGAN rilis app yang mewajibkan tanda tangan dulu.');

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
