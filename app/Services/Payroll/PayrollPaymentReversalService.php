<?php

namespace App\Services\Payroll;

use App\Enum\PayslipStatusEnum;
use App\Models\AdvanceSalary;
use App\Models\EmployeePayslip;
use App\Models\PayrollDisbursement;
use App\Models\PayrollQueueTicket;
use App\Models\Tada;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Undoes a salary payment made by the payroll queue: the payslip goes back to locked,
 * the queue ticket can be served again, and any loan (advance salary) or TADA the
 * payment settled is open again. Requires the "Revert Payroll Payment" permission.
 */
class PayrollPaymentReversalService
{
    /** Role permission "Revert Payroll Payment"; admins always have it (SPAuthGateMW). */
    public static function canRevert(): bool
    {
        return Auth::guard('admin')->check() || Gate::allows('revert_payroll_payment');
    }

    /**
     * @param int[] $payslipIds
     * @return int how many payslips were reverted
     */
    public function revert(array $payslipIds, string $reason): int
    {
        $actor = Auth::guard('admin')->user() ?: Auth::user();
        $actorLabel = ($actor?->name ?: 'unknown').' (#'.($actor?->id ?? '?').(Auth::guard('admin')->check() ? ', admin' : '').')';
        $note = '[Payment reverted '.now()->format('Y-m-d H:i').' by '.$actorLabel.': '.$reason.']';

        return DB::transaction(function () use ($payslipIds, $reason, $note, $actorLabel) {
            $payslips = EmployeePayslip::withoutGlobalScopes()
                ->whereIn('id', $payslipIds)
                ->where('status', PayslipStatusEnum::paid->value)
                ->lockForUpdate()->get();
            if ($payslips->isEmpty()) {
                throw new DomainException('None of the selected payslips is paid.');
            }

            foreach ($payslips as $payslip) {
                $advanceIds = array_filter((array) $payslip->advance_salary_ids);
                $tadaIds = array_filter((array) $payslip->tada_ids);
                // Without the ids we cannot tell which loans or TADA this payment settled.
                if (((float) $payslip->advance_salary > 0 && !$advanceIds) || ((float) $payslip->tada > 0 && !$tadaIds)) {
                    throw new DomainException("Payslip #{$payslip->id} settled a loan or TADA that it does not list, so it must be reverted by hand.");
                }
                if ((float) $payslip->advance_salary > 0) {
                    AdvanceSalary::where('employee_id', $payslip->employee_id)->whereIn('id', $advanceIds)->where('is_settled', 1)
                        ->update(['is_settled' => 0, 'remark' => Str::limit('Settlement reverted: '.$reason, 1000)]);
                }
                if ((float) $payslip->tada > 0) {
                    Tada::where('employee_id', $payslip->employee_id)->whereIn('id', $tadaIds)->where('is_settled', 1)
                        ->update(['is_settled' => 0, 'remark' => Str::limit('Settlement reverted: '.$reason, 180)]);
                }

                $payslip->update([
                    'status' => PayslipStatusEnum::locked->value,
                    'paid_on' => null,
                    'payment_method_id' => null,
                    'remark' => trim(($payslip->remark ? $payslip->remark."\n" : '').$note),
                ]);

                // 'skipped' lets the employee join the queue again and be paid later.
                PayrollQueueTicket::where('payslip_id', $payslip->id)->where('status', 'paid')->lockForUpdate()->get()
                    ->each(fn (PayrollQueueTicket $ticket) => $ticket->update([
                        'status' => 'skipped',
                        'paid_at' => null,
                        'net_amount_paid' => null,
                        'payment_method_id' => null,
                        'disbursed_by' => null,
                        'counter_number' => null,
                        'remarks' => trim(($ticket->remarks ? $ticket->remarks."\n" : '').$note),
                    ]));

                PayrollDisbursement::where('payslip_id', $payslip->id)->where('status', '!=', 'reverted')->get()
                    ->each(fn (PayrollDisbursement $row) => $row->update([
                        'status' => 'reverted',
                        'notes' => trim(($row->notes ? $row->notes."\n" : '').$note),
                    ]));

                Log::info('Payroll payment reverted', [
                    'payslip_id' => $payslip->id, 'employee_id' => $payslip->employee_id,
                    'net_salary' => $payslip->net_salary, 'by' => $actorLabel, 'reason' => $reason,
                ]);
            }

            return $payslips->count();
        });
    }
}
