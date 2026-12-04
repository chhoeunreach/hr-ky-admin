<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Models\DeliveryLocationPoint;
use Illuminate\Support\Facades\Cache;

class DeliveryTrackingWebController extends Controller
{
    /**
     * Show live public delivery tracking page for customers
     *
     * @param string $token
     * @return \Illuminate\Contracts\View\View|\Illuminate\Contracts\View\Factory
     */
    public function show(string $token)
    {
        $delivery = Delivery::with(['user:id,name,phone,avatar', 'branch:id,name'])
            ->where('tracking_token', $token)
            ->first();

        if (!$delivery) {
            return view('errors.404', [
                'message' => 'តំណភ្ជាប់តាមដានការដឹកជញ្ជូនមិនត្រឹមត្រូវ ឬផុតកំណត់ហើយ (Delivery tracking link not found or expired)',
            ]);
        }

        // Get latest cached position if available
        $cached = $delivery->is_active ? Cache::get("delivery_loc_{$delivery->id}") : null;
        if ($cached) {
            $delivery->current_latitude = $cached['lat'] ?? $delivery->current_latitude;
            $delivery->current_longitude = $cached['lng'] ?? $delivery->current_longitude;
            $delivery->heading = $cached['heading'] ?? $delivery->heading;
            $delivery->speed = $cached['speed'] ?? $delivery->speed;
        }

        $locationHistory = DeliveryLocationPoint::where('delivery_id', $delivery->id)
            ->when(!$delivery->is_active, fn ($query) => $delivery->completed_at
                ? $query->where('recorded_at', '<', $delivery->completed_at)
                : $query->whereNull('recorded_at'))
            ->orderByDesc('recorded_at')
            ->limit(5000)
            ->get(['latitude', 'longitude', 'recorded_at'])
            ->reverse()
            ->values()
            ->map(fn ($point) => [
                'latitude' => $point->latitude,
                'longitude' => $point->longitude,
                'recorded_at' => $point->recorded_at?->toIso8601String(),
            ])
            ->values();

        if (!$delivery->is_active) {
            // Current coordinates can belong to the driver's internal return trip.
            $lastPoint = $locationHistory->last();
            $delivered = $delivery->status === Delivery::STATUS_DELIVERED;
            $delivery->current_latitude = $lastPoint['latitude'] ?? ($delivered ? $delivery->destination_latitude : null);
            $delivery->current_longitude = $lastPoint['longitude'] ?? ($delivered ? $delivery->destination_longitude : null);
        }

        return view('public.delivery-tracking', compact('delivery', 'locationHistory'));
    }
}
