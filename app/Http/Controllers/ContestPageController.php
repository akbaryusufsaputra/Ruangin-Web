<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Services\Contest\Contest;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Public contest page at /event. While hidden it opens only for an admin who may manage the contest. */
class ContestPageController extends Controller
{
    public function __invoke(Request $request): Response
    {
        abort_unless(Contest::isVisible() || $request->user()?->hasAccess('module.contest.index'), 404);

        return Inertia::render('Event/Index', [
            'event' => Contest::publicPayload(),
            'playStoreUrl' => AppSetting::playStoreUrl(),
            'contactEmail' => AppSetting::getValue('support_email') ?: null,
            'googleClientId' => trim(explode(',', (string) config('services.google.client_id'))[0]) ?: null,
        ]);
    }
}
