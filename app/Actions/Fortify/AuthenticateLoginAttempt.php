<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\LoginRateLimiter;

class AuthenticateLoginAttempt
{
    /**
     * Panel sign-in: the account must hold a role whose type is in config('role.panel_types').
     * Mobile users (no panel role) are therefore refused here.
     */
    public function __invoke(Request $request): ?User
    {
        $user = User::query()
            ->where('email', $request->email)
            ->whereHas('roles', fn (Builder $q) => $q->whereIn('type', config('role.panel_types', [])))
            ->first();

        if ($user && Hash::check($request->password, $user->password)) {
            if (! $user->is_active) {
                app(LoginRateLimiter::class)->increment($request);

                throw ValidationException::withMessages(['email' => 'Akun Anda sedang dinonaktifkan oleh Admin.']);
            }

            return $user;
        }

        return null;
    }
}
