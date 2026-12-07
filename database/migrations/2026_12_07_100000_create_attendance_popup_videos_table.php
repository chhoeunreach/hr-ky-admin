<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('attendance_popup_videos')) {
            Schema::create('attendance_popup_videos', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id')->nullable()->index();
                $table->string('title', 180);
                $table->text('message')->nullable();
                $table->string('trigger_type', 32)->index(); // early_check_in, late_check_in, early_check_out, late_check_out
                $table->unsignedInteger('min_minutes')->default(0);
                $table->unsignedInteger('max_minutes')->nullable();
                $table->unsignedInteger('delay_seconds')->default(0);
                $table->string('media_type', 24)->default('video'); // video, youtube, facebook
                $table->string('media_url', 4096);
                $table->string('thumbnail_url', 4096)->nullable();
                $table->unsignedInteger('duration_seconds')->nullable();
                $table->decimal('aspect_ratio', 6, 4)->nullable();
                $table->string('display_frequency', 24)->default('always'); // always, once_per_day, once
                $table->unsignedInteger('skip_after_seconds')->default(0);
                $table->boolean('auto_close')->default(true);
                $table->json('branch_ids')->nullable();
                $table->json('department_ids')->nullable();
                $table->json('role_ids')->nullable();
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->integer('priority')->default(0);
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('attendance_popup_video_logs')) {
            Schema::create('attendance_popup_video_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('attendance_popup_video_id')
                    ->constrained('attendance_popup_videos')
                    ->cascadeOnDelete();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('attendance_id')->nullable()->index();
                $table->date('trigger_date')->index();
                $table->integer('offset_minutes')->default(0);
                $table->timestamp('triggered_at');
                $table->timestamps();

                $table->index(['attendance_popup_video_id', 'user_id', 'trigger_date'], 'apv_logs_rule_user_date_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_popup_video_logs');
        Schema::dropIfExists('attendance_popup_videos');
    }
};
