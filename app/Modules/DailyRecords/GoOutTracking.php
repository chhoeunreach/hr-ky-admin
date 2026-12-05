<?php

namespace App\Modules\DailyRecords;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Public, unguessable live-tracking page for a Go Out (branch route) trip.
 * The link is shared in Telegram, so it is protected by an HMAC of the route id
 * (independent of host/scheme, unlike Laravel signed URLs behind proxies).
 */
final class GoOutTracking
{
    public static function url(string $routeId): string
    {
        return \App\Support\PublicUrl::to(route('go-out.track.live', ['routeId' => $routeId, 'signature' => self::signature($routeId)], false));
    }

    public static function signature(string $routeId): string
    {
        return substr(hash_hmac('sha256', 'go-out-track:' . $routeId, (string) config('app.key')), 0, 32);
    }

    public function show(Request $request, string $routeId, string $signature)
    {
        abort_unless(hash_equals(self::signature($routeId), $signature), 404);

        $row = DB::table('daily_entries as e')
            ->join('users as u', 'u.id', '=', 'e.employee_id')
            ->where('e.kind', 'activity')
            ->whereNull('e.archived_at')
            ->where('e.details->fields->mission_type', 'branch_route')
            ->where('e.details->fields->route_id', $routeId)
            ->orderByDesc('e.id')
            ->first(['e.id', 'e.details', 'e.updated_at', 'u.name as employee']);
        abort_unless($row, 404);

        $data = self::payload($row);
        if ($request->wantsJson() || $request->query('format') === 'json') {
            return response()->json($data)->header('Cache-Control', 'private, no-store');
        }

        return response()->view('public.go-out-tracking', [
            'route' => $data,
            'pollUrl' => self::url($routeId) . '?format=json',
        ])->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    private static function payload(object $row): array
    {
        $fields = json_decode($row->details ?? '{}', true)['fields'] ?? [];
        $route = BranchRouteCalculator::enrich($fields);
        $status = strtolower((string) ($route['status'] ?? 'ongoing'));
        $points = array_map(fn ($p) => [
            'lat' => (float) $p['latitude'],
            'lng' => (float) $p['longitude'],
            'at' => $p['recorded_at'] ?? null,
        ], $route['track_points']);

        return [
            'employee' => $row->employee,
            'status' => $status,
            'is_active' => in_array($status, ['ongoing', 'in_progress', 'pending'], true),
            'origin' => $route['origin_branch'] ?? '',
            'targets' => array_values((array) ($route['target_branches'] ?? [])),
            'purpose' => strip_tags((string) ($route['purpose'] ?? '')),
            'departure_time' => $route['departure_time'] ?? null,
            'arrival_time' => $route['actual_arrival_time'] ?? $route['arrival_time'] ?? null,
            'duration' => $route['formatted_duration'] ?? $route['formatted_duration_kh'] ?? null,
            'distance' => $route['formatted_total_distance'] ?? null,
            'stops' => array_values(array_map(fn ($s) => [
                'title' => $s['title'],
                'type' => $s['action_type'],
                'time' => $s['time_label'],
                'lat' => $s['latitude'],
                'lng' => $s['longitude'],
            ], array_filter($route['stops'], fn ($s) => $s['latitude'] !== null && $s['longitude'] !== null))),
            'track' => $points,
            'last_point' => $points === [] ? null : end($points),
            'updated_at' => $row->updated_at,
        ];
    }
}
