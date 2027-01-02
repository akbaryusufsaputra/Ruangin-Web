<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\RecoveryCode;

/**
 * Two-step verification with an authenticator app (Fortify's TOTP). It does not change the login:
 * only routes with the `two_factor` middleware ask for it.
 */
class TwoFactorController extends Controller
{
    private const VALID_MINUTES = 30;

    public function __construct(private readonly TwoFactorAuthenticationProvider $totp) {}

    public static function passed(Request $request): bool
    {
        $stamp = $request->session()->get('two_factor_passed');

        return $request->user()->two_factor_confirmed_at !== null
            && ($stamp['user'] ?? null) === $request->user()->id
            && ($stamp['at'] ?? 0) > now()->subMinutes(self::VALID_MINUTES)->timestamp;
    }

    public function show(Request $request): Response
    {
        $user = $request->user();
        $setup = $user->two_factor_secret !== null && $user->two_factor_confirmed_at === null;

        return Inertia::render('Admin/Profile/TwoFactor', [
            'breadcrumbs' => $this->crumbs(['Profil' => route('admin.profile.show'), 'Verifikasi 2 Langkah' => route('admin.profile.two-factor')]),
            'confirmed' => $user->two_factor_confirmed_at !== null,
            'passed' => self::passed($request),
            'setup' => $setup ? ['qr' => $user->twoFactorQrCodeSvg(), 'key' => $this->secret($user)] : null,
            'recoveryCodes' => $request->session()->get('recovery_codes', []),
        ]);
    }

    /** Starts the setup. The password is asked so a borrowed session cannot enrol its own phone. */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->two_factor_confirmed_at !== null, 403);
        $this->checkPassword($request);
        $user->forceFill(['two_factor_secret' => Fortify::currentEncrypter()->encrypt($this->totp->generateSecretKey(32)), 'two_factor_recovery_codes' => null])->save();

        return redirect()->route('admin.profile.two-factor');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->two_factor_confirmed_at !== null || $user->two_factor_secret === null, 403);
        $this->checkCode($request, recovery: false);

        $codes = Collection::times(8, fn () => RecoveryCode::generate())->all();
        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode($codes)),
        ])->save();
        ActivityLog::record('profile.two_factor_enabled', "{$user->name} mengaktifkan verifikasi 2 langkah.", $user, $user);
        $this->stamp($request);

        return redirect()->route('admin.profile.two-factor')->with('recovery_codes', $codes)
            ->with('alertState', 'success')->with('alertMessage', 'Verifikasi 2 langkah aktif. Simpan kode cadangannya.');
    }

    public function verify(Request $request): RedirectResponse
    {
        abort_if($request->user()->two_factor_confirmed_at === null, 403);
        $this->checkCode($request);
        $this->stamp($request);

        return redirect()->to($request->session()->pull('two_factor_next', route('admin.profile.two-factor')))
            ->with('alertState', 'success')->with('alertMessage', 'Verifikasi berhasil. Berlaku '.self::VALID_MINUTES.' menit.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->two_factor_confirmed_at === null, 403);
        $this->checkPassword($request);
        $this->checkCode($request);
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        $request->session()->forget('two_factor_passed');
        ActivityLog::record('profile.two_factor_disabled', "{$user->name} mematikan verifikasi 2 langkah.", $user, $user);

        return $this->done('admin.profile.two-factor', 'Verifikasi 2 langkah dimatikan.');
    }

    private function stamp(Request $request): void
    {
        $request->session()->put('two_factor_passed', ['user' => $request->user()->id, 'at' => now()->timestamp]);
    }

    private function checkPassword(Request $request): void
    {
        $request->validate(['password' => ['required', 'string']]);
        if (! Hash::check($request->input('password'), $request->user()->password)) {
            throw ValidationException::withMessages(['password' => 'Password tidak sesuai.']);
        }
    }

    private function checkCode(Request $request, bool $recovery = true): void
    {
        $request->validate(['code' => ['required', 'string', 'max:40']]);
        $code = trim($request->input('code'));
        $digits = preg_replace('/\s+/', '', $code);
        $ok = preg_match('/^\d{6}$/', $digits)
            ? $this->totp->verify($this->secret($request->user()), $digits)
            : $recovery && $this->useRecoveryCode($request->user(), $code);
        if (! $ok) {
            throw ValidationException::withMessages(['code' => 'Kode tidak cocok atau sudah dipakai. Coba kode terbaru di aplikasi autentikator.']);
        }
    }

    /** A recovery code works once. */
    private function useRecoveryCode(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code): bool {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $codes = $user->two_factor_recovery_codes ? json_decode(Fortify::currentEncrypter()->decrypt($user->two_factor_recovery_codes), true) : [];
            $left = array_values(array_filter($codes, fn (string $c) => ! hash_equals($c, $code)));
            if (count($left) === count($codes)) {
                return false;
            }
            $user->forceFill(['two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode($left))])->saveQuietly();

            return true;
        });
    }

    private function secret(User $user): string
    {
        return Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
    }
}
