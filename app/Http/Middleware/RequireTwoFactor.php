<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Admin\TwoFactorController;
use Closure;
use Illuminate\Http\Request;

/** Panel actions worth money: needs two-step verification, entered in the last 30 minutes. */
class RequireTwoFactor
{
    public function handle(Request $request, Closure $next)
    {
        if (TwoFactorController::passed($request)) {
            return $next($request);
        }
        // A form that was sent too late is not repeated: back to the page it came from.
        $request->session()->put('two_factor_next', $request->isMethod('GET') ? $request->fullUrl() : route('admin.referral-codes.index'));

        return redirect()->route('admin.profile.two-factor')->with('alertState', 'error')->with('alertMessage', $request->user()->two_factor_confirmed_at
            ? 'Masukkan kode verifikasi 2 langkah dulu, lalu ulangi.'
            : 'Aktifkan verifikasi 2 langkah dulu untuk mengatur kode undangan.');
    }
}
