<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliveryCommission extends Model
{
    protected $fillable = ['delivery_id', 'user_id', 'rule_id', 'rule_name', 'distance_km', 'amount_per_delivery', 'amount_per_km', 'amount', 'status', 'approved_by', 'approved_at', 'paid_at', 'payment_reference', 'adjustment_amount', 'adjustment_reason'];
    protected $casts = ['distance_km' => 'decimal:3', 'amount_per_delivery' => 'decimal:2', 'amount_per_km' => 'decimal:2', 'amount' => 'decimal:2', 'adjustment_amount' => 'decimal:2', 'approved_at' => 'datetime', 'paid_at' => 'datetime'];
    public function delivery() { return $this->belongsTo(Delivery::class); }
    public function user() { return $this->belongsTo(User::class); }
}
