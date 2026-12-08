<?php

namespace App\Http\Controllers\Api;

use App\Helpers\AppHelper;
use App\Http\Controllers\Controller;
use App\Services\Attendance\PresenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Work-hours presence reports from the mobile app (only while checked in). */
class PresenceApiController extends Controller
{
    public function __construct(private readonly PresenceService $presence)
    {
    }

    public function config(): JsonResponse
    {
        return AppHelper::sendSuccessResponse('Presence tracking config', $this->presence->configFor(Auth::user()));
    }

    public function ping(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ]);

        return AppHelper::sendSuccessResponse('Presence recorded', $this->presence->handlePing(
            Auth::user(),
            (float) $validated['latitude'],
            (float) $validated['longitude'],
            isset($validated['accuracy']) ? (float) $validated['accuracy'] : null,
        ));
    }
}
