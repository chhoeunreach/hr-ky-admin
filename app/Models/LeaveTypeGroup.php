<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeaveTypeGroup extends Model
{
    protected $table = 'leave_type_groups';

    protected $fillable = [
        'company_id',
        'name',
        'slug',
        'leave_allocated',
        'early_exit',
        'gender',
        'is_active',
        'created_by',
        'updated_by',
    ];

    public function leaveTypes(): HasMany
    {
        return $this->hasMany(LeaveType::class, 'leave_type_group_id', 'id');
    }
}
