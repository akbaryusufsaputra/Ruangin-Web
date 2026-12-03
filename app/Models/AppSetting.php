<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppSetting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'key',
        'value',
    ];

    public static function getValue(string $key, ?string $default = null): ?string
    {
        return static::query()->where('key', $key)->value('value') ?? $default;
    }

    public static function setValue(string $key, ?string $value): void
    {
        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value]
        );
    }

    public static function adminWhatsappNumber(): string
    {
        $raw = static::getValue('admin_whatsapp_number', '6281200000001') ?? '6281200000001';
        $digits = preg_replace('/\D+/', '', $raw) ?: '6281200000001';

        if (str_starts_with($digits, '0')) {
            return '62' . substr($digits, 1);
        }

        return $digits;
    }

    public static function buildUpgradeWhatsappUrl(Package $package, ?User $user = null): string
    {
        $phone = static::adminWhatsappNumber();
        $template = static::getValue(
            'upgrade_wa_template',
            'Halo Admin Ruangin, saya {name} ({email}) ingin upgrade paket ke *{package}* ({price}). Mohon info pembayarannya, terima kasih.'
        );

        $message = strtr((string) $template, [
            '{name}' => $user?->name ?? 'Pengguna Ruangin',
            '{email}' => $user?->email ?? '-',
            '{package}' => $package->name,
            '{code}' => $package->code,
            '{price}' => $package->formattedPrice(),
        ]);

        return 'https://wa.me/' . $phone . '?text=' . rawurlencode($message);
    }
}
