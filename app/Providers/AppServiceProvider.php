<?php

namespace App\Providers;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\GooglePlay\GooglePlayClient;
use App\Services\Security\EntitlementSigner;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        require_once app_path('Helpers/collections.php');

        $this->app->singleton(GooglePlayClient::class, fn () => GooglePlayClient::fromConfig());
        $this->app->bind(EntitlementSigner::class, fn () => EntitlementSigner::fromConfig());
    }

    public function boot(): void
    {
        if (request()->header('X-Forwarded-Proto') === 'https') {
            URL::forceScheme('https');
        }

        $this->configureRateLimiting();

        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();

                if (Schema::hasTable('activity_logs')) {
                    ActivityLog::record(
                        action: 'auth.login_web',
                        description: "{$event->user->name} login ke Web Admin Panel.",
                        actor: $event->user,
                        subject: $event->user,
                    );
                }
            }
        });
    }

    /**
     * Pentest checklist:
     *   auth-strict  login, register, google, forgot-password, DELETE /auth/account: 5/min per IP and per email
     *   redeem       Google Play redeem: 10/min per user
     *   api          everything else: 60/min per user (or IP)
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('auth-strict', function (Request $request) {
            $limits = [Limit::perMinute(5)->by('ip:'.$request->ip())];
            $email = strtolower(trim((string) ($request->input('email') ?? $request->user()?->email ?? '')));
            if ($email !== '') {
                $limits[] = Limit::perMinute(5)->by('email:'.$email);
            }

            return $limits;
        });

        RateLimiter::for('redeem', fn (Request $request) => Limit::perMinute(10)->by('user:'.($request->user()?->id ?? $request->ip())));

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->id ? 'user:'.$request->user()->id : 'ip:'.$request->ip()));
    }
}
