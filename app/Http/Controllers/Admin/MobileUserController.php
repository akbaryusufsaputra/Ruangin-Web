<?php

namespace App\Http\Controllers\Admin;

use App\Models\AnalyticsEvent;
use App\Models\Feedback;
use App\Models\Installation;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Mobile-app accounts (user_type = mobile): same screens as admin users, without panel roles. */
class MobileUserController extends UserController
{
    protected string $userType = 'mobile';

    protected string $prefix = 'mobile-users';

    protected string $title = 'User Mobile';

    protected bool $withRoles = false;

    /**
     * One page with everything about a user. Each section follows its own module's permission;
     * a section the admin may not open is sent as null, so its data never reaches the browser.
     */
    public function show(Request $request, User $user): Response
    {
        $this->guardType($user);
        $can = fn (string ...$perms) => $request->user()->hasAccess(...$perms);

        return Inertia::render('Admin/User/Show', [
            'breadcrumbs' => $this->breadcrumbs([$user->name => route('admin.mobile-users.show', $user)]),
            'user' => $user->load('package:id,code,name,is_pro')->loadCount('projects'),
            'packageHistories' => $user->packageHistories()
                ->with(['fromPackage:id,name', 'toPackage:id,name', 'admin:id,name'])->limit(50)->get(),
            'transactions' => $can('module.transactions.index')
                ? $user->transactions()->with('package:id,name')->limit(50)->get()
                    ->map->only(['id', 'code', 'external_order_id', 'store_product_id', 'source', 'status', 'amount_idr', 'amount_paid_idr', 'payment_method', 'requested_at', 'approved_at', 'expires_at', 'refunded_at', 'package'])
                : null,
            'installations' => $can('module.installations.index')
                ? Installation::where('user_id', $user->id)->latest('last_seen_at')->limit(50)
                    ->get(['id', 'platform', 'app_version', 'device_model', 'last_seen_at', 'created_at'])
                : null,
            'feedback' => $can('module.feedback.index')
                ? Feedback::where('user_id', $user->id)->latest()->limit(50)
                    ->get(['id', 'category', 'title', 'status', 'is_hidden', 'app_version', 'comments_count', 'created_at'])
                : null,
            // The error report page (module.app-errors.index) reads the same events.
            'appErrors' => $can('module.analytics-events.index', 'module.app-errors.index')
                ? AnalyticsEvent::where('user_id', $user->id)->where('event_name', 'app_error')
                    ->latest('event_time')->limit(20)->get(['id', 'app_version', 'properties_json', 'event_time'])
                : null,
            'feedbackCategories' => Feedback::CATEGORIES,
            'feedbackStatuses' => Feedback::STATUSES,
        ]);
    }
}
