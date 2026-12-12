<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class RealtimeConfigController extends Controller
{
    public function show(): JsonResponse
    {
        $connection = config('broadcasting.connections.pusher');
        $enabled = config('broadcasting.default') === 'pusher'
            && class_exists(\Pusher\Pusher::class)
            && filled($connection['key'] ?? null)
            && filled($connection['secret'] ?? null)
            && filled($connection['app_id'] ?? null);

        return response()->json([
            'enabled' => $enabled,
            'key' => $enabled ? $connection['key'] : null,
            'cluster' => $connection['options']['cluster'] ?? 'mt1',
            'scheme' => $connection['options']['scheme'] ?? 'https',
            'company_id' => (int) (auth('api')->user()?->company_id ?? 0),
        ]);
    }
}
