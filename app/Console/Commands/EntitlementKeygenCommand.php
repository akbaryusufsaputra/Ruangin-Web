<?php

namespace App\Console\Commands;

use App\Services\Security\EntitlementSigner;
use Illuminate\Console\Command;

/**
 * One-off Ed25519 key pair for user.entitlement_token.
 *
 *   php artisan security:entitlement-keygen          new pair (private -> .env, public -> app build)
 *   php artisan security:entitlement-keygen --show   public key of the configured ENTITLEMENT_SIGNING_KEY
 */
class EntitlementKeygenCommand extends Command
{
    protected $signature = 'security:entitlement-keygen {--show : Tampilkan kunci publik dari ENTITLEMENT_SIGNING_KEY yang sedang dipakai}';

    protected $description = 'Buat pasangan kunci Ed25519 untuk entitlement_token (status Pro bertanda tangan)';

    public function handle(): int
    {
        if (! function_exists('sodium_crypto_sign_keypair')) {
            $this->error('Ekstensi PHP sodium belum aktif. Aktifkan extension=sodium di php.ini.');

            return self::FAILURE;
        }

        if ($this->option('show')) {
            $public = EntitlementSigner::fromConfig()->publicKey();
            if ($public === null) {
                $this->error('ENTITLEMENT_SIGNING_KEY belum diatur atau tidak valid (harus base64 dari 64 byte).');

                return self::FAILURE;
            }
            $this->line('PUBLIC: '.$public);

            return self::SUCCESS;
        }

        $pair = sodium_crypto_sign_keypair();
        $this->line('ENTITLEMENT_SIGNING_KEY='.base64_encode(sodium_crypto_sign_secretkey($pair)));
        $this->line('PUBLIC: '.base64_encode(sodium_crypto_sign_publickey($pair)));
        $this->newLine();
        $this->warn('Simpan baris ENTITLEMENT_SIGNING_KEY hanya di .env server (jangan di repo/log/chat).');
        $this->info('Kirim kunci PUBLIC ke tim app untuk variabel GitHub ENTITLEMENT_PUBLIC_KEYS.');

        return self::SUCCESS;
    }
}
