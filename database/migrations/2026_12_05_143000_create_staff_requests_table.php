<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $permissions = [
        'view_staff_request_list' => 'View Staff & Budget Requests',
        'create_staff_request' => 'Create Staff & Budget Request',
        'edit_staff_request' => 'Edit & Approve Staff & Budget Request',
        'delete_staff_request' => 'Delete Staff & Budget Request',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('staff_requests')) {
            Schema::create('staff_requests', function (Blueprint $table) {
                $table->id();
                $table->string('request_number', 50)->unique();
                $table->date('request_date');
                $table->unsignedBigInteger('branch_id')->nullable()->index();
                $table->string('location_name')->nullable();

                // Section 1: Requester / Employee Info
                $table->unsignedBigInteger('employee_id')->nullable()->index();
                $table->string('employee_name');
                $table->string('employee_code', 100)->nullable();
                $table->string('position_name')->nullable();
                $table->unsignedBigInteger('department_id')->nullable()->index();
                $table->string('department_name')->nullable();
                $table->string('dept_head_name')->nullable();
                $table->string('phone', 50)->nullable();

                // Section 2: Request Types
                $table->json('request_types')->nullable();
                $table->string('other_request_type')->nullable();

                // Section 3: Request Details & Reason (Payroll + Budget Request)
                $table->string('period_label')->nullable();
                $table->decimal('received_amount', 14, 2)->nullable();
                $table->decimal('requested_amount', 14, 2)->nullable();
                $table->decimal('shortage_amount', 14, 2)->nullable();

                $table->json('budget_reasons')->nullable();
                $table->string('other_budget_reason')->nullable();
                $table->date('budget_needed_date')->nullable();
                $table->string('payout_method', 50)->nullable();
                $table->json('budget_items')->nullable();
                $table->decimal('budget_total_amount', 14, 2)->nullable();

                $table->text('reason_explanation')->nullable();
                $table->text('additional_info')->nullable();

                // Section 4: Attachments & Declaration
                $table->json('attachment_types')->nullable();
                $table->string('other_attachment_type')->nullable();
                $table->json('attachment_files')->nullable();
                $table->boolean('requester_confirmed')->default(true);
                $table->string('requester_signature')->nullable();
                $table->date('requester_signed_at')->nullable();

                // Section 5: Department Head Review
                $table->string('dept_head_status', 40)->nullable()->index();
                $table->text('dept_head_comment')->nullable();
                $table->string('dept_head_reviewer_name')->nullable();
                $table->string('dept_head_signature')->nullable();
                $table->date('dept_head_signed_at')->nullable();

                // Section 6: HR / Admin & Accounting Verification
                $table->string('hr_verify_status', 40)->nullable()->index();
                $table->decimal('adjusted_amount', 14, 2)->nullable();
                $table->text('hr_verify_result')->nullable();
                $table->string('hr_verifier_name')->nullable();
                $table->string('hr_verifier_signature')->nullable();
                $table->date('hr_verified_at')->nullable();

                // Section 7: Decision & Approval
                $table->string('approval_status', 40)->nullable()->index();
                $table->decimal('approved_amount', 14, 2)->nullable();
                $table->text('approval_reason')->nullable();
                $table->string('approver_name')->nullable();
                $table->string('approver_position')->nullable();
                $table->string('approver_signature')->nullable();
                $table->date('approved_at')->nullable();

                // Section 8: Execution & Closure
                $table->json('execution_actions')->nullable();
                $table->date('executed_at')->nullable();
                $table->string('transaction_reference')->nullable();
                $table->string('payee_name')->nullable();
                $table->string('payee_signature')->nullable();
                $table->string('status', 30)->default('pending')->index();

                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (Schema::hasTable('permissions')) {
            $groupId = DB::table('permissions')->where('permission_key', 'view_tada_list')->value('permission_groups_id')
                ?: (DB::table('permissions')->where('permission_key', 'view_advance_salary_list')->value('permission_groups_id') ?: 15);

            foreach ($this->permissions as $key => $name) {
                DB::table('permissions')->updateOrInsert(['permission_key' => $key], [
                    'name' => $name,
                    'permission_groups_id' => $groupId,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('permissions')) {
            $ids = DB::table('permissions')->whereIn('permission_key', array_keys($this->permissions))->pluck('id');
            if ($ids->isNotEmpty()) {
                DB::table('permission_roles')->whereIn('permission_id', $ids)->delete();
                DB::table('permissions')->whereIn('id', $ids)->delete();
            }
        }

        Schema::dropIfExists('staff_requests');
    }
};
