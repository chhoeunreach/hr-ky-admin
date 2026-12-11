<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (!DB::table('permissions')->where('permission_key', 'view_employee_presence_history')->exists()) {
            DB::table('permissions')->insert([
                'name' => 'View Employee Location History',
                'permission_key' => 'view_employee_presence_history',
                'permission_groups_id' => 5,
            ]);
        }
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')
            ->where('permission_key', 'view_employee_presence_history')
            ->value('id');

        if ($permissionId) {
            DB::table('permission_roles')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }
    }
};
