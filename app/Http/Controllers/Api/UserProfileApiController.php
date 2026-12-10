<?php

namespace App\Http\Controllers\Api;

use App\Enum\EmployeeAttendanceTypeEnum;
use App\Events\LocationUpdated;
use App\Helpers\AppHelper;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Branch;
use App\Models\ChatConversation;
use App\Models\Company;
use App\Models\DCardEmployee;
use App\Models\User;
use App\Models\UserLocation;
use App\Repositories\BranchRepository;
use App\Repositories\CompanyRepository;
use App\Repositories\UserRepository;
use App\Requests\User\Api\UserChangePasswordRequest;
use App\Requests\User\Api\UserProfileUpdateApiRequest;
use App\Resources\award\AwardCollection;
use App\Resources\User\CompanyResource;
use App\Resources\User\EmployeeDetailResource;
use App\Resources\User\UserResource;
use App\Services\Attendance\AttendanceService;
use App\Services\Attendance\PresenceService;
use App\Services\AwardManagement\AwardService;
use App\Traits\CustomAuthorizesRequests;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Enum;


class UserProfileApiController extends Controller
{
    use CustomAuthorizesRequests;

    public function __construct(protected UserRepository $userRepo,
                                protected CompanyRepository $companyRepo,
                                protected AttendanceService $attendanceService,
                                protected BranchRepository $branchRepository,
                                protected AwardService $awardService
    )
    {}

    public function userProfileDetail(): JsonResponse
    {
        try {
            $this->authorize('view_profile');
            $with = [
                'branch:id,name',
                'company:id,name',
                'post:id,post_name',
                'department:id,dept_name',
                'role:id,name',
                'accountDetail'
            ];
            $select = ['users.*', 'branch_id', 'company_id', 'department_id', 'post_id', 'role_id'];
            $user = $this->userRepo->findUserDetailById(getAuthUserCode(), $select, $with);
            $userDetail = new UserResource($user);
            return AppHelper::sendSuccessResponse(__('index.data_found'), $userDetail);
        } catch (Exception $exception) {
            return AppHelper::sendErrorResponse($exception->getMessage(), 400);
        }
    }

    public function dCardProfile(): JsonResponse
    {
        try {
            $with = [
                'branch:id,name,logo,payment_qr_codes',
                'company:id,name,logo,address,phone,website_url',
                'post:id,post_name',
                'department:id,dept_name',
            ];
            $select = ['users.*', 'branch_id', 'company_id', 'department_id', 'post_id'];
            $user = $this->userRepo->findUserDetailById(getAuthUserCode(), $select, $with);
            $card = $this->transformUserDCard($user);

            if (Schema::hasTable('d_card_employees') && ! empty($card['employee_code'])) {
                $override = $this->findDCardOverride($user, $card);
                if ($override) {
                    $card = $this->mergeDCardOverride($card, $override);
                }
            }

            return AppHelper::sendSuccessResponse(__('index.data_found'), $card);
        } catch (Exception $exception) {
            return AppHelper::sendErrorResponse($exception->getMessage(), 400);
        }
    }

    public function changePassword(UserChangePasswordRequest $request): JsonResponse
    {
        try {
            $this->authorize('allow_change_password');
            $validatedData = $request->validated();
            $userDetail = $this->userRepo->findUserDetailById(getAuthUserCode());
            if(in_array($userDetail->username, User::DEMO_USERS_USERNAME)){
                throw new Exception(__('index.demo_version'),400);
            }
            if (!Hash::check($validatedData['current_password'], $userDetail->password)) {
                throw new Exception(__('index.incorrect_current_password'), 403);
            }
            if (Hash::check($validatedData['new_password'],$userDetail->password )) {
                throw new Exception(__('index.new_password_same_as_old'), 400);
            }
            DB::beginTransaction();
            $this->userRepo->changePassword($userDetail, $validatedData['new_password']);
            DB::commit();
            return AppHelper::sendSuccessResponse(__('index.password_changed'));
        } catch (Exception $exception) {
            DB::rollBack();
            return AppHelper::sendErrorResponse($exception->getMessage(), 400);
        }
    }

