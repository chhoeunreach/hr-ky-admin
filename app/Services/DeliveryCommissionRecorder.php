<?php

namespace App\Services;

use App\Models\Delivery;
use App\Models\DeliveryCommission;
use App\Models\DeliveryCommissionRule;
use Illuminate\Support\Facades\DB;

class DeliveryCommissionRecorder
{
    public function record(Delivery $delivery): void
    {
        if ($delivery->status !== Delivery::STATUS_DELIVERED || DeliveryCommission::where('delivery_id', $delivery->id)->exists()) return;
        $date = ($delivery->completed_at ?? now())->toDateString();
        $rule = DeliveryCommissionRule::where('active', true)->whereDate('effective_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $delivery->user_id))
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $delivery->branch_id))
            ->where(fn ($q) => $q->whereNull('delivery_type')->orWhere('delivery_type', $delivery->delivery_type))
            ->orderByRaw('(user_id IS NOT NULL) DESC, (branch_id IS NOT NULL) DESC, (delivery_type IS NOT NULL) DESC')->first();
        if (!$rule) return;
        $points = DB::table('delivery_location_points')->where('delivery_id', $delivery->id)->orderBy('recorded_at')->get(['latitude', 'longitude']);
        $km = 0.0;
        for ($i = 1; $i < $points->count(); $i++) {
            $a = $points[$i - 1]; $b = $points[$i];
            $lat = deg2rad((float) $b->latitude - (float) $a->latitude); $lng = deg2rad((float) $b->longitude - (float) $a->longitude);
            $h = sin($lat / 2) ** 2 + cos(deg2rad((float) $a->latitude)) * cos(deg2rad((float) $b->latitude)) * sin($lng / 2) ** 2;
            $km += 6371 * 2 * atan2(sqrt($h), sqrt(1 - $h));
        }
        $perDelivery = in_array($rule->calculation_method, ['per_delivery', 'both']) ? (float) $rule->amount_per_delivery : 0;
        $perKm = in_array($rule->calculation_method, ['per_km', 'both']) ? (float) $rule->amount_per_km : 0;
        DeliveryCommission::create(['delivery_id' => $delivery->id, 'user_id' => $delivery->user_id, 'rule_id' => $rule->id, 'rule_name' => $rule->name, 'distance_km' => round($km, 3), 'amount_per_delivery' => $perDelivery, 'amount_per_km' => $perKm, 'amount' => round($perDelivery + $km * $perKm, 2)]);
    }
}
