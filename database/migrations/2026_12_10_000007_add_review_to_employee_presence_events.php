<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_presence_events', function (Blueprint $table) {
            $table->string('review_status', 20)->default('pending');
            $table->text('review_note')->nullable();
            $table->string('reviewer_name')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->index(['event_type', 'review_status', 'occurred_at'], 'presence_event_review_index');
        });
    }

    public function down(): void
    {
        Schema::table('employee_presence_events', function (Blueprint $table) {
            $table->dropIndex('presence_event_review_index');
            $table->dropColumn(['review_status', 'review_note', 'reviewer_name', 'reviewed_at']);
        });
    }
};