    public function updateUserProfile(UserProfileUpdateApiRequest $request): JsonResponse
    {
        try {
            $this->authorize('update_profile');
            $validatedData = $request->validated();
            $userDetail = $this->userRepo->findUserDetailById(getAuthUserCode());
            if(in_array($userDetail->username, User::DEMO_USERS_USERNAME)){
                throw new Exception(__('index.demo_version'),400);
            }
            if (!$userDetail) {
                throw new Exception(__('index.user_not_found'), 404);
            }
            DB::beginTransaction();
                $this->userRepo->update($userDetail, $validatedData);
            DB::commit();
            return AppHelper::sendSuccessResponse(__('index.profile_updated'),new UserResource($userDetail));
        } catch (Exception $exception) {
            DB::rollBack();
            return AppHelper::sendErrorResponse($exception->getMessage(), 400);
        }
    }

    public function findEmployeeDetailById($userId)
    {
        try {
            $this->authorize('show_profile_detail');
            $with = ['branch:id,name', 'company:id,name', 'post:id,post_name', 'department:id,dept_name'];
            $select = ['users.*', 'branch_id', 'company_id', 'department_id', 'post_id'];
            $employee =[];
            $employee = $this->userRepo->findUserDetailById($userId, $select, $with);

            $employeeDetail = new EmployeeDetailResource($employee);

            $awardList = $this->awardService->getEmployeeAward($userId,5, ['*'],['employee:id,name,avatar', 'type:id,title'], 1);

            // Wrap the employee details in a resource and attach the awards
            $employeeDetail = (new EmployeeDetailResource($employee))->additional(['awards' => new AwardCollection($awardList)]);

            return AppHelper::sendSuccessResponse(__('index.data_found'), $employeeDetail);
        } catch (Exception $exception) {
            return AppHelper::sendErrorResponse($exception->getMessage(), 400);
        }
    }

    public function getTeamSheetOfCompany()
    {
        try {
            $this->authorize('list_team_sheet');
            $data = [];

            $select = ['id', 'name'];
            $with = [
                'employee.branch:id,name',
                'employee.department:id,dept_name',
                'employee.post:id,post_name',
                'employee.role:id,name,slug',
            ];
//            $updateOnline = $this->updateOnlineStatusBasedOnTodayAttendance();
//            if($updateOnline){
                $companyWithEmployee = $this->companyRepo
                    ->findOrFailCompanyDetailById(AppHelper::getAuthUserCompanyId(), $select, $with);
                $companyDetail = (new CompanyResource($companyWithEmployee))->toArray(request());
                $companyDetail['employee'] = array_values(array_merge(
                    $companyDetail['employee'],
                    $this->getAdminDirectoryEntries(auth()->id())
                ));

                $branches = $this->branchRepository->getBranchesWithDepartments();
                $data = [
                    'companyDetail'=> $companyDetail,
                    'branches' => $branches
                ];

//            }
            return AppHelper::sendSuccessResponse(__('index.data_found'), $data);

        } catch (Exception $exception) {
            return AppHelper::sendErrorResponse($exception->getMessage(), 400);
        }
    }

