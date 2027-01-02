<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Hashed ids of the phones an account was used on. The ids themselves are not stored here. */
class UserDevice extends Model
{
    protected $fillable = ['user_id', 'hash'];

    public static function hash(string $type, string $id): string
    {
        return hash('sha256', $type.':'.strtolower(trim($id)));
    }

    /**
     * What this request says about the phone: the Android ID (sign-in body or X-Device-Id) and
     * the install id every app build already sends.
     *
     * @return array{device: ?string, install: ?string}
     */
    public static function fromRequest(Request $request): array
    {
        $device = $request->input('device_id') ?? $request->header('X-Device-Id');
        $install = $request->header('X-Install-Id');

        return [
            'device' => is_string($device) && filled($device) ? self::hash('device', $device) : null,
            'install' => is_string($install) && filled($install) ? self::hash('install', $install) : null,
        ];
    }

    public static function remember(User $user, Request $request): void
    {
        foreach (array_filter(self::fromRequest($request)) as $hash) {
            static::query()->insertOrIgnore(['user_id' => $user->id, 'hash' => $hash, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
