<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('permissions') || !Schema::hasTable('permission_groups')) {
            return;
        }

        $empGroupId = DB::table('permissions')
            ->where('permission_key', 'employee.profile.view')
            ->value('permission_groups_id') ?: 5;

        $settingGroupId = DB::table('permissions')
            ->where('permission_key', 'list_telegram_group')
            ->value('permission_groups_id') ?: 6;

        $webPermissions = [
            ['name' => 'Contract Renewal & Appointments View', 'permission_key' => 'contract_renewal.view', 'permission_groups_id' => $empGroupId],
            ['name' => 'Contract Renewal Meeting Schedule & Reschedule', 'permission_key' => 'contract_renewal.schedule', 'permission_groups_id' => $empGroupId],
            ['name' => 'Contract Renewal Complete & Cancel', 'permission_key' => 'contract_renewal.manage', 'permission_groups_id' => $empGroupId],
            ['name' => 'List Telegram Scheduled Reports', 'permission_key' => 'list_telegram_schedule', 'permission_groups_id' => $settingGroupId],
            ['name' => 'Create Telegram Scheduled Report', 'permission_key' => 'create_telegram_schedule', 'permission_groups_id' => $settingGroupId],
            ['name' => 'Edit Telegram Scheduled Report', 'permission_key' => 'edit_telegram_schedule', 'permission_groups_id' => $settingGroupId],
            ['name' => 'Delete Telegram Scheduled Report', 'permission_key' => 'delete_telegram_schedule', 'permission_groups_id' => $settingGroupId],
            ['name' => 'Send Now Telegram Scheduled Report', 'permission_key' => 'send_telegram_schedule', 'permission_groups_id' => $settingGroupId],
        ];

        foreach ($webPermissions as $perm) {
            DB::table('permissions')->updateOrInsert(
                ['permission_key' => $perm['permission_key']],
                $perm
            );
        }

        // Provision Mobile Profile contract permissions
        $apiTypeId = Schema::hasTable('permission_group_types')
            ? (DB::table('permission_group_types')->where('slug', 'api')->value('id')
                ?: DB::table('permission_group_types')->insertGetId(['name' => 'API', 'slug' => 'api']))
            : null;

        $mobileProfileGroupId = DB::table('permission_groups')->where('name', 'Mobile Profile')->value('id');
        if (!$mobileProfileGroupId && $apiTypeId !== null) {
            $mobileProfileGroupId = DB::table('permission_groups')->insertGetId([
                'name' => 'Mobile Profile',
                'group_type_id' => $apiTypeId,
            ]);
        }

        if ($mobileProfileGroupId) {
            $mobilePermissions = [
                ['name' => 'Mobile Profile: Employee Contract Show', 'permission_key' => 'mobile.function.EmployeeContract.show', 'permission_groups_id' => $mobileProfileGroupId],
                ['name' => 'Mobile Profile: Employee Contract Acknowledge', 'permission_key' => 'mobile.function.EmployeeContract.acknowledge', 'permission_groups_id' => $mobileProfileGroupId],
                ['name' => 'Mobile Profile: Employee Contract Request Reschedule', 'permission_key' => 'mobile.function.EmployeeContract.requestReschedule', 'permission_groups_id' => $mobileProfileGroupId],
            ];
            foreach ($mobilePermissions as $perm) {
                DB::table('permissions')->updateOrInsert(
                    ['permission_key' => $perm['permission_key']],
                    $perm
                );
            }
        }

        // Inherit role grants from matching base permissions without altering unrelated roles
        if (Schema::hasTable('permission_roles')) {
            $inheritMap = [
                'contract_renewal.view' => ['employee.profile.view'],
                'contract_renewal.schedule' => ['employee.document.manage'],
                'contract_renewal.manage' => ['employee.document.manage'],
                'list_telegram_schedule' => ['list_telegram_group'],
                'create_telegram_schedule' => ['create_telegram_group'],
                'edit_telegram_schedule' => ['edit_telegram_group'],
                'delete_telegram_schedule' => ['delete_telegram_group'],
                'send_telegram_schedule' => ['test_telegram_group'],
                'mobile.function.EmployeeContract.show' => ['mobile.menu.profile', 'view_profile'],
                'mobile.function.EmployeeContract.acknowledge' => ['mobile.menu.profile', 'view_profile'],
                'mobile.function.EmployeeContract.requestReschedule' => ['mobile.menu.profile', 'view_profile'],
            ];

            foreach ($inheritMap as $newKey => $sourceKeys) {
                $newId = DB::table('permissions')->where('permission_key', $newKey)->value('id');
                if (!$newId) {
                    continue;
                }

                $sourceIds = DB::table('permissions')->whereIn('permission_key', $sourceKeys)->pluck('id')->all();
                if (empty($sourceIds)) {
                    continue;
                }

                $roleIds = DB::table('permission_roles')
                    ->whereIn('permission_id', $sourceIds)
                    ->pluck('role_id')
                    ->unique();

                foreach ($roleIds as $roleId) {
                    $exists = DB::table('permission_roles')
                        ->where('permission_id', $newId)
                        ->where('role_id', $roleId)
                        ->exists();
                    if (!$exists) {
                        DB::table('permission_roles')->insert([
                            'permission_id' => $newId,
                            'role_id' => $roleId,
                        ]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        $keys = [
            'contract_renewal.view',
            'contract_renewal.schedule',
            'contract_renewal.manage',
            'list_telegram_schedule',
            'create_telegram_schedule',
            'edit_telegram_schedule',
            'delete_telegram_schedule',
            'send_telegram_schedule',
            'mobile.function.EmployeeContract.show',
            'mobile.function.EmployeeContract.acknowledge',
            'mobile.function.EmployeeContract.requestReschedule',
        ];

        $ids = DB::table('permissions')->whereIn('permission_key', $keys)->pluck('id');
        if ($ids->isNotEmpty()) {
            if (Schema::hasTable('permission_roles')) {
                DB::table('permission_roles')->whereIn('permission_id', $ids)->delete();
            }
            DB::table('permissions')->whereIn('id', $ids)->delete();
        }
    }
};
