<?php

namespace Tests\Unit;

use App\Support\GpsTrack;
use Tests\TestCase;

class GpsTrackTest extends TestCase
{
    private function point(string $time, float $lat, float $lng, float $accuracy = 10): array
    {
        return ['recorded_at' => "2026-12-05T{$time}Z", 'latitude' => $lat, 'longitude' => $lng, 'accuracy_meters' => $accuracy];
    }

    public function test_it_keeps_real_movement_and_drops_jitter_bad_fixes_jumps_and_duplicates(): void
    {
        $track = GpsTrack::merge([], [
            $this->point('01:00:00', 11.5564, 104.9282),
            $this->point('01:00:10', 11.55641, 104.92821),       // ~1.5 m: standing still
            $this->point('01:00:20', 11.5600, 104.9282, 500),    // 500 m accuracy: bad fix
            $this->point('01:00:30', 11.5574, 104.9282),         // ~110 m: real movement
            $this->point('01:00:40', 12.5574, 104.9282),         // 111 km in 10 s: GPS jump
            $this->point('01:00:30', 11.5574, 104.9282),         // duplicate timestamp
            $this->point('01:03:00', 11.55741, 104.92821),       // still standing, but heartbeat after 150 s
        ]);

        $this->assertSame(['01:00:00', '01:00:30', '01:03:00'], array_map(
            fn ($p) => substr($p['recorded_at'], 11, 8), $track));
    }

    public function test_long_tracks_are_thinned_but_keep_the_start_and_the_latest_points(): void
    {
        $points = [];
        for ($i = 0; $i < 300; $i++) {
            $points[] = ['recorded_at' => date('c', 1_800_000_000 + $i * 30), 'latitude' => 11.5 + $i * 0.001, 'longitude' => 104.9];
        }

        $track = GpsTrack::merge([], $points, 100);

        $this->assertLessThanOrEqual(100, count($track));
        $this->assertSame(11.5, $track[0]['latitude']);
        $this->assertSame(end($points)['latitude'], end($track)['latitude']);
    }

    public function test_accept_only_returns_new_points_after_the_last_stored_one(): void
    {
        $last = $this->point('01:00:00', 11.5564, 104.9282);

        $accepted = GpsTrack::accept($last, [
            $this->point('00:59:00', 11.5000, 104.9000),  // older than stored
            $this->point('01:00:05', 11.55641, 104.9282), // jitter next to stored point
            $this->point('01:00:30', 11.5574, 104.9282),
        ]);

        $this->assertCount(1, $accepted);
        $this->assertSame(11.5574, $accepted[0]['latitude']);
    }
}
