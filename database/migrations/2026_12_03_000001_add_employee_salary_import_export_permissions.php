<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private array $permissions = [
        'import_basic_salary' => 'Import Basic Employee Salary',
        'export_basic_salary' => 'Export Basic Employee Salary',
        'import_salary_increase' => 'Import Employee Salary Increases',
        'export_salary_increase' => 'Export Employee Salary Increase History',
    ];

    public function up(): void
    {
        $groupId = DB::table('permissions')->where('permission_key', 'view_salary_list')->value('permission_groups_id') ?: 33;

        foreach ($this->permissions as $key => $name) {
            DB::table('permissions')->updateOrInsert(['permission_key' => $key], [
                'name' => $name,
                'permission_groups_id' => $groupId,
            ]);
        }
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('permission_key', array_keys($this->permissions))->pluck('id');
        if ($ids->isNotEmpty()) {
            DB::table('permission_roles')->whereIn('permission_id', $ids)->delete();
            DB::table('permissions')->whereIn('id', $ids)->delete();
        }
    }
};