    private function transformUserDCard(User $user): array
    {
        $companyWebsite = $user->company?->website_url ?: 'https://www.kneayerng.com';
        $telegramUrl = 'https://t.me/kneayerng';
        $employeeFullName = $this->employeeFullName($user);
        $companyLogoUrl = $user->company?->logo
            ? asset(Company::UPLOAD_PATH . $user->company->logo)
            : asset('assets/images/img.png');
        $branchLogoUrl = Schema::hasColumn('branches', 'logo') && $user->branch?->logo
            ? asset(Branch::UPLOAD_PATH . $user->branch->logo)
            : null;
        $paymentQrCodes = collect(Schema::hasColumn('branches', 'payment_qr_codes') ? ($user->branch?->payment_qr_codes ?? []) : [])
            ->map(fn ($qrCode) => [
                'payment_name' => $qrCode['payment_name'] ?? '',
                'qr_code_url' => ! empty($qrCode['qr_code'])
                    ? asset(Branch::UPLOAD_PATH . $qrCode['qr_code'])
                    : null,
                'payment_link' => $qrCode['payment_link'] ?? '',
                'link' => $qrCode['payment_link'] ?? '',
            ])
            ->filter(fn ($qrCode) => $qrCode['payment_name'] && $qrCode['qr_code_url'])
            ->values()
            ->all();

        return [
            'id' => 'user-' . $user->id,
            'record_id' => $user->id,
            'source' => 'user',
            'employee_code' => $user->employee_code ?: sprintf('KY-%05d', $user->id),
            'name' => $employeeFullName,
            'fullname' => $employeeFullName,
            'name_khmer' => $employeeFullName,
            'english_name' => $user->english_name,
            'name_english' => $user->english_name,
            'position_khmer' => $user->post?->post_name,
            'position_english' => $user->post?->post_name,
            'post' => $user->post?->post_name,
            'department' => $user->department?->dept_name,
            'department_name' => $user->department?->dept_name,
            'branch' => $user->branch?->name,
            'branchName' => $user->branch?->name,
            'joining_date' => $this->dateForCard($user->joining_date),
            'emergency_contact' => '',
            'blood_type' => '',
            'khqr_account_id' => '',
            'phone' => $user->phone,
            'phone_number' => $user->phone,
            'email' => $user->email,
            'photo_url' => $user->avatar
                ? asset(User::AVATAR_UPLOAD_PATH . $user->avatar)
                : asset('assets/images/img.png'),
            'profile_photo_url' => $user->avatar
                ? asset(User::AVATAR_UPLOAD_PATH . $user->avatar)
                : asset('assets/images/img.png'),
            'branch_name' => $user->branch?->name,
            'branch_logo_url' => $branchLogoUrl ?: $companyLogoUrl,
            'branchLogoUrl' => $branchLogoUrl ?: $companyLogoUrl,
            'company_logo_url' => $companyLogoUrl,
            'companyLogoUrl' => $companyLogoUrl,
            'company' => $user->company?->name,
            'company_address' => $user->company?->address,
            'company_phone' => $user->company?->phone,
            'company_website' => $companyWebsite,
            'payment_qr_codes' => $paymentQrCodes,
            'website_qr_data' => $companyWebsite,
            'telegram_qr_data' => $telegramUrl,
            'website_qr_url' => $this->qrCodeUrl($companyWebsite),
            'telegram_qr_url' => $this->qrCodeUrl($telegramUrl),
        ];
    }

    private function mergeDCardOverride(array $card, DCardEmployee $override): array
    {
        $post = ($override->position_khmer ?: $override->position_english) ?: null;
        $overridePhotoUrl = $this->publicUrl($override->profile_photo_url);
        $branchLogoUrl = $this->branchLogoUrl($override->branch)
            ?: ($card['branch_logo_url'] ?? null)
            ?: ($card['company_logo_url'] ?? null);

        return [
            ...$card,
            'd_card_record_id' => $override->id,
            'employee_code' => $card['employee_code'],
            'name' => $card['fullname'] ?? $card['name'],
            'name_khmer' => $card['fullname'] ?? ($card['name_khmer'] ?? $card['name']),
            'english_name' => $override->name_english ?: $card['english_name'],
            'name_english' => $override->name_english ?: ($card['name_english'] ?? $card['english_name']),
            'position_khmer' => $override->position_khmer ?: $card['position_khmer'],
            'position_english' => $override->position_english ?: $card['position_english'],
            'post' => $post ?: $card['post'],
            'department' => $override->department ?: $card['department'],
            'department_name' => $override->department ?: ($card['department_name'] ?? $card['department']),
            'branch' => $override->branch ?: $card['branch'],
            'branchName' => $override->branch ?: ($card['branchName'] ?? $card['branch']),
            'joining_date' => $this->dateForCard($override->joining_date) ?: $card['joining_date'],
            'emergency_contact' => $override->emergency_contact ?: $card['emergency_contact'],
            'blood_type' => $override->blood_type ?: $card['blood_type'],
            'khqr_account_id' => $override->khqr_account_id ?: $card['khqr_account_id'],
            'phone' => $override->phone ?: $card['phone'],
            'phone_number' => $override->phone ?: ($card['phone_number'] ?? $card['phone']),
            'email' => $override->email ?: $card['email'],
            'photo_url' => $overridePhotoUrl ?: $card['photo_url'],
            'profile_photo_url' => $overridePhotoUrl ?: ($card['profile_photo_url'] ?? $card['photo_url']),
            'branch_name' => $override->branch ?: ($card['branch_name'] ?? $card['branch']),
            'branch_logo_url' => $branchLogoUrl,
            'branchLogoUrl' => $branchLogoUrl,
        ];
    }

