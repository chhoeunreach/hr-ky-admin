<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class StaffRequest extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'staff_requests';

    public const UPLOAD_PATH = 'app/staff_requests';

    public const STATUS_PENDING = 'pending';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_REJECTED = 'rejected';

    public const STATUS_OPTIONS = [
        self::STATUS_PENDING => 'PENDING – កំពុងរង់ចាំ',
        self::STATUS_COMPLETED => 'COMPLETED – បានបញ្ចប់',
        self::STATUS_REJECTED => 'REJECTED – មិនអនុម័ត',
    ];

    public const REQUEST_TYPES = [
        'salary_adjustment' => 'កែតម្រូវប្រាក់ខែ (Salary Adjustment)',
        'salary_shortage' => 'ប្រាក់ខែបើកខ្វះ (Salary Shortage)',
        'ot' => 'OT (ថែមម៉ោង)',
        'commission' => 'Commission',
        'bonus' => 'Bonus',
        'allowance' => 'Allowance (ប្រាក់ឧបត្ថម្ភ)',
        'budget_request' => 'ស្នើសុំថវិកា (Budget / Fund Request)',
        'cash_advance' => 'ខ្ចីបុរេប្រទាន (Cash Advance)',
        'reimbursement' => 'ទូទាត់ចំណាយ (Expense Reimbursement)',
        'other_benefit' => 'អត្ថប្រយោជន៍ / ផ្សេងៗ (Other)',
    ];

    public const BUDGET_REASONS = [
        'equipment_supply' => 'ទិញសម្ភារៈ/ឧបករណ៍ (Equipment / Supplies)',
        'repair_maintenance' => 'ជួសជុល/ថែទាំ (Repair & Maintenance)',
        'operations_transport' => 'ប្រតិបត្តិការ/ដឹកជញ្ជូន (Operations & Transport)',
        'event_marketing' => 'កម្មវិធី/ទីផ្សារ (Event & Marketing)',
        'urgent_expense' => 'ចំណាយបន្ទាន់ (Urgent Expense)',
        'other_reason' => 'មូលហេតុផ្សេងៗ (Other Reason)',
    ];

    public const PAYOUT_METHODS = [
        'cash' => 'សាច់ប្រាក់ (Cash)',
        'bank_transfer' => 'ផ្ទេរធនាគារ / ABA (Bank Transfer)',
    ];

    public const ATTACHMENT_TYPES = [
        'payroll_report' => 'របាយការណ៍ប្រាក់ខែ (Payroll Report)',
        'attendance' => 'វត្តមាន (Attendance)',
        'ot' => 'OT',
        'commission' => 'Commission',
        'quotation' => 'សម្រង់តម្លៃ (Quotation)',
        'invoice_receipt' => 'វិក្កយបត្រ / បង្កាន់ដៃ / ភស្តុតាង',
        'other' => 'ផ្សេងៗ (Other)',
    ];

    public const DEPT_HEAD_STATUSES = [
        'pending' => 'រង់ចាំពិនិត្យ (Pending)',
        'agreed' => 'ឯកភាព (Agreed)',
        'disagreed' => 'មិនឯកភាព (Disagreed)',
        'need_more_info' => 'ត្រូវការព័ត៌មានបន្ថែម (Need More Info)',
    ];

    public const HR_VERIFY_STATUSES = [
        'pending' => 'រង់ចាំផ្ទៀងផ្ទាត់ (Pending)',
        'valid' => 'ត្រឹមត្រូវ (Verified / Valid)',
        'error_found' => 'រកឃើញកំហុស (Error Found)',
        'insufficient_proof' => 'ភស្តុតាងមិនគ្រប់ (Insufficient Proof)',
        'need_further_check' => 'ត្រូវពិនិត្យបន្ថែម (Needs Further Check)',
    ];

    public const APPROVAL_STATUSES = [
        'pending' => 'រង់ចាំការពិនិត្យ (Pending)',
        'approved' => 'អនុម័ត (Approved)',
        'partial_approved' => 'អនុម័តមួយផ្នែក (Partially Approved)',
        'rejected' => 'មិនអនុម័ត (Rejected)',
        'waiting_review' => 'រង់ចាំការពិនិត្យបន្ថែម (Waiting Review)',
    ];

    public const EXECUTION_ACTIONS = [
        'adjusted_in_system' => 'បានកែតម្រូវក្នុងប្រព័ន្ធ (Adjusted in System)',
        'paid_disbursed' => 'បានទូទាត់ / ប្រគល់ថវិកា (Paid / Disbursed)',
        'settlement_required' => 'ត្រូវទូទាត់វិក្កយបត្រសងវិញ (Settlement Required)',
        'notified' => 'បានជូនដំណឹង (Notified)',
        'waiting' => 'កំពុងរង់ចាំ (Waiting)',
    ];

    protected $fillable = [
        'request_number',
        'request_date',
        'branch_id',
        'location_name',
        'employee_id',
        'employee_name',
        'employee_code',
        'position_name',
        'department_id',
        'department_name',
        'dept_head_name',
        'phone',
        'request_types',
        'other_request_type',
        'period_label',
        'received_amount',
        'requested_amount',
        'shortage_amount',
        'budget_reasons',
        'other_budget_reason',
        'budget_needed_date',
        'payout_method',
        'budget_items',
        'budget_total_amount',
        'reason_explanation',
        'additional_info',
        'attachment_types',
        'other_attachment_type',
        'attachment_files',
        'requester_confirmed',
        'requester_signature',
        'requester_signed_at',
        'dept_head_status',
        'dept_head_comment',
        'dept_head_reviewer_name',
        'dept_head_signature',
        'dept_head_signed_at',
        'hr_verify_status',
        'adjusted_amount',
        'hr_verify_result',
        'hr_verifier_name',
        'hr_verifier_signature',
        'hr_verified_at',
        'approval_status',
        'approved_amount',
        'approval_reason',
        'approver_name',
        'approver_position',
        'approver_signature',
        'approved_at',
        'execution_actions',
        'executed_at',
        'transaction_reference',
        'payee_name',
        'payee_signature',
        'status',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'request_date' => 'date',
        'budget_needed_date' => 'date',
        'requester_signed_at' => 'date',
        'dept_head_signed_at' => 'date',
        'hr_verified_at' => 'date',
        'approved_at' => 'date',
        'executed_at' => 'date',
        'request_types' => 'array',
        'budget_reasons' => 'array',
        'budget_items' => 'array',
        'attachment_types' => 'array',
        'attachment_files' => 'array',
        'execution_actions' => 'array',
        'requester_confirmed' => 'boolean',
        'received_amount' => 'decimal:2',
        'requested_amount' => 'decimal:2',
        'shortage_amount' => 'decimal:2',
        'budget_total_amount' => 'decimal:2',
        'adjusted_amount' => 'decimal:2',
        'approved_amount' => 'decimal:2',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id', 'id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id', 'id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id', 'id');
    }

    public static function generateRequestNumber(): string
    {
        $prefix = 'HR-REQ-' . now()->format('Ym') . '-';
        $latest = static::withTrashed()
            ->where('request_number', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->value('request_number');

        $seq = 1;
        if ($latest && preg_match('/(\d+)$/', $latest, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    public function hasBudgetRequest(): bool
    {
        $types = (array) ($this->request_types ?? []);
        return count(array_intersect($types, ['budget_request', 'cash_advance', 'reimbursement'])) > 0
            || (float) ($this->budget_total_amount ?? 0) > 0
            || ! empty($this->budget_items)
            || ! empty($this->budget_reasons);
    }

    public function effectiveRequestedAmount(): float
    {
        $budgetTotal = (float) ($this->budget_total_amount ?? 0);
        $payrollReq = (float) ($this->requested_amount ?? 0);
        return $budgetTotal > 0 ? $budgetTotal : $payrollReq;
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_COMPLETED => 'bg-success',
            self::STATUS_REJECTED => 'bg-danger',
            default => 'bg-warning text-dark',
        };
    }
}
