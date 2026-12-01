<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

/**
 * Server-sent-events stream of active internal delivery routes.
 *
 * The viewer connection is held open for a bounded lifetime so a PHP-FPM
 * worker is never pinned indefinitely; the Flutter client reconnects
 * automatically. Concurrency is capped with a Redis counter (self-healing
 * via TTL) to protect the FPM pool.
 */
class DeliveryStreamController extends Controller
{
    /** Maximum concurrent SSE viewers across all workers. */
    private const MAX_STREAMS = 6;

    /** Server-held stream lifetime in seconds; client reconnects after this. */
    private const STREAM_SECONDS = 55;

    private const COUNTER_KEY = 'delivery_sse:active_streams';

    /** Must exceed STREAM_SECONDS so a crashed stream's slot self-releases. */
    private const COUNTER_TTL = 120;

    public function stream(Request $request)
    {
        $count = (int) Redis::incr(self::COUNTER_KEY);
        Redis::expire(self::COUNTER_KEY, self::COUNTER_TTL);
        if ($count > self::MAX_STREAMS) {
            Redis::decr(self::COUNTER_KEY);
            return response()->json([
                'status' => false,
                'message' => 'Too many live tracking viewers. Please retry shortly.',
                'status_code' => 429,
            ], 429);
        }

        $controller = app(DeliveryApiController::class);

        return response()->stream(function () use ($request, $controller) {
            // Keep running long enough to release the Redis slot cleanly when
            // the client disconnects mid-write.
            ignore_user_abort(true);
            while (ob_get_level() > 0) {
                ob_end_flush();
            }
            ini_set('zlib.output_compression', '0');

            $startedAt = time();
            $lastHash = null;
            try {
                while ((time() - $startedAt) < self::STREAM_SECONDS) {
                    $routes = $controller->activeInternalTrackingPayload($request);
                    $hash = md5((string) json_encode($routes));
                    if ($hash !== $lastHash) {
                        echo 'event: routes' . "\n";
                        echo 'data: ' . json_encode([
                            'routes' => $routes,
                            'server_time' => now()->toIso8601String(),
                        ], JSON_UNESCAPED_UNICODE) . "\n\n";
                        $lastHash = $hash;
                    } else {
                        // Keep the connection warm and let the client measure
                        // liveness while nothing changed.
                        echo ': ping' . "\n\n";
                    }
                    flush();
                    if (connection_aborted()) {
                        break;
                    }
                    sleep(1);
                    Redis::expire(self::COUNTER_KEY, self::COUNTER_TTL);
                }
            } finally {
                Redis::decr(self::COUNTER_KEY);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'X-Accel-Buffering' => 'no',
            'Connection' => 'keep-alive',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
