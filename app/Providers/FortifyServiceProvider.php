<?php

namespace App\Providers;

use App\Actions\Fortify\AuthenticateLoginAttempt;
use App\Actions\Fortify\ResetUserPassword;
use App\Mail\ResetPasswordMail;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\LogoutResponse;
use Laravel\Fortify\Contracts\PasswordResetResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /** Same text whether or not the email exists (or was throttled), so the form cannot be used to probe accounts. */
    public const RESET_LINK_MESSAGE = 'Kalau email itu terdaftar, link untuk mengganti password sudah kami kirim. Cek kotak masuk dan folder spam.';

    public function register(): void
    {
        Fortify::ignoreRoutes();

        $this->app->bind(PasswordResetResponse::class, function ($app, array $parameters) {
            return new class($parameters['status']) extends \Laravel\Fortify\Http\Responses\PasswordResetResponse
            {
                public function toResponse($request)
                {
                    if ($request->wantsJson()) {
                        return parent::toResponse($request);
                    }

                    // App users cannot use the admin login, so they get a page that sends them back to the app.
                    if (User::where('email', Str::lower((string) $request->email))->value('user_type') === 'mobile') {
                        return redirect()->route('password.changed');
                    }

                    return redirect()->route('login')
                        ->with('status', 'Password berhasil diganti. Silakan masuk.')
                        ->withInput($request->only('email'));
                }
            };
        });

        $linkRequested = fn () => new class implements FailedPasswordResetLinkRequestResponse, SuccessfulPasswordResetLinkRequestResponse
        {
            public function toResponse($request)
            {
                return $request->wantsJson()
                    ? new JsonResponse(['message' => FortifyServiceProvider::RESET_LINK_MESSAGE], 200)
                    : back()->with('status', FortifyServiceProvider::RESET_LINK_MESSAGE);
            }
        };
        $this->app->bind(SuccessfulPasswordResetLinkRequestResponse::class, $linkRequested);
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, $linkRequested);

        $this->app->bind(FailedPasswordResetResponse::class, fn () => new class implements FailedPasswordResetResponse
        {
            public function toResponse($request)
            {
                throw ValidationException::withMessages([
                    'email' => 'Link ganti password tidak valid atau sudah kedaluwarsa. Minta link baru dari halaman Lupa Password.',
                ]);
            }
        });
    }

    public function boot(): void
    {
        Fortify::authenticateUsing([new AuthenticateLoginAttempt, '__invoke']);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        ResetPassword::toMailUsing(fn (User $user, string $token) => (new ResetPasswordMail(
            $user,
            url(route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false)),
        ))->to($user->email));

        Fortify::loginView(fn () => Inertia::render('Admin/Auth/Login', [
            'status' => session('status', ''),
            'email' => old('email', ''),
        ]));

        Fortify::requestPasswordResetLinkView(fn () => Inertia::render('Admin/Auth/ForgotPassword', [
            'status' => session('status', ''),
        ]));

        Fortify::resetPasswordView(fn ($request) => Inertia::render('Admin/Auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->token,
        ]));

        $this->app->instance(LogoutResponse::class, new class implements LogoutResponse
        {
            public function toResponse($request)
            {
                return redirect()->route('login');
            }
        });

        $this->app->instance(LoginResponse::class, new class implements LoginResponse
        {
            public function toResponse($request)
            {
                if ($request->wantsJson()) {
                    return response()->json(['two_factor' => false]);
                }

                // A full page load, not an Inertia visit: the login page only carries the public
                // routes (config/ziggy.php), and the panel needs the rest.
                return Inertia::location(redirect_home_or_intended($request->user())->getTargetUrl());
            }
        });

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by($request->email.$request->ip()));
    }
}