    private function findDCardOverride(User $user, array $card): ?DCardEmployee
    {
        $employeeCode = trim((string) ($user->employee_code ?: ($card['employee_code'] ?? '')));

        if ($employeeCode === '') {
            return null;
        }

        return DCardEmployee::where('employee_code', $employeeCode)->first();
    }

    private function employeeFullName(User $user): string
    {
        $fullname = $user->getAttribute('fullname');

        return filled($fullname) ? (string) $fullname : (string) $user->name;
    }

    private function dateForCard(mixed $date): ?string
    {
        if (empty($date)) {
            return null;
        }

        return \Illuminate\Support\Carbon::parse($date)->format('Y-m-d');
    }

    private function branchLogoUrl(?string $branchName): ?string
    {
        if (empty($branchName) || ! Schema::hasColumn('branches', 'logo')) {
            return null;
        }

        $cleanBranchName = trim($branchName);
        $logo = Branch::withoutGlobalScopes()
            ->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($cleanBranchName)])
            ->value('logo');

        return $logo ? asset(Branch::UPLOAD_PATH . $logo) : null;
    }

    private function publicUrl(?string $value): ?string
    {
        $cleanValue = trim((string) $value);
        if ($cleanValue === '') {
            return null;
        }

        if (preg_match('/^https?:\/\//i', $cleanValue)) {
            return $cleanValue;
        }

        return asset(ltrim($cleanValue, '/'));
    }

    private function qrCodeUrl(string $data): string
    {
        return 'https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=' . urlencode($data);
    }

    private function getAdminDirectoryEntries(?int $userId = null): array
    {
        $admins = Admin::query()
            ->where('is_active', 1)
            ->orderBy('name')
            ->get(['id', 'name', 'username', 'email', 'avatar']);

        $existingConversations = $userId
            ? ChatConversation::query()->where('user_id', $userId)->get()
            : collect();

        $conversationsByAdmin = $existingConversations->whereNotNull('admin_id')->keyBy('admin_id');
        $fallbackConversation = $existingConversations->first();
        $supportsPerAdmin = $this->supportsPerAdminConversation();

        return $admins->map(function (Admin $admin) use ($userId, $conversationsByAdmin, $fallbackConversation, $supportsPerAdmin) {
            $directoryId = 1000000 + (int) $admin->id;
            $conversation = $conversationsByAdmin->get($admin->id);

            if (!$conversation && !$supportsPerAdmin) {
                $conversation = $fallbackConversation;
            }

            return [
                'id' => $directoryId,
                'name' => $admin->name ?? 'Admin',
                'username' => $admin->username ?? 'admin',
                'email' => $admin->email ?? '',
                'phone' => '',
                'department' => 'Administration',
                'branch' => '',
                'post' => 'Admin',
                'avatar' => $admin->avatar
                    ? asset(Admin::AVATAR_UPLOAD_PATH . $admin->avatar)
                    : asset('assets/images/img.png'),
                'online_status' => '0',
                'role' => 'admin',
                'user_type' => 'admin',
                'is_admin' => '1',
                'admin' => '1',
                'directory_type' => 'admin',
                'source_id' => $admin->id,
                'conversation_id' => $userId
                    ? 'employee_admin_' . $userId . '_' . $admin->id
                    : null,
                'internal_conversation_id' => $conversation ? (string) $conversation->id : null,
                'admin_id' => $admin->id,
                'admin_username' => $admin->username,
                'chat_mode' => 'admin_thread',
            ];
        })->values()->all();
    }

    private function getOrCreateAdminConversation(int $userId, int $adminId): ChatConversation
    {
        if (!$this->supportsPerAdminConversation()) {
            return ChatConversation::firstOrCreate([
                'user_id' => $userId,
            ]);
        }
        try {
            return ChatConversation::firstOrCreate([
                'user_id' => $userId,
                'admin_id' => $adminId,
            ]);
        } catch (\Throwable $throwable) {
            return ChatConversation::firstOrCreate([
                'user_id' => $userId,
            ]);
        }
    }

    private function supportsPerAdminConversation(): bool
    {
        static $supportsPerAdminConversation = null;

        if ($supportsPerAdminConversation !== null) {
            return $supportsPerAdminConversation;
        }

        try {
            if (!Schema::hasColumn('chat_conversations', 'admin_id')) {
                return $supportsPerAdminConversation = false;
            }

            if (Schema::getConnection()->getDriverName() === 'mysql') {
                $indexes = collect(DB::select("SHOW INDEX FROM `chat_conversations` WHERE Key_name = 'chat_conversations_user_id_unique'"));
                if ($indexes->isNotEmpty()) {
                    return $supportsPerAdminConversation = false;
                }
            }

            $supportsPerAdminConversation = true;
        } catch (\Throwable $throwable) {
            $supportsPerAdminConversation = false;
        }

        return $supportsPerAdminConversation;
    }

    private function updateOnlineStatusBasedOnTodayAttendance()
    {
        $select = ['id'];
        $with = ['employee:id,online_status,company_id',
            'employee.employeeTodayAttendance'
        ];
        try {
            $companyWithEmployee = $this->companyRepo->findOrFailCompanyDetailById(AppHelper::getAuthUserCompanyId(), $select, $with);
            $employeeDetail = $companyWithEmployee?->employee;
            foreach ($employeeDetail as $key => $value){

                $user['user_id'] = $value->id;
                $user['online_status'] = $value->online_status;
                $user['check_in_at'] = $value->employeeTodayAttendance[0]?->check_in_at;
                $user['check_out_at'] = $value->employeeTodayAttendance[0]?->check_out_at;
                if(is_null($user['check_in_at']) && $user['online_status'] == 1){
                    $this->attendanceService->updateUserOnlineStatusToOffline($user['user_id']);
                }
            }
            return true;
        } catch (Exception $exception) {
            AppHelper::sendErrorResponse($exception->getMessage(), 400);
            return;
        }
    }

    public function decodeBase64($b64, $file_folder_name){
        try{
            $bin = base64_decode($b64);
            $size = getImageSizeFromString($bin);
            if (empty($size['mime']) || strpos($size['mime'], 'image/') !== 0) {
                throw new Exception(__('index.invalid_base64_image'));
            }
            $ext = substr($size['mime'], 6);
            if (!in_array($ext, ['png', 'gif', 'jpeg', 'jfif', 'jpg', 'jif'])) {
                return "default.jpeg";
            }
            $path = User::AVATAR_UPLOAD_PATH;
            $fileName = uniqid().$file_folder_name;
            $img_file = $path. '/' . $fileName.'.'.$ext;
            file_put_contents($img_file, $bin);
            return $fileName . '.' . $ext;
        }catch(Exception $e){
            return AppHelper::sendErrorResponse($e->getMessage(),$e->getCode());
        }

    }


    public function storeLocation(Request $request, PresenceService $presence)
    {
        try {

            $validator = Validator::make($request->all(), [
                'latitude' => ['required', 'numeric', 'between:-90,90'],
                'longitude' => ['required', 'numeric', 'between:-180,180'],
                'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
                'captured_at' => ['nullable', 'date'],
                'battery_level' => ['nullable', 'integer'],
                'device_name' => ['nullable', 'string', 'max:255'],
                'app_name' => ['nullable', 'string', 'max:255'],
                'app_version' => ['nullable', 'string', 'max:80'],
                'app_build' => ['nullable', 'string', 'max:80'],
                'device_model' => ['nullable', 'string', 'max:255'],
                'os_version' => ['nullable', 'string', 'max:120'],
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => __('index.validation_failed'),
                    'errors' => $validator->errors()->toArray()
                ],422);
            }
            $validatedData = $validator->validated();


            $userDetail = auth()->user();
            $report = [];
            if (isset($validatedData['captured_at'])) {
                $report = $presence->handlePing(
                    $userDetail,
                    (float) $validatedData['latitude'],
                    (float) $validatedData['longitude'],
                    isset($validatedData['accuracy']) ? (float) $validatedData['accuracy'] : null,
                    Carbon::parse($validatedData['captured_at'])->timezone(config('app.timezone')),
                );
                if (!$report['tracking']) {
                    return AppHelper::sendErrorResponse(__('employee_presence.required_work_window'), 403);
                }
                if (!$report['recorded']) {
                    return AppHelper::sendErrorResponse(__('employee_presence.outdated_gps'), 422);
                }
            } elseif (!$presence->configFor($userDetail)['tracking']) {
                return AppHelper::sendErrorResponse(__('employee_presence.required_work_window'), 403);
            }

            $validatedData['employee_id'] = $userDetail['id'];

            DB::beginTransaction();

            $this->userRepo->setEmployeeLocation($validatedData);

            $location = null;
            if (Schema::hasTable('user_locations') && Schema::hasColumn('user_locations', 'device_key')) {
                $rawUuid = (string) ($userDetail->uuid ?? '');
                $deviceName = $request->input('device_name')
                    ?: (str_contains($rawUuid, ':')
                        ? trim(explode(':', $rawUuid, 2)[0])
                        : ucfirst((string) ($userDetail->device_type ?? 'mobile')) . ' Device');

                $locationData = [
                    'device_type' => $userDetail->device_type,
                    'latitude' => $validatedData['latitude'],
                    'longitude' => $validatedData['longitude'],
                    'accuracy' => $request->input('accuracy', 0),
                    'battery_level' => $request->input('battery_level'),
                    'device_name' => $deviceName,
                ];

                foreach (['app_name', 'app_version', 'app_build', 'device_model', 'os_version'] as $col) {
                    if (Schema::hasColumn('user_locations', $col) && $request->filled($col)) {
                        $locationData[$col] = $request->input($col);
                    }
                }

                $location = UserLocation::updateOrCreate(
                    [
                        'user_id' => $userDetail->id,
                        'device_key' => hash('sha256', $rawUuid),
                    ],
                    $locationData
                )->fresh(['user:id,name,email,phone,avatar,branch_id,department_id']);
            }

            if ($location) {
                event(new LocationUpdated($location));
            }

            DB::commit();

            return AppHelper::sendSuccessResponse('Location successfully sent', [
                'presence_status' => $report['status'] ?? null,
                'location' => [
                    'latitude' => (float) $validatedData['latitude'],
                    'longitude' => (float) $validatedData['longitude'],
                    'updated_at' => now(),
                ],
            ]);
        } catch (Exception $exception) {
            DB::rollBack();
            return AppHelper::sendErrorResponse($exception->getMessage(), $exception->getCode());
        }
    }

    public function updateFcmToken(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'fcm_token' => ['required', 'string'],
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => __('index.validation_failed'),
                    'errors' => $validator->errors()->toArray()
                ], 422);
            }

            $userDetail = $this->userRepo->findUserDetailById(getAuthUserCode());
            $this->userRepo->updateUserFcmToken($userDetail, $validator->validated()['fcm_token']);

            return AppHelper::sendSuccessResponse('FCM token updated successfully', []);
        } catch (Exception $exception) {
            return AppHelper::sendErrorResponse($exception->getMessage(), 400);
        }
    }

}
