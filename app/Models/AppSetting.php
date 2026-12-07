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

    public const DEFAULT_SUPPORT_WHATSAPP = '6289638345157';

    public static function adminWhatsappNumber(): string
    {
        $raw = static::getValue('admin_whatsapp_number') ?? self::DEFAULT_SUPPORT_WHATSAPP;
        $digits = preg_replace('/\D+/', '', $raw) ?: self::DEFAULT_SUPPORT_WHATSAPP;

        if (str_starts_with($digits, '0')) {
            return '62' . substr($digits, 1);
        }

        return $digits;
    }

    /** Where users renew / upgrade now: the app's Play Store listing (opens the app if installed). */
    public static function playStoreUrl(): string
    {
        $package = config('services.google_play.package_name');

        return $package
            ? 'https://play.google.com/store/apps/details?id='.rawurlencode($package)
            : 'https://play.google.com/store/search?q=Sketyuk&c=apps';
    }
}
