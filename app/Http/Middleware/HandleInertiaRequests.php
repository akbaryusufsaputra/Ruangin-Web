<?php

namespace App\Http\Middleware;

use App\Models\Feedback;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            /* Admin sidebar; public pages (no signed-in user) get none, so they do not reveal the panel. */
            'mainMenu' => fn () => $request->user() ? prepare_main_menu() : [],
            /* Read by SiteLogo.vue; no logo_url, so it draws med-expo's initial tile + name. */
            'site' => fn () => [
                'name' => $request->user() ? 'Sketyuk Control Panel' : 'SketYuk!',
                'short_name' => 'Sketyuk',
            ],
            'currentRoute' => Route::currentRouteName(),
            'homeRoute' => fn () => $request->user() ? home_for($request->user()) : null,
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
                $user = $request->user();
                $badges = [];
                if ($user?->hasAccess('module.transactions.index')) {
                    $badges['menuTransaction'] = Transaction::where('status', 'pending')->count();
                }
                if ($user?->hasAccess('module.feedback.index')) {
                    $badges['menuTicket'] = Feedback::tickets()->where('status', 'new')->where('is_hidden', false)->count();
                    $badges['menuFeedback'] = Feedback::withoutTickets()->where('status', 'new')->where('is_hidden', false)->count();
                }

                return $badges ?: (object) [];
            },
        ]);
    }
}
