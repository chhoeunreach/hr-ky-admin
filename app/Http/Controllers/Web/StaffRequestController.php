<?php

namespace App\Http\Controllers\Web;

use App\Helpers\AppHelper;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Department;
use App\Models\StaffRequest;
use App\Models\User;
use App\Traits\CustomAuthorizesRequests;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StaffRequestController extends Controller
{
    use CustomAuthorizesRequests;

    private string $view = 'admin.staffRequest.';

    public function index(Request $request)
    {
        $this->authorize('view_staff_request_list');

        $query = StaffRequest::query()->with(['branch:id,name', 'department:id,dept_name', 'employee:id,name,employee_code']);
        $this->applyBranchVisibilityScope($query);

        $search = trim((string) $request->input('search', ''));
        $branchId = $request->input('branch_id');
        $departmentId = $request->input('department_id');
        $requestType = $request->input('request_type');
        $status = $request->input('status');
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('request_number', 'like', "%{$search}%")
                    ->orWhere('employee_name', 'like', "%{$search}%")
                    ->orWhere('employee_code', 'like', "%{$search}%")
                    ->orWhere('reason_explanation', 'like', "%{$search}%")
                    ->orWhere('other_budget_reason', 'like', "%{$search}%")
                    ->orWhere('transaction_reference', 'like', "%{$search}%");
            });
        }

        if ($branchId !== null && $branchId !== '') {
            $query->where('branch_id', (int) $branchId);
        }

        if ($departmentId !== null && $departmentId !== '') {
            $query->where('department_id', (int) $departmentId);
        }

        if ($requestType !== null && $requestType !== '') {
            $query->whereJsonContains('request_types', $requestType);
        }

        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        if ($fromDate) {
            $query->whereDate('request_date', '>=', $fromDate);
        }

        if ($toDate) {
            $query->whereDate('request_date', '<=', $toDate);
        }

        $statsQuery = StaffRequest::query();
        $this->applyBranchVisibilityScope($statsQuery);
        $totalRequests = (clone $statsQuery)->count();
        $pendingRequests = (clone $statsQuery)->where('status', StaffRequest::STATUS_PENDING)->count();
        $completedRequests = (clone $statsQuery)->where('status', StaffRequest::STATUS_COMPLETED)->count();
        $budgetRequestsCount = (clone $statsQuery)->where(function ($q) {
            $q->whereJsonContains('request_types', 'budget_request')
                ->orWhereJsonContains('request_types', 'cash_advance')
                ->orWhereJsonContains('request_types', 'reimbursement');
        })->count();
        $totalApprovedAmount = (float) (clone $statsQuery)
            ->where('status', '!=', StaffRequest::STATUS_REJECTED)
            ->sum(DB::raw('COALESCE(approved_amount, budget_total_amount, requested_amount, 0)'));

        $perPageInput = $request->input('per_page', 15);
        if ($perPageInput === 'all') {
            $perPage = max((clone $query)->count(), 1);
            $requests = $query->latest('id')->paginate($perPage, ['*'], 'page', 1)->withQueryString();
        } else {
            $perPage = max((int) $perPageInput, 1);
            $requests = $query->latest('id')->paginate($perPage)->withQueryString();
        }

        $filterParameters = [
            'search' => $search,
            'branch_id' => $branchId,
            'department_id' => $departmentId,
            'request_type' => $requestType,
            'status' => $status,
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'per_page' => (string) $perPageInput,
        ];

        $branches = Schema::hasTable('branches') ? Branch::orderBy('name')->get(['id', 'name']) : collect();
        $departments = Schema::hasTable('departments') ? Department::orderBy('dept_name')->get(['id', 'dept_name', 'branch_id']) : collect();

        return view($this->view . 'index', compact(
            'requests',
            'filterParameters',
            'branches',
            'departments',
            'totalRequests',
            'pendingRequests',
            'completedRequests',
            'budgetRequestsCount',
            'totalApprovedAmount'
        ));
    }

    public function create(Request $request)
    {
        $this->authorize('create_staff_request');

        $lookups = $this->formLookups();
        $nextRequestNumber = StaffRequest::generateRequestNumber();
        $preselectedEmployee = null;
        if ($request->filled('employee_id')) {
            $preselectedEmployee = User::with(['branch:id,name', 'department.departmentHead:id,name', 'post:id,post_name'])
                ->find((int) $request->input('employee_id'));
        }
        $returnTo = $this->safeReturnTo($request->input('return_to'));

        return view($this->view . 'create', array_merge($lookups, [
            'nextRequestNumber' => $nextRequestNumber,
            'staffRequest' => null,
            'preselectedEmployee' => $preselectedEmployee,
            'returnTo' => $returnTo,
        ]));
    }

    public function store(Request $request)
    {
        $this->authorize('create_staff_request');

        $validated = $this->validateRequest($request);
        $data = $this->preparePersistencePayload($request, $validated);
        $data['created_by'] = $this->currentActorId();
        $data['updated_by'] = $this->currentActorId();
        $data['attachment_files'] = $this->handleFileUploads($request, []);

        $staffRequest = StaffRequest::create($data);
        $returnTo = $this->safeReturnTo($request->input('return_to'));

        if ($returnTo) {
            return redirect($returnTo)
                ->with('success', 'បែបបទស្នើសុំត្រូវបានរក្សាទុកដោយជោគជ័យ (' . $staffRequest->request_number . ').');
        }

        return redirect()
            ->route('admin.staff-requests.show', $staffRequest->id)
            ->with('success', 'បែបបទស្នើសុំត្រូវបានរក្សាទុកដោយជោគជ័យ (Request saved successfully).');
    }

    public function show(int $id)
    {
        $this->authorize('view_staff_request_list');

        $staffRequest = $this->findAuthorizedOrFail($id);

        return view($this->view . 'show', compact('staffRequest'));
    }

    public function edit(Request $request, int $id)
    {
        $this->authorize('edit_staff_request');

        $staffRequest = $this->findAuthorizedOrFail($id);
        $lookups = $this->formLookups();
        $returnTo = $this->safeReturnTo($request->input('return_to'));

        return view($this->view . 'edit', array_merge($lookups, [
            'staffRequest' => $staffRequest,
            'nextRequestNumber' => $staffRequest->request_number,
            'returnTo' => $returnTo,
        ]));
    }

    public function update(Request $request, int $id)
    {
        $this->authorize('edit_staff_request');

        $staffRequest = $this->findAuthorizedOrFail($id);
        $validated = $this->validateRequest($request, $staffRequest->id);
        $data = $this->preparePersistencePayload($request, $validated);
        $data['updated_by'] = $this->currentActorId();

        $existingFiles = (array) ($staffRequest->attachment_files ?? []);
        $removeIndices = array_map('intval', (array) $request->input('remove_attachments', []));
        if (! empty($removeIndices)) {
            $kept = [];
            foreach ($existingFiles as $idx => $file) {
                if (in_array((int) $idx, $removeIndices, true)) {
                    if (! empty($file['path']) && Storage::exists($file['path'])) {
                        Storage::delete($file['path']);
                    }
                    continue;
                }
                $kept[] = $file;
            }
            $existingFiles = $kept;
        }

        $data['attachment_files'] = $this->handleFileUploads($request, $existingFiles);

        $staffRequest->update($data);
        $returnTo = $this->safeReturnTo($request->input('return_to'));

        if ($returnTo) {
            return redirect($returnTo)
                ->with('success', 'បែបបទស្នើសុំត្រូវបានកែប្រែដោយជោគជ័យ (' . $staffRequest->request_number . ').');
        }

        return redirect()
            ->route('admin.staff-requests.show', $staffRequest->id)
            ->with('success', 'បែបបទស្នើសុំត្រូវបានកែប្រែដោយជោគជ័យ (Request updated successfully).');
    }

    public function updateWorkflow(Request $request, int $id)
    {
        $this->authorize('edit_staff_request');

        $staffRequest = $this->findAuthorizedOrFail($id);

        $validated = $request->validate([
            'dept_head_status' => ['nullable', Rule::in(array_keys(StaffRequest::DEPT_HEAD_STATUSES))],
            'dept_head_comment' => ['nullable', 'string', 'max:2000'],
            'dept_head_reviewer_name' => ['nullable', 'string', 'max:191'],
            'dept_head_signature' => ['nullable', 'string', 'max:191'],
            'dept_head_signed_at' => ['nullable', 'date'],

            'hr_verify_status' => ['nullable', Rule::in(array_keys(StaffRequest::HR_VERIFY_STATUSES))],
            'adjusted_amount' => ['nullable', 'numeric', 'min:0'],
            'hr_verify_result' => ['nullable', 'string', 'max:2000'],
            'hr_verifier_name' => ['nullable', 'string', 'max:191'],
            'hr_verifier_signature' => ['nullable', 'string', 'max:191'],
            'hr_verified_at' => ['nullable', 'date'],

            'approval_status' => ['nullable', Rule::in(array_keys(StaffRequest::APPROVAL_STATUSES))],
            'approved_amount' => ['nullable', 'numeric', 'min:0'],
            'approval_reason' => ['nullable', 'string', 'max:2000'],
            'approver_name' => ['nullable', 'string', 'max:191'],
            'approver_position' => ['nullable', 'string', 'max:191'],
            'approver_signature' => ['nullable', 'string', 'max:191'],
            'approved_at' => ['nullable', 'date'],

            'execution_actions' => ['nullable', 'array'],
            'execution_actions.*' => ['string', Rule::in(array_keys(StaffRequest::EXECUTION_ACTIONS))],
            'executed_at' => ['nullable', 'date'],
            'transaction_reference' => ['nullable', 'string', 'max:191'],
            'payee_name' => ['nullable', 'string', 'max:191'],
            'payee_signature' => ['nullable', 'string', 'max:191'],
            'status' => ['nullable', Rule::in(array_keys(StaffRequest::STATUS_OPTIONS))],
        ]);

        $validated['execution_actions'] = array_values(array_filter((array) ($request->input('execution_actions', []))));
        $validated['status'] = $this->resolveFinalStatus($validated, $staffRequest->status);
        $validated['updated_by'] = $this->currentActorId();

        $staffRequest->update($validated);

        return redirect()
            ->route('admin.staff-requests.show', $staffRequest->id)
            ->with('success', 'ដំណាក់កាលពិនិត្យ និងអនុម័តត្រូវបានធ្វើបច្ចុប្បន្នភាពដោយជោគជ័យ (Workflow updated successfully).');
    }

    public function printView(int $id)
    {
        $this->authorize('view_staff_request_list');

        $staffRequest = $this->findAuthorizedOrFail($id);

        return view($this->view . 'print', [
            'staffRequest' => $staffRequest,
            'isBlank' => false,
        ]);
    }

    public function printBlank()
    {
        $this->authorize('view_staff_request_list');

        return view($this->view . 'print', [
            'staffRequest' => new StaffRequest(),
            'isBlank' => true,
        ]);
    }

    public function exportWord(int $id)
    {
        $this->authorize('view_staff_request_list');

        $staffRequest = $this->findAuthorizedOrFail($id);
        $filename = preg_replace('/[^A-Za-z0-9_-]/', '_', $staffRequest->request_number ?: ('HR-REQ-' . $staffRequest->id)) . '.doc';

        $html = view($this->view . 'word', compact('staffRequest'))->render();

        return response("\xEF\xBB\xBF" . $html, 200, [
            'Content-Type' => 'application/msword; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    public function downloadAttachment(int $id, int $index)
    {
        $this->authorize('view_staff_request_list');

        $staffRequest = $this->findAuthorizedOrFail($id);
        $files = (array) ($staffRequest->attachment_files ?? []);

        if (! isset($files[$index]) || empty($files[$index]['path']) || ! Storage::exists($files[$index]['path'])) {
            abort(404, 'Attachment not found.');
        }

        $file = $files[$index];
        $absolutePath = Storage::path($file['path']);
        $originalName = $file['original_name'] ?? basename($absolutePath);

        return response()->download($absolutePath, $originalName);
    }

    public function delete(Request $request, int $id)
    {
        $this->authorize('delete_staff_request');

        try {
            $staffRequest = StaffRequest::find($id);
            if (! $staffRequest) {
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json([
                        'status' => false,
                        'message' => 'រកមិនឃើញបែបបទស្នើសុំនេះឡើយ (Request not found).',
                    ], 404);
                }
                return redirect()->route('admin.staff-requests.index')->with('danger', 'Request not found.');
            }

            $staffRequest->delete();

            $message = 'បែបបទស្នើសុំត្រូវបានលុបដោយជោគជ័យ (Request deleted successfully).';
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => true,
                    'message' => $message,
                ]);
            }

            return redirect()->route('admin.staff-requests.index')->with('success', $message);
        } catch (Exception $exception) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => false,
                    'message' => $exception->getMessage(),
                ], 500);
            }
            return redirect()->back()->with('danger', $exception->getMessage());
        }
    }

    private function validateRequest(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'request_number' => [
                'required',
                'string',
                'max:50',
                Rule::unique('staff_requests', 'request_number')->ignore($ignoreId),
            ],
            'request_date' => ['required', 'date'],
            'branch_id' => ['nullable', 'integer'],
            'location_name' => ['nullable', 'string', 'max:191'],

            'employee_id' => ['nullable', 'integer'],
            'employee_name' => ['required', 'string', 'max:191'],
            'employee_code' => ['nullable', 'string', 'max:100'],
            'position_name' => ['nullable', 'string', 'max:191'],
            'department_id' => ['nullable', 'integer'],
            'department_name' => ['nullable', 'string', 'max:191'],
            'dept_head_name' => ['nullable', 'string', 'max:191'],
            'phone' => ['nullable', 'string', 'max:50'],

            'request_types' => ['required', 'array', 'min:1'],
            'request_types.*' => ['string', Rule::in(array_keys(StaffRequest::REQUEST_TYPES))],
            'other_request_type' => ['nullable', 'string', 'max:255'],

            'period_label' => ['nullable', 'string', 'max:191'],
            'received_amount' => ['nullable', 'numeric', 'min:0'],
            'requested_amount' => ['nullable', 'numeric', 'min:0'],
            'shortage_amount' => ['nullable', 'numeric', 'min:0'],

            'budget_reasons' => ['nullable', 'array'],
            'budget_reasons.*' => ['string', Rule::in(array_keys(StaffRequest::BUDGET_REASONS))],
            'other_budget_reason' => ['nullable', 'string', 'max:255'],
            'budget_needed_date' => ['nullable', 'date'],
            'payout_method' => ['nullable', Rule::in(array_keys(StaffRequest::PAYOUT_METHODS))],
            'budget_items' => ['nullable', 'array'],
            'budget_items.*.description' => ['nullable', 'string', 'max:255'],
            'budget_items.*.qty' => ['nullable', 'numeric', 'min:0'],
            'budget_items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'budget_total_amount' => ['nullable', 'numeric', 'min:0'],

            'reason_explanation' => ['nullable', 'string', 'max:3000'],
            'additional_info' => ['nullable', 'string', 'max:3000'],

            'attachment_types' => ['nullable', 'array'],
            'attachment_types.*' => ['string', Rule::in(array_keys(StaffRequest::ATTACHMENT_TYPES))],
            'other_attachment_type' => ['nullable', 'string', 'max:255'],
            'attachments' => ['nullable', 'array'],
            'attachments.*' => ['file', 'max:10240'],
            'requester_confirmed' => ['nullable', 'boolean'],
            'requester_signature' => ['nullable', 'string', 'max:191'],
            'requester_signed_at' => ['nullable', 'date'],

            'dept_head_status' => ['nullable', Rule::in(array_keys(StaffRequest::DEPT_HEAD_STATUSES))],
            'dept_head_comment' => ['nullable', 'string', 'max:2000'],
            'dept_head_reviewer_name' => ['nullable', 'string', 'max:191'],
            'dept_head_signature' => ['nullable', 'string', 'max:191'],
            'dept_head_signed_at' => ['nullable', 'date'],

            'hr_verify_status' => ['nullable', Rule::in(array_keys(StaffRequest::HR_VERIFY_STATUSES))],
            'adjusted_amount' => ['nullable', 'numeric', 'min:0'],
            'hr_verify_result' => ['nullable', 'string', 'max:2000'],
            'hr_verifier_name' => ['nullable', 'string', 'max:191'],
            'hr_verifier_signature' => ['nullable', 'string', 'max:191'],
            'hr_verified_at' => ['nullable', 'date'],

            'approval_status' => ['nullable', Rule::in(array_keys(StaffRequest::APPROVAL_STATUSES))],
            'approved_amount' => ['nullable', 'numeric', 'min:0'],
            'approval_reason' => ['nullable', 'string', 'max:2000'],
            'approver_name' => ['nullable', 'string', 'max:191'],
            'approver_position' => ['nullable', 'string', 'max:191'],
            'approver_signature' => ['nullable', 'string', 'max:191'],
            'approved_at' => ['nullable', 'date'],

            'execution_actions' => ['nullable', 'array'],
            'execution_actions.*' => ['string', Rule::in(array_keys(StaffRequest::EXECUTION_ACTIONS))],
            'executed_at' => ['nullable', 'date'],
            'transaction_reference' => ['nullable', 'string', 'max:191'],
            'payee_name' => ['nullable', 'string', 'max:191'],
            'payee_signature' => ['nullable', 'string', 'max:191'],
            'status' => ['nullable', Rule::in(array_keys(StaffRequest::STATUS_OPTIONS))],
        ]);
    }

    private function preparePersistencePayload(Request $request, array $validated): array
    {
        $branchId = ! empty($validated['branch_id']) ? (int) $validated['branch_id'] : null;
        $departmentId = ! empty($validated['department_id']) ? (int) $validated['department_id'] : null;

        $locationName = trim((string) ($validated['location_name'] ?? ''));
        if ($locationName === '' && $branchId) {
            $locationName = (string) (Branch::where('id', $branchId)->value('name') ?? '');
        }

        $departmentName = trim((string) ($validated['department_name'] ?? ''));
        if ($departmentName === '' && $departmentId) {
            $departmentName = (string) (Department::where('id', $departmentId)->value('dept_name') ?? '');
        }

        // Clean budget items and compute total
        $rawItems = (array) ($request->input('budget_items', []));
        $cleanItems = [];
        $itemsSum = 0.0;
        foreach ($rawItems as $item) {
            $desc = trim((string) ($item['description'] ?? ''));
            $qty = isset($item['qty']) && $item['qty'] !== '' ? (float) $item['qty'] : null;
            $unitPrice = isset($item['unit_price']) && $item['unit_price'] !== '' ? (float) $item['unit_price'] : null;
            if ($desc === '' && $qty === null && $unitPrice === null) {
                continue;
            }
            $rowTotal = ($qty !== null && $unitPrice !== null) ? round($qty * $unitPrice, 2) : ($unitPrice !== null ? round($unitPrice, 2) : 0.0);
            $itemsSum += $rowTotal;
            $cleanItems[] = [
                'description' => $desc,
                'qty' => $qty,
                'unit_price' => $unitPrice,
                'total' => $rowTotal,
            ];
        }

        $budgetTotal = isset($validated['budget_total_amount']) && $validated['budget_total_amount'] !== null && $validated['budget_total_amount'] !== ''
            ? round((float) $validated['budget_total_amount'], 2)
            : ($itemsSum > 0 ? round($itemsSum, 2) : null);

        $data = $validated;
        unset($data['attachments']);

        $data['branch_id'] = $branchId;
        $data['department_id'] = $departmentId;
        $data['employee_id'] = ! empty($validated['employee_id']) ? (int) $validated['employee_id'] : null;
        $data['location_name'] = $locationName ?: null;
        $data['department_name'] = $departmentName ?: null;
        $data['request_types'] = array_values(array_unique(array_filter((array) ($validated['request_types'] ?? []))));
        $data['budget_reasons'] = array_values(array_unique(array_filter((array) ($validated['budget_reasons'] ?? []))));
        $data['attachment_types'] = array_values(array_unique(array_filter((array) ($validated['attachment_types'] ?? []))));
        $data['execution_actions'] = array_values(array_unique(array_filter((array) ($validated['execution_actions'] ?? []))));
        $data['budget_items'] = ! empty($cleanItems) ? $cleanItems : null;
        $data['budget_total_amount'] = $budgetTotal;
        $data['requester_confirmed'] = $request->boolean('requester_confirmed', true);
        $data['status'] = $this->resolveFinalStatus($validated);

        return $data;
    }

    private function resolveFinalStatus(array $input, string $fallback = StaffRequest::STATUS_PENDING): string
    {
        $explicit = $input['status'] ?? null;
        $approvalStatus = $input['approval_status'] ?? null;
        $executionActions = (array) ($input['execution_actions'] ?? []);

        if ($explicit && in_array($explicit, [StaffRequest::STATUS_COMPLETED, StaffRequest::STATUS_REJECTED, StaffRequest::STATUS_PENDING], true)) {
            if ($approvalStatus === 'rejected' && $explicit === StaffRequest::STATUS_PENDING) {
                return StaffRequest::STATUS_REJECTED;
            }
            return $explicit;
        }

        if ($approvalStatus === 'rejected') {
            return StaffRequest::STATUS_REJECTED;
        }

        if (in_array('paid_disbursed', $executionActions, true) || in_array('adjusted_in_system', $executionActions, true)) {
            if (in_array($approvalStatus, ['approved', 'partial_approved'], true)) {
                return StaffRequest::STATUS_COMPLETED;
            }
        }

        return $fallback;
    }

    private function handleFileUploads(Request $request, array $existingFiles): array
    {
        if (! $request->hasFile('attachments')) {
            return $existingFiles;
        }

        foreach ((array) $request->file('attachments') as $uploadedFile) {
            if (! $uploadedFile || ! $uploadedFile->isValid()) {
                continue;
            }
            $ext = $uploadedFile->getClientOriginalExtension();
            $storedName = Str::uuid()->toString() . ($ext ? '.' . $ext : '');
            $path = $uploadedFile->storeAs('staff_requests', $storedName);
            $existingFiles[] = [
                'path' => $path,
                'original_name' => $uploadedFile->getClientOriginalName(),
                'mime' => $uploadedFile->getClientMimeType(),
                'size' => $uploadedFile->getSize(),
                'uploaded_at' => now()->toDateTimeString(),
            ];
        }

        return $existingFiles;
    }

    private function formLookups(): array
    {
        $branches = Schema::hasTable('branches')
            ? Branch::orderBy('name')->get(['id', 'name'])
            : collect();

        $departments = Schema::hasTable('departments')
            ? Department::with('departmentHead:id,name')->orderBy('dept_name')->get(['id', 'dept_name', 'branch_id', 'dept_head_id'])
            : collect();

        $employees = Schema::hasTable('users')
            ? User::query()
                ->with(['branch:id,name', 'department.departmentHead:id,name', 'post:id,post_name'])
                ->where('is_active', 1)
                ->orderBy('name')
                ->get(['id', 'name', 'employee_code', 'phone', 'branch_id', 'department_id', 'post_id'])
            : collect();

        return compact('branches', 'departments', 'employees');
    }

    private function applyBranchVisibilityScope($query): void
    {
        if (! auth('admin')->check() && auth()->check() && ! AppHelper::canAccessAllBranches()) {
            $branchIds = AppHelper::accessibleBranchIds();
            if (! empty($branchIds)) {
                $query->whereIn('branch_id', $branchIds);
            }
        }
    }

    private function findAuthorizedOrFail(int $id): StaffRequest
    {
        $query = StaffRequest::query()->with(['branch:id,name', 'department:id,dept_name', 'employee:id,name,employee_code']);
        $this->applyBranchVisibilityScope($query);
        return $query->findOrFail($id);
    }

    private function currentActorId(): ?int
    {
        return Auth::guard('admin')->id() ?? Auth::id();
    }

    private function safeReturnTo(?string $url): ?string
    {
        if (! $url) {
            return null;
        }
        $trimmed = trim($url);
        if (str_starts_with($trimmed, '/')) {
            return $trimmed;
        }
        $appHost = parse_url(url('/'), PHP_URL_HOST);
        $targetHost = parse_url($trimmed, PHP_URL_HOST);
        if ($targetHost && $appHost && strcasecmp($targetHost, $appHost) === 0) {
            return $trimmed;
        }
        return null;
    }
}
