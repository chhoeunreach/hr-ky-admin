<?php

namespace App\Http\Controllers\Api;

use App\Helpers\AppHelper;
use App\Http\Controllers\Controller;
use App\Services\Attendance\PresenceService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PresenceApiController extends Controller
{
    public function __construct(private readonly PresenceService $presence) {}

    public function config(): JsonResponse
    {
        return AppHelper::sendSuccessResponse('Presence tracking config', $this->presence->configFor(Auth::user()));
    }

    public function heartbeat(): JsonResponse
    {
        return AppHelper::sendSuccessResponse('Presence heartbeat', $this->presence->handleHeartbeat(Auth::user()));
    }

    public function ping(Request $request): JsonResponse
    {
        $data=$request->validate([
            'latitude'=>['required','numeric','between:-90,90'],
            'longitude'=>['required','numeric','between:-180,180'],
            'accuracy'=>['nullable','numeric','min:0','max:100000'],
            'captured_at' => ['nullable', 'date'],
            'client_record_id' => ['nullable', 'uuid'],
        ]);
        return AppHelper::sendSuccessResponse('Presence recorded',$this->presence->handlePing(
            Auth::user(),(float)$data['latitude'],(float)$data['longitude'],isset($data['accuracy'])?(float)$data['accuracy']:null,
            isset($data['captured_at']) ? Carbon::parse($data['captured_at'])->timezone(config('app.timezone')) : null,
            $data['client_record_id'] ?? null,
        ));
    }

    /** Accept a small, offline-buffered batch from a single employee device. */
    public function batch(Request $request): JsonResponse
    {
        $data = $request->validate([
            'records' => ['required', 'array', 'min:1', 'max:100'],
            'records.*.client_record_id' => ['required', 'uuid'],
            'records.*.attendance_id' => ['required', 'integer', 'min:1'],
            'records.*.latitude' => ['required', 'numeric', 'between:-90,90'],
            'records.*.longitude' => ['required', 'numeric', 'between:-180,180'],
            'records.*.accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'records.*.captured_at' => ['required', 'date'],
        ]);

        return AppHelper::sendSuccessResponse(
            'Presence location batch synchronized',
            $this->presence->handleBatch(Auth::user(), $data['records']),
        );
    }
}
