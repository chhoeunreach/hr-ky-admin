<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Prevents queued delivery actions from being applied twice on network retries. */
class IdempotentDeliveryAction
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('X-Offline-Request-Id');
        if (!$key) {
            return $next($request);
        }
        if (!preg_match('/^[A-Za-z0-9._:-]{8,100}$/', $key)) {
            return new JsonResponse([
                'status' => false,
                'message' => 'Invalid offline request id',
                'status_code' => 422,
            ], 422);
        }

        $userId = $request->user()?->id;
        if (!$userId) {
            return new JsonResponse(['message' => 'Unauthenticated'], 401);
        }

        $files = [];
        foreach ($request->allFiles() as $field => $file) {
            foreach (is_array($file) ? $file : [$file] as $item) {
                $files[$field][] = [
                    'name' => $item->getClientOriginalName(),
                    'size' => $item->getSize(),
                    'mime' => $item->getMimeType(),
                ];
            }
        }
        $fields = $request->except(array_keys($request->allFiles()));
        ksort($fields);
        ksort($files);
        $fingerprint = hash('sha256', json_encode([
            'method' => $request->method(),
            'path' => $request->path(),
            'fields' => $fields,
            'files' => $files,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        DB::beginTransaction();
        try {
            $existing = DB::table('delivery_action_requests')
                ->where('user_id', $userId)
                ->where('request_id', $key)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                DB::rollBack();
                if (!hash_equals($existing->fingerprint, $fingerprint)) {
                    return new JsonResponse([
                        'status' => false,
                        'message' => 'Offline request id was already used for a different action',
                        'status_code' => 409,
                    ], 409);
                }
                if ($existing->status === 'completed') {
                    return response($existing->response_body, $existing->response_code)
                        ->header('Content-Type', 'application/json');
                }
                return new JsonResponse([
                    'status' => false,
                    'message' => 'This offline action is still being processed',
                    'status_code' => 409,
                ], 409);
            }

            DB::table('delivery_action_requests')->insert([
                'user_id' => $userId,
                'request_id' => $key,
                'fingerprint' => $fingerprint,
                'status' => 'processing',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $response = $next($request);
            if ($response->getStatusCode() >= 400) {
                DB::rollBack();
                return $response;
            }

            DB::table('delivery_action_requests')
                ->where('user_id', $userId)
                ->where('request_id', $key)
                ->update([
                    'status' => 'completed',
                    'response_code' => $response->getStatusCode(),
                    'response_body' => $response->getContent(),
                    'updated_at' => now(),
                ]);
            DB::commit();
            return $response;
        } catch (QueryException $exception) {
            DB::rollBack();
            $existing = DB::table('delivery_action_requests')
                ->where('user_id', $userId)
                ->where('request_id', $key)
                ->first();
            if ($existing && $existing->status === 'completed'
                && hash_equals($existing->fingerprint, $fingerprint)) {
                return response($existing->response_body, $existing->response_code)
                    ->header('Content-Type', 'application/json');
            }
            if ($existing) {
                return new JsonResponse([
                    'status' => false,
                    'message' => 'This offline action is still being processed',
                    'status_code' => 409,
                ], 409);
            }
            throw $exception;
        } catch (\Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }
}
