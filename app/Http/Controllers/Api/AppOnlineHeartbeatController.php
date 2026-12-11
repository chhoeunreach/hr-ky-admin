<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Passport\Token;

class AppOnlineHeartbeatController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user('api');
        $token = $user?->token();

        if (!$user || !$token instanceof Token || !$token->exists) {
            return response()->json(['message' => 'An active API token is required.'], 401);
        }

        $lastActivityAt = now();
        $token->forceFill(['last_activity_at' => $lastActivityAt])->save();

        return response()->json([
            'success' => true,
            'last_seen_at' => $lastActivityAt->toIso8601String(),
        ]);
    }
}
