<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('department_groups')) {
            Schema::create('department_groups', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id')->index();
                $table->string('dept_name');
                $table->string('slug')->nullable();
                $table->string('address')->nullable();
                $table->string('phone')->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->index('company_id');
            });
        }

        if (!Schema::hasColumn('departments', 'department_group_id')) {
            Schema::table('departments', function (Blueprint $table) {
                $table->unsignedBigInteger('department_group_id')->nullable();
                $table->index('department_group_id', 'departments_group_id_idx');
                $table->foreign('department_group_id', 'departments_group_id_fk')
                    ->references('id')->on('department_groups')->nullOnDelete();
            });
        }

        $groupsByName = [];
        DB::table('departments')->orderBy('id')->chunkById(500, function ($departments) use (&$groupsByName) {
            foreach ($departments as $department) {
                $normalizedName = mb_strtolower(trim((string) $department->dept_name));
                $key = $department->company_id . ':' . $normalizedName;
                if (!isset($groupsByName[$key])) {
                    $group = DB::table('department_groups')
                        ->where('company_id', $department->company_id)
                        ->whereRaw('LOWER(TRIM(dept_name)) = ?', [$normalizedName])
                        ->first();
                    if (!$group) {
                        $groupId = DB::table('department_groups')->insertGetId([
                            'company_id' => $department->company_id,
                            'dept_name' => $department->dept_name,
                            'slug' => $department->slug ?: Str::slug($department->dept_name),
                            'address' => $department->address,
                            'phone' => $department->phone,
                            'is_active' => $department->is_active,
                            'created_by' => $department->created_by,
                            'updated_by' => $department->updated_by,
                            'created_at' => $department->created_at,
                            'updated_at' => $department->updated_at,
                        ]);
                    } else {
                        $groupId = $group->id;
                    }
                    $groupsByName[$key] = $groupId;
                }

                if ($department->department_group_id === null) {
                    DB::table('departments')->where('id', $department->id)->update([
                        'department_group_id' => $groupsByName[$key],
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('departments', 'department_group_id')) {
            Schema::table('departments', function (Blueprint $table) {
                $table->dropForeign('departments_group_id_fk');
                $table->dropIndex('departments_group_id_idx');
                $table->dropColumn('department_group_id');
            });
        }
        Schema::dropIfExists('department_groups');
    }
};
