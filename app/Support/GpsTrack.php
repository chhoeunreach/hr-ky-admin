<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Cleans GPS points sent by phones before they are stored or drawn:
 * de-duplicates, orders by time, drops inaccurate fixes, stationary jitter and
 * impossible jumps, and thins (never truncates) very long tracks.
 *
 * Point shape: ['latitude' => float, 'longitude' => float, 'recorded_at' => ISO-8601, 'accuracy_meters' => float]
 */
final class GpsTrack
{
    /** Tracking settings the mobile app should use (see config/tracking.php). */
    public static function clientConfig(string $profile): array
    {
        return (array) config("tracking.client.{$profile}", []);
    }

    /** Normalise raw points (any of recorded_at/timestamp, accuracy/accuracy_meters). */
    public static function normalize(array $points): array
    {
        $normalized = [];
        foreach ($points as $point) {
            if (!is_array($point) || !isset($point['latitude'], $point['longitude'])
                || !is_numeric($point['latitude']) || !is_numeric($point['longitude'])) {
                continue;
            }
            try {
                $time = CarbonImmutable::parse($point['recorded_at'] ?? $point['timestamp'] ?? 'now');
            } catch (\Throwable) {
                continue;
            }
            $normalized[] = [
                'recorded_at' => $time->toIso8601String(),
                'latitude' => (float) $point['latitude'],
                'longitude' => (float) $point['longitude'],
                'accuracy_meters' => (float) ($point['accuracy_meters'] ?? $point['accuracy'] ?? 0),
            ] + array_filter([
                'speed' => isset($point['speed']) && is_numeric($point['speed']) ? (float) $point['speed'] : null,
                'heading' => isset($point['heading']) && is_numeric($point['heading']) ? (float) $point['heading'] : null,
            ], fn ($value) => $value !== null);
        }

        return $normalized;
    }

    /**
     * Merge stored and incoming points into one clean, time-ordered track.
     * $maxPoints > 0 thins the oldest part of the track when it grows too long.
     */
    public static function merge(array $stored, array $incoming, int $maxPoints = 0): array
    {
        $byTime = [];
        foreach ([...self::normalize($stored), ...self::normalize($incoming)] as $point) {
            $byTime[CarbonImmutable::parse($point['recorded_at'])->getTimestamp()] ??= $point;
        }
        ksort($byTime);

        $track = self::filter(array_values($byTime));

        return $maxPoints > 0 ? self::thin($track, $maxPoints) : $track;
    }

    /** Points from $incoming worth storing after $last (the latest stored point, if any). */
    public static function accept(?array $last, array $incoming): array
    {
        $incoming = self::normalize($incoming);
        usort($incoming, fn ($a, $b) => CarbonImmutable::parse($a['recorded_at'])->getTimestamp()
            <=> CarbonImmutable::parse($b['recorded_at'])->getTimestamp());
        if ($last === null) {
            return self::filter($incoming);
        }

        $lastNormalized = self::normalize([$last])[0] ?? null;
        $lastTime = $lastNormalized ? CarbonImmutable::parse($lastNormalized['recorded_at'])->getTimestamp() : null;
        $newer = array_values(array_filter($incoming,
            fn ($p) => $lastTime === null || CarbonImmutable::parse($p['recorded_at'])->getTimestamp() > $lastTime));
        if ($lastNormalized === null) {
            return self::filter($newer);
        }

        // Filter with the last stored point as anchor, then drop the anchor again.
        return array_slice(self::filter([$lastNormalized, ...$newer]), 1);
    }

    public static function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $rad = M_PI / 180;
        $dLat = ($lat2 - $lat1) * $rad;
        $dLng = ($lng2 - $lng1) * $rad;
        $a = sin($dLat / 2) ** 2 + cos($lat1 * $rad) * cos($lat2 * $rad) * sin($dLng / 2) ** 2;

        return 6371000 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    private static function filter(array $points): array
    {
        $maxAccuracy = (float) config('tracking.filter.max_accuracy_m', 100);
        $minDistance = (float) config('tracking.filter.min_distance_m', 8);
        $heartbeat = (int) config('tracking.filter.stationary_heartbeat_s', 120);
        $maxSpeed = (float) config('tracking.filter.max_speed_kmh', 200) / 3.6; // m/s

        $kept = [];
        $last = null;
        $lastTime = null;
        foreach ($points as $point) {
            if ($maxAccuracy > 0 && $point['accuracy_meters'] > $maxAccuracy) {
                continue;
            }
            $time = CarbonImmutable::parse($point['recorded_at'])->getTimestamp();
            if ($last !== null) {
                $seconds = max(1, $time - $lastTime);
                $meters = self::distanceMeters($last['latitude'], $last['longitude'], $point['latitude'], $point['longitude']);
                if ($meters < $minDistance && $seconds < $heartbeat) {
                    continue; // standing still: GPS jitter
                }
                if ($maxSpeed > 0 && $meters / $seconds > $maxSpeed) {
                    continue; // impossible jump
                }
            }
            $kept[] = $point;
            $last = $point;
            $lastTime = $time;
        }

        return $kept;
    }

    /** Remove every second point from the older part until the track fits; first/last stay. */
    private static function thin(array $track, int $maxPoints): array
    {
        while (count($track) > $maxPoints && count($track) > 2) {
            $recentKeep = intdiv($maxPoints, 2);
            $older = array_slice($track, 0, count($track) - $recentKeep);
            $recent = array_slice($track, count($track) - $recentKeep);
            $thinned = [];
            foreach ($older as $i => $point) {
                if ($i === 0 || $i % 2 === 0) {
                    $thinned[] = $point;
                }
            }
            if (count($thinned) === count($older)) {
                break;
            }
            $track = [...$thinned, ...$recent];
        }

        return $track;
    }
}
