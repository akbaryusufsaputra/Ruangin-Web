<?php

namespace App\Providers;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        require_once app_path('Helpers/collections.php');

        $this->app->singleton(\App\Services\GooglePlay\GooglePlayClient::class, fn () => \App\Services\GooglePlay\GooglePlayClient::fromConfig());
    }

    public function boot(): void
    {
        if (request()->header('X-Forwarded-Proto') === 'https') {
            URL::forceScheme('https');
        }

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
}
