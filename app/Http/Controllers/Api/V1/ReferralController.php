<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\UserDevice;
use App\Services\Referral\Referrals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReferralController extends Controller
{
    /** The "Ajak teman" card. The app opens it on the inviter's phone, which is how we know that phone. */
    public function show(Request $request, Referrals $referrals): JsonResponse
    {
        if (! Referrals::enabled()) {
            return response()->json(['enabled' => false]);
        }
        UserDevice::remember($request->user(), $request);

        return response()->json($referrals->summary($request->user()));
    }
}
