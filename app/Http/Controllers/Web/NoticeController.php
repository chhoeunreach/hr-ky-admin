<?php

namespace App\Http\Controllers\Web;

use App\Helpers\AppHelper;
use App\Helpers\SMPush\SMPushHelper;
use App\Http\Controllers\Controller;
use App\Repositories\BranchRepository;
use App\Repositories\CompanyRepository;
use App\Repositories\UserRepository;
use App\Models\Department;
use App\Models\OfficeTime;
use App\Requests\Notice\NoticeRequest;
use App\Services\Notice\NoticeService;
use App\Traits\CustomAuthorizesRequests;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class NoticeController extends Controller
{
    use CustomAuthorizesRequests;

    private $view = 'admin.notice.';


    public function __construct(protected CompanyRepository $companyRepo,
                                protected UserRepository    $userRepo,
                                protected NoticeService     $noticeService,
                                protected BranchRepository  $branchRepository)
    {
    }

    public function index(Request $request)
    {
        $this->authorize('list_notice');
        try {
            $filterParameters = [
                'notice_receiver' => $request->notice_receiver ?? null,
                'publish_date_from' => $request->publish_date_from ?? null,
                'publish_date_to' => $request->publish_date_to ?? null,
                'branch_id' => $request->branch_id ?? null,
                'is_active' => $request->input('is_active'),
                'search' => $request->input('search'),
                'sort' => $request->input('sort', 'published'),
                'direction' => $request->input('direction', 'desc'),
                'per_page' => in_array((string) $request->input('per_page'), ['25', '50', '100', '200', 'all'], true) ? (string) $request->input('per_page') : '25',
            ];

            if(!auth('admin')->check() && auth()->check() && !AppHelper::canAccessAllBranches()){
                $filterParameters['branch_id'] = AppHelper::employeeBranchFilter($request->input('branch_id'));
            }


            $select = ['*'];
            $hasNoticeDepartments = Schema::hasTable('notice_departments');
            $with = ['noticeReceiversDetail.employee:id,name', 'branch:id,name', 'branches:id,name', 'officeTime:id,shift'];
            if ($hasNoticeDepartments) $with[] = 'departments:id,dept_name';
            $notices = $this->noticeService->getAllCompanyNotices($filterParameters, $select, $with);

            $with = ['branches:id,name,company_id'];
            $select = ['id', 'name'];
            $companyDetail = $this->companyRepo->getCompanyDetail($select, $with);
            return view($this->view . 'index', compact('notices', 'filterParameters','companyDetail', 'hasNoticeDepartments'));
        } catch (Exception $exception) {
            Log::error('Notice index failed to load.', [
                'exception' => $exception,
                'user_id' => auth('admin')->id() ?? auth()->id(),
            ]);
            return redirect()->back()->with('danger', $exception->getMessage());
        }
    }

    public function create()
    {
        $this->authorize('create_notice');
        try {

            $with = ['branches:id,name,company_id'];
            $select = ['id', 'name'];
            $companyDetail = $this->companyRepo->getCompanyDetail($select, $with);
            $hasNoticeDepartments = Schema::hasTable('notice_departments');
            $departments = Department::where('company_id', AppHelper::getAuthUserCompanyId())->where('is_active', 1)->orderBy('dept_name')->get(['id', 'dept_name', 'branch_id'])->unique('id')->values();
            $officeTimes = OfficeTime::where('company_id', AppHelper::getAuthUserCompanyId())->where('is_active', 1)->orderBy('opening_time')->get(['id', 'shift', 'opening_time', 'closing_time', 'branch_id']);
            return view($this->view . 'create',
                compact('companyDetail', 'departments', 'officeTimes', 'hasNoticeDepartments')
            );
        } catch (Exception $exception) {
            return redirect()->back()->with('danger', $exception->getMessage());
        }
    }


    public function store(NoticeRequest $request)
    {
        $this->authorize('create_notice');
        try {
            $validatedData = $request->validated();
            DB::beginTransaction();
            $notice = $this->noticeService->store($validatedData);
            DB::commit();
            if ($notice && $request->boolean('send_work_alert')) {
                $userIds = $this->getUserIdsForNoticeNotification($validatedData['receiver']);
                $noticeId = is_object($notice) ? $notice->id : ($notice['id'] ?? null);
                $this->sendNoticeNotification(
                    ucfirst($validatedData['title']),
                    $this->plainNoticeDescription(is_object($notice) ? $notice->description : ($notice['description'] ?? $validatedData['description']), $validatedData['title']),
                    $userIds,
                    $noticeId
                );
            }
            $message = $request->boolean('send_work_alert') ? __('message.notice_create_sent') : __('index.data_created_successfully');
            if ($request->expectsJson()) return response()->json(['message' => $message, 'id' => $notice->id], 201);
            return redirect()->back()->with('success', $message);
        } catch (Exception $e) {
            DB::rollBack();
            if ($request->expectsJson()) return response()->json(['message' => $e->getMessage()], 422);
            return redirect()->back()->with('danger', $e->getMessage())->withInput();
        }
    }

    private function getUserIdsForNoticeNotification($validatedData)
    {
        try {
            $userIds = [];
            foreach ($validatedData as $key => $value) {
                $userIds[] = is_array($value) ? ($value['notice_receiver_id'] ?? null) : ($value->notice_receiver_id ?? null);
            }
            return array_values(array_filter($userIds));
        } catch (Exception $ex) {
            return [];
        }
    }

    private function sendNoticeNotification($title, $description, $userIds, $id = null)
    {
        SMPushHelper::sendNoticeNotification($title, $description, $userIds, false, $id ?? '');

        try {
            if (!empty($userIds)) {
                $notificationData = [
                    'title' => $title,
                    'type' => 'notice',
                    'description' => $description,
                    'notification_for_id' => $id,
                    'company_id' => AppHelper::getAuthUserCompanyId(),
                    'is_active' => 1,
                ];
                $notification = \App\Models\Notification::create($notificationData);
                if ($notification) {
                    $userNotifications = [];
                    foreach ($userIds as $userId) {
                        $userNotifications[] = [
                            'notification_id' => $notification->id,
                            'user_id' => $userId,
                            'is_seen' => 0,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                    }
                    \Illuminate\Support\Facades\DB::table('user_notifications')->insert($userNotifications);
                }
            }
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::warning('Notice in-app notification error: ' . $e->getMessage());
        }
    }

    public function show($id)
    {
        try {
            $this->authorize('show_notice');
            $select = ['description', 'title'];
            $notice = $this->noticeService->findOrFailNoticeDetailById($id, $select);
            $notice->title = ucfirst($notice->title);
            return response()->json([
                'data' => $notice,
            ]);
        } catch (Exception $exception) {
            return redirect()->back()->with('danger', $exception->getMessage());
        }
    }

    private function plainNoticeDescription($description, $fallbackTitle): string
    {
        $plainDescription = trim(html_entity_decode(removeHtmlTags((string) $description), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

        return $plainDescription !== '' ? $plainDescription : __('index.notice') . ': ' . ucfirst((string) $fallbackTitle);
    }

    public function uploadDescriptionImage(Request $request)
    {
        if (!auth('admin')->check() && auth()->check()) {
            abort_unless(
                auth()->user()->can('create_notice') || auth()->user()->can('edit_notice'),
                403
            );
        }

        $validated = $request->validate([
            'file' => 'required|image|mimes:jpg,jpeg,png,gif,webp|max:5120',
        ]);

        $path = $validated['file']->store('notices', 'public');

        return response()->json([
            'location' => Storage::disk('public')->url($path),
        ]);
    }

    public function edit($id)
    {
        $this->authorize('edit_notice');
        try {
            $hasNoticeDepartments = Schema::hasTable('notice_departments');
            $with = ['noticeReceiversDetail', 'branches:id,name'];
            if ($hasNoticeDepartments) $with[] = 'departments:id,dept_name';
            $selectNotice = ['*'];
            $noticeDetail = $this->noticeService->findOrFailNoticeDetailById($id, $selectNotice, $with);
            $receiverUserIds = [];
            foreach ($noticeDetail->noticeReceiversDetail as $key => $value) {
                $receiverUserIds[] = $value->notice_receiver_id;
            }


            $with = ['branches:id,name,company_id'];
            $select = ['id', 'name'];
            $companyDetail = $this->companyRepo->getCompanyDetail($select, $with);
            $departments = Department::where('company_id', AppHelper::getAuthUserCompanyId())->where('is_active', 1)->orderBy('dept_name')->get(['id', 'dept_name', 'branch_id'])->unique('id')->values();
            $officeTimes = OfficeTime::where('company_id', AppHelper::getAuthUserCompanyId())->where('is_active', 1)->orderBy('opening_time')->get(['id', 'shift', 'opening_time', 'closing_time', 'branch_id']);

            return view($this->view . 'edit', compact('noticeDetail', 'receiverUserIds','companyDetail', 'departments', 'officeTimes', 'hasNoticeDepartments'));
        } catch (Exception $exception) {
            return redirect()->back()->with('danger', $exception->getMessage());
        }
    }

    public function update(NoticeRequest $request, $id)
    {
        $this->authorize('edit_notice');
        try {
            $validatedData = $request->validated();
            $noticeDetail = $this->noticeService->findOrFailNoticeDetailById($id);
            DB::beginTransaction();
            $updateNotice = $this->noticeService->update($noticeDetail, $validatedData);
            DB::commit();
            if ($updateNotice && $request->boolean('send_work_alert')) {
                $userIds = $this->getUserIdsForNoticeNotification($validatedData['receiver']);
                $this->sendNoticeNotification(
                    ucfirst($validatedData['title']),
                    $this->plainNoticeDescription($validatedData['description'], $validatedData['title']),
                    $userIds,
                    $id
                );
            }
            $message = $request->boolean('send_work_alert') ? __('message.notice_update_sent') : __('index.updated_successfully');
            if ($request->expectsJson()) return response()->json(['message' => $message, 'id' => $id]);
            return redirect()->back()->with('success', $message);
        } catch (Exception $exception) {
            DB::rollBack();
            if ($request->expectsJson()) return response()->json(['message' => $exception->getMessage()], 422);
            return redirect()->back()->with('danger', $exception->getMessage())
                ->withInput();
        }
    }

    public function toggleStatus($id)
    {
        $this->authorize('edit_notice');
        try {
            DB::beginTransaction();
            $this->noticeService->changeNoticeStatus($id);
            DB::commit();
            return redirect()->back()->with('success', __('message.notice_status_changed'));
        } catch (Exception $exception) {
            DB::rollBack();
            return redirect()->back()->with('danger', $exception->getMessage());
        }
    }

    public function delete($id)
    {
        $this->authorize('delete_notice');
        try {
            DB::beginTransaction();
            $this->noticeService->deleteNotice($id);
            DB::commit();
            return redirect()->back()->with('success', __('message.notice_deleted'));
        } catch (Exception $exception) {
            DB::rollBack();
            return redirect()->back()->with('danger', $exception->getMessage());
        }
    }

    public function sendNotice($noticeId)
    {
        $this->authorize('send_notice');
        try {
            $with = ['noticeReceiversDetail', 'branches:id,name'];
            $select = ['*'];
            $noticeDetail = $this->noticeService->findOrFailNoticeDetailById($noticeId, $select, $with);
            $userIds = $this->getUserIdsForNoticeNotification($noticeDetail->noticeReceiversDetail);
            $this->sendNoticeNotification(
                ucfirst($noticeDetail->title),
                $this->plainNoticeDescription($noticeDetail->description, $noticeDetail->title),
                $userIds,
                $noticeDetail->id
            );
            DB::beginTransaction();
            $validatedData['is_active'] = 1;
            $validatedData['notice_publish_date'] = Carbon::now()->format('Y-m-d H:i:s');
            $this->noticeService->updatePublishDateAndStatus($noticeDetail, $validatedData);
            DB::commit();
            return redirect()->back()->with('success', __('message.notice_sent'));
        } catch (Exception $exception) {
            DB::rollBack();
            return redirect()->back()->with('danger', $exception->getFile());
        }
    }

}
