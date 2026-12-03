<?php

namespace App\Providers;

use App\Models\ActivityLog;
use App\Models\Package;
use App\Models\PricebookEntry;
use App\Models\Project;
use App\Models\UpgradeRequest;
use App\Models\User;
use App\Policies\ActivityLogPolicy;
use App\Policies\PackagePolicy;
use App\Policies\PermissionPolicy;
use App\Policies\PricebookEntryPolicy;
use App\Policies\ProjectPolicy;
use App\Policies\RolePolicy;
use App\Policies\UpgradeRequestPolicy;
use App\Policies\UserPolicy;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if (request()->header('X-Forwarded-Proto') === 'https') {
            URL::forceScheme('https');
        }

        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Permission::class, PermissionPolicy::class);
        Gate::policy(Package::class, PackagePolicy::class);
        Gate::policy(PricebookEntry::class, PricebookEntryPolicy::class);
        Gate::policy(Project::class, ProjectPolicy::class);
        Gate::policy(UpgradeRequest::class, UpgradeRequestPolicy::class);
        Gate::policy(ActivityLog::class, ActivityLogPolicy::class);

        Gate::before(function (User $user, string $ability) {
            if (in_array($ability, ['delete', 'update', 'create'], true)) {
                return null;
            }

            return $user->hasRole('super_admin') ? true : null;
        });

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
