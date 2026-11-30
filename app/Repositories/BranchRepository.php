<?php

namespace App\Repositories;

use App\Helpers\AppHelper;
use App\Models\Branch;
use App\Traits\ImageService;
use Illuminate\Support\Facades\DB;

class BranchRepository
{
    use ImageService;

    /**
     * @param array $select
     * @return mixed
     */
    public function getAllCompanyBranches($filterParameters,array $select=['*']): mixed
    {
        $query = Branch::select($select)
            ->with(['employees:id,name,avatar,branch_id'])
            ->withCount('employees')
            ->when(isset($filterParameters['name']), function ($query) use ($filterParameters) {
                $query->where('name', 'like', '%' . $filterParameters['name'] . '%');
            })
            ->latest();
        $requested = $filterParameters['per_page'] ?? 10;
        $size = $requested === 'all' ? max(1, (clone $query)->count())
            : (in_array((int) $requested, [10, 25, 50, 100, 200, 500, 1000], true) ? (int) $requested : 10);
        return $query->paginate($size);
    }

    /**
     * @param $validatedData
     * @return mixed
     */
    public function store($validatedData):mixed
    {
        $validatedData = $this->prepareBranchUploads($validatedData);

        return DB::transaction(function () use ($validatedData) {
            $officeTimes = app(OfficeTimeRepository::class);
            $officeTimes->lockCompanySchedules($validatedData['company_id']);
            $branch = Branch::create($validatedData);
            $officeTimes->inheritCompanySchedules($branch);

            return $branch->fresh();
        }, 3);
    }

    public function getLoggedInUserCompanyBranches($companyId,$select=['*'])
    {
       return  Branch::select($select)->where('company_id',$companyId)->get();
    }

    /**
     * @throws \Exception
     */
    public function getBranchesWithDepartments()
    {
        return Branch::select('id', 'name')
            ->with('departments:id,dept_name,branch_id')
            ->get();
    }

    /**
     * @param $id
     * @return mixed
     */
    public function toggleStatus($id):mixed
    {
        $branchDetail = $this->findBranchDetailById($id);
        return $branchDetail->update([
            'is_active' => !$branchDetail->is_active,
        ]);
    }

    /**
     * @param $id
     * @return mixed
     */
    public function findBranchDetailById($id,$with=[]):mixed
    {
        return Branch::with($with)->where('id',$id)->first();
    }

    public function update($branchDetail, $validatedData)
    {
        $validatedData = $this->prepareBranchUploads($validatedData, $branchDetail);

        return $branchDetail->update($validatedData);
    }

    public function delete(Branch $branch)
    {
        return DB::transaction(function () use ($branch) {
            $officeTimes = app(OfficeTimeRepository::class);
            $officeTimes->lockCompanySchedules($branch->company_id);
            $officeTimes->removeUnusedBranchAssignments($branch);

            if ($branch->logo) {
                $this->removeImage(Branch::UPLOAD_PATH, $branch->logo);
            }

            foreach (($branch->payment_qr_codes ?? []) as $paymentQrCode) {
                if (!empty($paymentQrCode['qr_code'])) {
                    $this->removeImage(Branch::UPLOAD_PATH, $paymentQrCode['qr_code']);
                }
            }

            return $branch->delete();
        });
    }

    public function checkBranchHead($userId, $branchId=0)
    {
        $branch =  Branch::where('branch_head_id', $userId);

        if($branchId != 0){
            $branch =$branch->where('id','!=',$branchId);
        }

        return  $branch->exists();

    }

    private function prepareBranchUploads(array $validatedData, ?Branch $branch = null): array
    {
        if (isset($validatedData['logo'])) {
            if ($branch?->logo) {
                $this->removeImage(Branch::UPLOAD_PATH, $branch->logo);
            }

            $validatedData['logo'] = $this->storeImage($validatedData['logo'], Branch::UPLOAD_PATH, 500, 500);
        }

        $existingQrCodes = collect($branch?->payment_qr_codes ?? [])
            ->pluck('qr_code')
            ->filter()
            ->all();

        $paymentQrCodes = [];

        foreach (($validatedData['payment_qr_codes'] ?? []) as $paymentQrCode) {
            $paymentName = trim($paymentQrCode['payment_name'] ?? '');
            $paymentLink = trim($paymentQrCode['payment_link'] ?? '');
            $existingQrCode = $paymentQrCode['existing_qr_code'] ?? null;
            $uploadedQrCode = $paymentQrCode['qr_code'] ?? null;

            if (!$paymentName && !$paymentLink && !$existingQrCode && !$uploadedQrCode) {
                continue;
            }

            $qrCodeFileName = $existingQrCode;

            if ($uploadedQrCode) {
                if ($existingQrCode) {
                    $this->removeImage(Branch::UPLOAD_PATH, $existingQrCode);
                }

                $qrCodeFileName = $this->storeImage($uploadedQrCode, Branch::UPLOAD_PATH, 500, 500);
            }

            if ($paymentName && $qrCodeFileName) {
                $paymentQrCodes[] = [
                    'payment_name' => $paymentName,
                    'qr_code' => $qrCodeFileName,
                    'payment_link' => $paymentLink,
                ];
            }
        }

        if ($branch) {
            $keptQrCodes = collect($paymentQrCodes)->pluck('qr_code')->filter()->all();

            foreach (array_diff($existingQrCodes, $keptQrCodes) as $removedQrCode) {
                $this->removeImage(Branch::UPLOAD_PATH, $removedQrCode);
            }
        }

        $validatedData['payment_qr_codes'] = $paymentQrCodes ?: null;

        return $validatedData;
    }

}
