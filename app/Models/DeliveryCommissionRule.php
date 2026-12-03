<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliveryCommissionRule extends Model
{
    protected $fillable = ['name', 'calculation_method', 'amount_per_delivery', 'amount_per_km', 'user_id', 'branch_id', 'delivery_type', 'effective_from', 'effective_to', 'active'];
    protected $casts = ['amount_per_delivery' => 'decimal:2', 'amount_per_km' => 'decimal:2', 'effective_from' => 'date', 'effective_to' => 'date', 'active' => 'boolean'];
}
