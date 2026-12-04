<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DepartmentGroup extends Model
{
    protected $fillable = ['company_id', 'dept_name', 'slug', 'address', 'phone', 'is_active', 'created_by', 'updated_by'];

    public function assignments(): HasMany
    {
        return $this->hasMany(Department::class, 'department_group_id');
    }
}
