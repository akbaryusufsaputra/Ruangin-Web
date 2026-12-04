<?php

namespace App\Http\Middleware;

use App\Models\UpgradeRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'mainMenu' => fn () => prepare_main_menu(),
            /* Read by SiteLogo.vue; no logo_url, so it draws med-expo's initial tile + name. */
            'site' => fn () => [
                'name' => 'Ruangin Control Panel',
                'short_name' => 'Ruangin',
            ],
            'currentRoute' => Route::currentRouteName(),
            'homeRoute' => fn () => home_for($request->user()),
            'flash' => [
                'alertState' => fn () => $request->session()->get('alertState'),
                'alertMessage' => fn () => $request->session()->get('alertMessage'),
                'alertLinks' => fn () => $request->session()->get('alertLinks') ?? [],
                'toastMessage' => fn () => $request->session()->get('toastMessage'),
                'result' => fn () => $request->session()->get('result') ?? [],
            ],
            /* `role` is the ACTIVE role; every layout reads currentUser.role.permissions. */
            'currentUser' => function () use ($request) {
                $user = $request->user();

                return $user?->append('profile_photo_url')->setRelation('role', $user->activeRole());
            },
            'availableRoles' => fn () => $request->user()
                ? $request->user()->roles()->whereIn('type', config('role.panel_types'))
                    ->orderBy('roles.name')->get(['roles.id', 'roles.name', 'roles.type'])
                    ->map->only(['id', 'name', 'type'])->values()
                : [],
            /* Sidebar counters keyed by menu uniqid. */
            'menuBadges' => function () use ($request) {
                if (! $request->user()?->hasAccess('module.upgrade-requests.index')) {
                    return (object) [];
                }

                return ['menuUpgradeRequest' => UpgradeRequest::where('status', 'pending')->count()];
            },
        ]);
    }
}
