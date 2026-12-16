<?php

namespace App\Services\Payroll;

use App\Models\AdvanceSalaryAttachment;
use App\Models\EmployeePayslip;
use App\Repositories\AdvanceSalaryAttachmentRepository;
use App\Repositories\AdvanceSalaryRepository;
use App\Traits\ImageService;
use Exception;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AdvanceSalaryService
{
    use ImageService;

    public function __construct(public AdvanceSalaryRepository $advanceSalaryRepo, public AdvanceSalaryAttachmentRepository $advanceSalaryAttachmentRepo){}

    public function getAllAdvanceSalaryDetailPaginated($filterParameters,$select=['*'],$with=[])
    {
        return $this->advanceSalaryRepo->getAllAdvanceSalaryRequestLists($filterParameters,$select,$with);
    }

    public function getAllAdvanceSalaryDetailForExport($filterParameters, $select = ['*'], $with = [])
    {
        return $this->advanceSalaryRepo->getAllAdvanceSalaryRequestListsForExport($filterParameters, $select, $with);
    }

    public function getAllEmployeeAdvanceSalaryListDetail($employeeId,$select=['*'],$with=[])
    {
        return $this->advanceSalaryRepo->getAllEmployeeAdvanceSalaryRequestLists($employeeId,$select,$with);
    }

    /**
     * @throws Exception
     */
    public function findEmployeeAdvanceSalaryDetailByIdAndEmployeeId($id, $with=[], $select=['*'])
    {
        try{
            $detail = $this->advanceSalaryRepo->findEmployeeAdvanceSalaryDetailByIdAndEmployeeId($id,$select,$with);
            if(!$detail){
                throw new Exception(__('message.advance_salary_not_found'),404);
            }
            return $detail;
        }catch(Exception $ex){
            throw $ex;
        }
    }

    public function findAdvanceSalaryDetailById($id, $with=[], $select=['*'])
    {
        try{
            $detail = $this->advanceSalaryRepo->findAdvanceSalaryDetailById($id,$select,$with);
            if(!$detail){
                throw new Exception(__('message.advance_salary_not_found'),404);
            }
            return $detail;
        }catch(Exception $ex){
            throw $ex;
        }
    }

    public function checkIfEmployeeUnsettledAdvanceSalaryRequestExists($employeeId)
    {
        return $this->advanceSalaryRepo->checkIfEmployeeUnsettledAdvanceSalaryRequestExists($employeeId);
    }

    /**
     * @throws Exception
     */
    public function store($validatedData)
    {
        try{
            $validatedData['employee_id'] = getAuthUserCode();
            $validatedData['advance_requested_date'] = Carbon::now()->format('Y-m-d h:i:s');
            DB::beginTransaction();
                $advanceSalary = $this->advanceSalaryRepo->store($validatedData);
                if($advanceSalary && isset($validatedData['documents'])){
                    $attachments = $this->prepareAttachmentDataToStore($validatedData['documents']);
                    $this->advanceSalaryRepo->createManyAttachment($advanceSalary,$attachments);
                }
            DB::commit();
            return $advanceSalary;
        }catch(Exception $exception){
            DB::rollBack();
            throw $exception;
        }
    }

    /**
     * @throws Exception
     */
    public function storeByAdmin(array $validatedData)
    {
        try {
            $validatedData['advance_requested_date'] = Carbon::now()->format('Y-m-d H:i:s');
            $validatedData['status'] = $validatedData['status'] ?? 'pending';
            $validatedData['is_settled'] = $validatedData['is_settled'] ?? false;
            $validatedData['created_by'] = auth('admin')->id() ?? auth()->id();

            DB::beginTransaction();
            $advanceSalary = $this->advanceSalaryRepo->store($validatedData);

            if ($advanceSalary && isset($validatedData['documents'])) {
                $attachments = $this->prepareAttachmentDataToStore($validatedData['documents']);
                $this->advanceSalaryRepo->createManyAttachment($advanceSalary, $attachments);
            }

            DB::commit();
            return $advanceSalary;
        } catch (Exception $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    /**
     * @throws Exception
     */
    public function changeAdvanceSalaryStatus($advanceSalaryDetail, $validatedData)
    {
        return $this->advanceSalaryRepo->changeAdvanceSalaryStatus($advanceSalaryDetail,$validatedData);
    }

    public function  update($advanceSalaryDetail,$validatedData)
    {
        try{
            DB::beginTransaction();
            $advanceSalary = $this->advanceSalaryRepo->update($advanceSalaryDetail,$validatedData);
            DB::commit();
            return $advanceSalary;
        }catch(Exception $exception){
            throw $exception;
        }
    }

    /**
     * @throws Exception
     */
    public function advanceSalaryUpdateByAdmin($advanceSalaryDetail, $validatedData)
    {
        if ($advanceSalaryDetail->status === 'rejected') {
            throw new Exception(__('message.advance_salary_update_error'), 400);
        }

        if (
            ($validatedData['status'] ?? null) === 'approved' &&
            $advanceSalaryDetail->requested_amount < $validatedData['released_amount']
        ) {
            throw new Exception(__('message.advance_salary_limit',['amount'=>$advanceSalaryDetail->requested_amount])  , 400);
        }

        if (
            $validatedData['status'] == 'approved' &&
            empty($advanceSalaryDetail->amount_granted_date)
        ) {
            $validatedData['amount_granted_date'] = Carbon::now()->format('Y-m-d h:i:s');
        }

        if ($validatedData['status'] == 'rejected') {
            $validatedData['is_settled'] = true;
        } else {
            $validatedData['is_settled'] = false;
        }

        if ($validatedData['status'] !== 'approved') {
            $validatedData['amount_granted_date'] = null;
        }
        DB::beginTransaction();
        $advanceSalary = $this->advanceSalaryRepo->update($advanceSalaryDetail,$validatedData);
        if(isset($validatedData['documents'])){
            $attachmentData = $this->prepareAttachmentDataToStore($validatedData['documents']);
            $this->advanceSalaryRepo->createManyAttachment($advanceSalaryDetail,$attachmentData);
        }
        DB::commit();
        return $advanceSalary;
    }

    /**
     * @throws Exception
     */
    public function delete($id)
    {
        try{
            $select = ['*'];
            $with=['attachments'];
            $advanceSalaryDetail = $this->advanceSalaryRepo->findAdvanceSalaryDetailById($id,$select,$with);
            if(!$advanceSalaryDetail){
                throw new Exception(__('message.advance_salary_not_found'),404);
            }
            DB::beginTransaction();
            $status = $this->advanceSalaryRepo->delete($advanceSalaryDetail);
            if ($status && $advanceSalaryDetail->attachments->isNotEmpty()) {
                $this->removeAdvanceSalaryOldAttachment($advanceSalaryDetail->attachments);
            }
            DB::commit();
            return $status;
        }catch(Exception $exception){
            DB::rollBack();
            throw $exception;
        }
    }

    private function prepareAttachmentDataToStore($documents): array
    {
        $attachments = [];
        foreach ($documents as $key => $value){
            $attachments[$key]['name'] = $this->storeImage($value,AdvanceSalaryAttachment::UPLOAD_PATH);
        }
        return $attachments;
    }

    /**
     * @throws Exception
     */
    public function removeAdvanceSalaryOldAttachment($documents)
    {
        foreach ($documents as $key => $value){
            $this->removeImage(AdvanceSalaryAttachment::UPLOAD_PATH, $value['name']);
        }
    }

    public function advanceSalarySettlement($employeePaySlipDetail, $updateData)
    {
       return $this->advanceSalaryRepo->settlement($employeePaySlipDetail, $updateData);
    }

    /** A loan is deducted from the salary of the month it was released in. */
    public function getEmployeeAdvancesReleasedBetween($employeeId, string $firstDay, string $lastDay)
    {
        $rules = app(PayrollRuleService::class)->all();
        if ($rules['loan'] !== 'carry') return $this->advanceSalaryRepo->getUnsettledReleasedBetween($employeeId, $firstDay, $lastDay);

        // Older loans are included, except those that another payslip of the employee already deducts.
        $from = min($rules['loan_from'] ? $rules['loan_from'].'-01' : '1970-01-01', date('Y-m-d', strtotime($firstDay)));
        $deducted = EmployeePayslip::withoutGlobalScopes()->where('employee_id', $employeeId)->whereNotNull('advance_salary_ids')
            ->where('salary_from', '!=', date('Y-m-d', strtotime($firstDay)))
            ->get(['id', 'advance_salary_ids'])->flatMap(fn ($payslip) => (array) $payslip->advance_salary_ids)->all();
        return $this->advanceSalaryRepo->getUnsettledReleasedBetween($employeeId, $from, $lastDay)->whereNotIn('id', $deducted)->values();
    }

    public function getEmployeeApprovedAdvanceSalaries($employeeId,$firstDay, $days)
    {
        return $this->advanceSalaryRepo->getEmployeeApprovedAdvanceSalaryList($employeeId,$firstDay,$days);
    }

    /**
     * @throws Exception
     */
    public function approveByApprover(int $id, float $releasedAmount, ?string $remark, int $approverId)
    {
        $advanceSalaryDetail = $this->findAdvanceSalaryDetailById($id);
        if ($advanceSalaryDetail->status !== 'pending') {
            throw new Exception('Advance salary request is not pending.', 409);
        }

        $update = [
            'status' => 'approved',
            'released_amount' => $releasedAmount,
            'amount_granted_date' => Carbon::now()->format('Y-m-d H:i:s'),
            'remark' => $remark,
            'verified_by' => $approverId,
            'is_settled' => false,
        ];

        DB::beginTransaction();
        try {
            $updated = $this->advanceSalaryRepo->update($advanceSalaryDetail, $update);
            DB::commit();
            return $updated;
        } catch (Exception $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    /**
     * @throws Exception
     */
    public function rejectByApprover(int $id, ?string $remark, int $approverId)
    {
        $advanceSalaryDetail = $this->findAdvanceSalaryDetailById($id);
        if ($advanceSalaryDetail->status !== 'pending') {
            throw new Exception('Advance salary request is not pending.', 409);
        }

        $update = [
            'status' => 'rejected',
            'remark' => $remark,
            'verified_by' => $approverId,
            'is_settled' => true,
            'released_amount' => null,
            'amount_granted_date' => null,
        ];

        DB::beginTransaction();
        try {
            $updated = $this->advanceSalaryRepo->update($advanceSalaryDetail, $update);
            DB::commit();
            return $updated;
        } catch (Exception $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

}
