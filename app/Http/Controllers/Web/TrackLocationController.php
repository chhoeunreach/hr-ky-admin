<?php

namespace App\Http\Controllers\Web;

use App\Events\LocationUpdated;
use App\Http\Controllers\Controller;
use App\Models\EmployeeLocation;
use App\Models\UserLocation;
use App\Services\Attendance\PresenceService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class TrackLocationController extends Controller
{
    public function index(Request $request, PresenceService $presence)
    {
        $config = $presence->configFor($request->user());
        abort_unless($config['tracking'], 403);
        return view('track-location', ['trackingEndsAt' => $config['tracking_window_ends_at']]);
    }

    public function update(Request $request, PresenceService $presence): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'user_id' => ['required', 'integer'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['required', 'numeric', 'min:0'],
            'battery_level' => ['nullable', 'integer', 'between:0,100'],
            'device_name' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => __('index.validation_failed'),
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        $validated = $validator->validated();
        $authUser = $request->user();

        if ((int) $validated['user_id'] !== (int) $authUser->id) {
            return response()->json([
                'success' => false,
                'message' => 'You can only update your own location.',
            ], 403);
        }
        abort_unless($presence->configFor($authUser)['tracking'], 403, __('employee_presence.required_work_window'));

        try {
            DB::beginTransaction();

            $location = null;

            if (Schema::hasTable('user_locations')) {
                $deviceKey = hash('sha256', (string) $authUser->uuid);
                $location = UserLocation::updateOrCreate(
                    ['user_id' => $authUser->id, 'device_key' => $deviceKey],
                    [
                        'device_type' => $authUser->device_type,
                        'latitude' => $validated['latitude'],
                        'longitude' => $validated['longitude'],
                        'accuracy' => $validated['accuracy'],
                        'battery_level' => $validated['battery_level'] ?? null,
                        'device_name' => $validated['device_name'] ?? null,
                    ]
                )->fresh(['user:id,name,email,phone,avatar,branch_id,department_id']);
            }

            EmployeeLocation::create([
                'employee_id' => $authUser->id,
                'latitude' => $validated['latitude'],
                'longitude' => $validated['longitude'],
            ]);

            if ($location) {
                event(new LocationUpdated($location));
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Location updated successfully.',
                'location' => [
                    'user_id' => $authUser->id,
                    'latitude' => $validated['latitude'],
                    'longitude' => $validated['longitude'],
                    'accuracy' => $validated['accuracy'],
                    'battery_level' => $validated['battery_level'] ?? null,
                    'device_name' => $validated['device_name'] ?? null,
                    'updated_at' => now()->toIso8601String(),
                ],
            ]);
        } catch (Exception $exception) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 500);
        }
    }
}
