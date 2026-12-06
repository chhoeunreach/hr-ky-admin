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
        if (! Schema::hasTable('leave_type_groups')) {
            Schema::create('leave_type_groups', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id')->index();
                $table->string('name');
                $table->string('slug')->nullable();
                $table->integer('leave_allocated')->nullable();
                $table->boolean('early_exit')->default(false);
                $table->string('gender', 30)->default('all');
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('leave_types', 'leave_type_group_id')) {
            Schema::table('leave_types', function (Blueprint $table) {
                $table->unsignedBigInteger('leave_type_group_id')->nullable()->after('company_id');
                $table->index('leave_type_group_id', 'leave_types_group_id_idx');
                $table->foreign('leave_type_group_id', 'leave_types_group_id_fk')
                    ->references('id')->on('leave_type_groups')->nullOnDelete();
            });
        }

        // Backfill existing leave_types into groups by (company_id, lowercase trimmed name)
        $groupsByName = [];
        DB::table('leave_types')->orderBy('id')->chunkById(500, function ($rows) use (&$groupsByName) {
            foreach ($rows as $lt) {
                $normalizedName = mb_strtolower(trim((string) $lt->name));
                $companyId = $lt->company_id ?? 1;
                $key = $companyId . ':' . $normalizedName;

                if (! isset($groupsByName[$key])) {
                    $existing = DB::table('leave_type_groups')
                        ->where('company_id', $companyId)
                        ->whereRaw('LOWER(TRIM(name)) = ?', [$normalizedName])
                        ->first();

                    if ($existing) {
                        $groupId = $existing->id;
                    } else {
                        $groupId = DB::table('leave_type_groups')->insertGetId([
                            'company_id' => $companyId,
                            'name' => trim((string) $lt->name),
                            'slug' => $lt->slug ?: Str::slug((string) $lt->name),
                            'leave_allocated' => $lt->leave_allocated,
                            'early_exit' => (bool) ($lt->early_exit ?? false),
                            'gender' => $lt->gender ?: 'all',
                            'is_active' => (bool) ($lt->is_active ?? true),
                            'created_by' => $lt->created_by,
                            'updated_by' => $lt->updated_by,
                            'created_at' => $lt->created_at ?? now(),
                            'updated_at' => $lt->updated_at ?? now(),
                        ]);
                    }
                    $groupsByName[$key] = $groupId;
                }

                if ($lt->leave_type_group_id === null) {
                    DB::table('leave_types')->where('id', $lt->id)->update([
                        'leave_type_group_id' => $groupsByName[$key],
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('leave_types', 'leave_type_group_id')) {
            Schema::table('leave_types', function (Blueprint $table) {
                $table->dropForeign('leave_types_group_id_fk');
                $table->dropIndex('leave_types_group_id_idx');
                $table->dropColumn('leave_type_group_id');
            });
        }
        Schema::dropIfExists('leave_type_groups');
    }
};
