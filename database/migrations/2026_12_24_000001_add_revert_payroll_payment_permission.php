<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $group = DB::table('permissions')->where('permission_key', 'view_payroll_list')->value('permission_groups_id') ?: 30;
        DB::table('permissions')->updateOrInsert(
            ['permission_key' => 'revert_payroll_payment'],
            ['name' => 'Revert Payroll Payment', 'permission_groups_id' => $group]
        );
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->where('permission_key', 'revert_payroll_payment')->pluck('id');
        DB::table('permission_roles')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
