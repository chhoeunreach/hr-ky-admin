<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FlashViewSlide extends Model
{
    public $timestamps = false;

    protected $fillable = ['position', 'media_url'];
    protected $hidden = ['id', 'flash_view_id'];
}
