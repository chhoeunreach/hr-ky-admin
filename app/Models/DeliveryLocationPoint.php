<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliveryLocationPoint extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'delivery_id',
        'latitude',
        'longitude',
        'heading',
        'speed',
        'recorded_at',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'heading' => 'float',
        'speed' => 'float',
        'recorded_at' => 'datetime',
    ];
}
