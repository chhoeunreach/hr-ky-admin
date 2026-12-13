<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('employee_contracts') && !Schema::hasColumn('employee_contracts', 'contract_type')) {
            Schema::table('employee_contracts', function (Blueprint $table) {
                $table->string('contract_type', 30)->nullable()->after('contract_no');
            });
        }

        if (!Schema::hasTable('contract_renewal_appointments')) {
            Schema::create('contract_renewal_appointments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('employee_contract_id')->nullable()->constrained('employee_contracts')->nullOnDelete();
                $table->string('contract_type', 30)->default('fdc'); // probation | fdc | udc
                $table->date('contract_end_date')->nullable();
                $table->string('status', 30)->default('scheduled'); // expiring_soon | scheduled | rescheduled | acknowledged | reschedule_requested | completed | not_renewed
                $table->dateTime('meeting_at')->nullable();
                $table->dateTime('previous_meeting_at')->nullable();
                $table->string('meeting_location', 255)->nullable();
                $table->string('hr_contact_name', 191)->nullable();
                $table->text('meeting_note')->nullable();
                $table->text('reschedule_reason')->nullable();
                $table->unsignedSmallInteger('reschedule_count')->default(0);
                $table->timestamp('employee_ack_at')->nullable();
                $table->text('employee_note')->nullable();
                $table->dateTime('employee_preferred_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamp('last_reminded_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->index(['employee_id', 'status']);
                $table->index(['status', 'meeting_at']);
                $table->index('contract_end_date');
            });
        }

        if (!Schema::hasTable('contract_renewal_appointment_logs')) {
            Schema::create('contract_renewal_appointment_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('appointment_id')
                    ->constrained('contract_renewal_appointments')
                    ->cascadeOnDelete();
                $table->string('action', 40); // scheduled | rescheduled | acknowledged | reschedule_requested | completed | cancelled
                $table->dateTime('old_meeting_at')->nullable();
                $table->dateTime('new_meeting_at')->nullable();
                $table->text('reason')->nullable();
                $table->string('actor_type', 20)->default('admin'); // admin | employee | system
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->string('actor_name', 191)->nullable();
                $table->timestamps();

                $table->index('appointment_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('contract_renewal_appointment_logs');
        Schema::dropIfExists('contract_renewal_appointments');

        if (Schema::hasTable('employee_contracts') && Schema::hasColumn('employee_contracts', 'contract_type')) {
            Schema::table('employee_contracts', function (Blueprint $table) {
                $table->dropColumn('contract_type');
            });
        }
    }
};
