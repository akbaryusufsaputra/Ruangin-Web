<?php

namespace App\Providers;

use App\Actions\Fortify\AuthenticateLoginAttempt;
use App\Actions\Fortify\ResetUserPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\LogoutResponse;
use Laravel\Fortify\Contracts\PasswordResetResponse;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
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

                    return redirect()->route('login')
                        ->with('status', trans($this->status))
                        ->withInput($request->only('email'));
                }
            };
        });
    }

    public function boot(): void
    {
        Fortify::authenticateUsing([new AuthenticateLoginAttempt, '__invoke']);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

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
                return $request->wantsJson()
                    ? response()->json(['two_factor' => false])
                    : redirect_home_or_intended($request->user());
            }
        });

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by($request->email.$request->ip()));
    }
}
