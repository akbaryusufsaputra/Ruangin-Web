<?php

namespace App\Http\Middleware;

use App\Services\AppVersionPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Second brake for sync writes: when the admin has switched on the sync block,
 * an app that sends an X-App-Build below min_build gets 426 Upgrade Required
 * instead of overwriting newer data. Requests without the header pass.
 */
class EnsureAppBuildSupported
{
    public function __construct(private readonly AppVersionPolicy $policy) {}

    public function handle(Request $request, Closure $next): Response
    {
        $build = AppVersionPolicy::buildFrom($request);

        if ($this->policy->syncBlockEnabled() && $this->policy->isBelowMinimum($build)) {
            return response()->json([
                'message' => $this->policy->message(),
                'code' => 'app_update_required',
                'min_build' => $this->policy->minBuild(),
                'your_build' => $build,
                'update_url' => $this->policy->updateUrl(),
            ], 426);
        }

        return $next($request);
    }
}
