<?php

use App\Http\Controllers\Api\AdvanceSalaryApiController;
use App\Http\Controllers\Api\AssetAssignmentApiController;
use App\Http\Controllers\Api\AttendanceApiController;
use App\Http\Controllers\Api\AwardApiController;
use App\Http\Controllers\Api\ChatMediaController;
use App\Http\Controllers\Api\ComplaintApiController;
use App\Http\Controllers\Api\DashboardApiController;
use App\Http\Controllers\Api\EmployeePayrollApiController;
use App\Http\Controllers\Api\EmployeeChatApiController;
use App\Http\Controllers\Api\EmployeeProfileApiController;
use App\Http\Controllers\Api\EventApiController;
use App\Http\Controllers\Api\GroupChatController;
use App\Http\Controllers\Api\HolidayApiController;
use App\Http\Controllers\Api\HomeHighlightApiController;
use App\Http\Controllers\Api\BannerSlideshowApiController;
use App\Http\Controllers\Api\AppAppearanceApiController;
use App\Http\Controllers\Api\Kiosk\KioskApiController;
use App\Http\Controllers\Api\LeaveApiController;
use App\Http\Controllers\Api\LeaveTypeApiController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\NfcApiController;
use App\Http\Controllers\Api\NoticeApiController;
use App\Http\Controllers\Api\NotificationApiController;
use App\Http\Controllers\Api\ProjectApiController;
use App\Http\Controllers\Api\ProjectManagementDashboardApiController;
use App\Http\Controllers\Api\PushNotificationController;
use App\Http\Controllers\Api\RealtimeConfigController;
use App\Http\Controllers\Api\RepairPrice\RepairPriceAdminController;
use App\Http\Controllers\Api\RepairPrice\RepairPriceController;
use App\Http\Controllers\Api\ResignationApiController;
use App\Http\Controllers\Api\SellOutReportController;
use App\Http\Controllers\Api\SocialRewardApiController;
use App\Http\Controllers\Api\StaticPageContentApiController;
use App\Http\Controllers\Api\AppLinkApiController;
use App\Http\Controllers\Api\SupportApiController;
use App\Http\Controllers\Api\TadaApiController;
use App\Http\Controllers\Api\TaskApiController;
use App\Http\Controllers\Api\TaskChecklistApiController;
use App\Http\Controllers\Api\TaskCommentApiController;
use App\Http\Controllers\Api\TeamMeetingApiController;
use App\Http\Controllers\Api\TimeApiController;
use App\Http\Controllers\Api\TelegramNotificationApiController;
use App\Http\Controllers\Api\TrainingApiController;
use App\Http\Controllers\Api\UserThemeController;
use App\Http\Controllers\Api\UserProfileApiController;
use App\Http\Controllers\Api\EmployeeContractApiController;
use App\Http\Controllers\Api\WarningApiController;
use App\Http\Controllers\Api\HrQueueApiController;
use App\Http\Controllers\Api\PayrollQueueApiController;
use App\Http\Controllers\Api\CompanyDocumentApiController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Auth\AuthApiController;

/**   user login **/
// 5 attempts per minute per IP + username, against password guessing.
Route::post('login', [AuthApiController::class,'login'])->middleware('throttle:mobile-login');
Route::get('app-version', [DashboardApiController::class, 'appVersion']);
Route::get('realtime/config', [RealtimeConfigController::class, 'show'])
    ->middleware(['auth:api', 'app.security', 'permission']);
Route::get('time', TimeApiController::class)->middleware('throttle:60,1,time:');
Route::get('hr-ky-admin/d-card/me', [UserProfileApiController::class, 'dCardProfile'])
    ->middleware(['auth:api', 'app.security', 'permission', \App\Http\Middleware\MobileFunctionPermission::class]);

Route::prefix('kiosk/v1')
    ->middleware(['kiosk.device', 'throttle:120,1'])
    ->group(function () {
        Route::post('provision', [KioskApiController::class, 'provision'])
            ->middleware('throttle:10,1');
        Route::get('bootstrap', [KioskApiController::class, 'bootstrap']);
        Route::get('employees', [KioskApiController::class, 'employees']);
        Route::post('admin/verify-pin', [KioskApiController::class, 'verifyAdminPin'])
            ->middleware('throttle:10,1');
        Route::post('employees/{user}/face-profile', [KioskApiController::class, 'storeFaceProfile'])
            ->middleware('throttle:30,1');
        Route::delete('employees/{user}/face-profile', [KioskApiController::class, 'destroyFaceProfile'])
            ->middleware('throttle:30,1');
        Route::post('attendance', [KioskApiController::class, 'attendance']);
        Route::get('attendance/recent', [KioskApiController::class, 'recentAttendance']);
    });

Route::prefix('repair-price')
    ->middleware(['auth:api', 'app.security', 'permission'])
    ->group(function () {
        Route::get('permissions', [RepairPriceController::class, 'permissions']);
        Route::get('brands', [RepairPriceController::class, 'brands']);
        Route::get('device-types', [RepairPriceController::class, 'deviceTypes']);
        Route::get('series', [RepairPriceController::class, 'series']);
        Route::get('devices', [RepairPriceController::class, 'devices']);
        Route::get('devices/{device}', [RepairPriceController::class, 'device']);
        Route::get('devices/{device}/services', [RepairPriceController::class, 'deviceServices']);
        Route::get('categories', [RepairPriceController::class, 'categories']);
        Route::get('services', [RepairPriceController::class, 'services']);
        Route::get('search', [RepairPriceController::class, 'search']);

        Route::post('admin/devices', [RepairPriceAdminController::class, 'storeDevice']);
        Route::put('admin/devices/{device}', [RepairPriceAdminController::class, 'updateDevice']);
        Route::delete('admin/devices/{device}', [RepairPriceAdminController::class, 'destroyDevice']);
        Route::post('admin/services', [RepairPriceAdminController::class, 'storeService']);
        Route::put('admin/services/{service}', [RepairPriceAdminController::class, 'updateService']);
        Route::delete('admin/services/{service}', [RepairPriceAdminController::class, 'destroyService']);
        Route::post('admin/prices', [RepairPriceAdminController::class, 'storePrice']);
        Route::put('admin/prices/{price}', [RepairPriceAdminController::class, 'updatePrice']);
        Route::delete('admin/prices/{price}', [RepairPriceAdminController::class, 'destroyPrice']);
    });

    Route::middleware(['auth:api', 'app.security'])
        ->post('app/heartbeat', \App\Http\Controllers\Api\AppOnlineHeartbeatController::class)
        ->middleware('throttle:30,1');

Route::group([
    'middleware' => ['auth:api', 'app.security','permission', \App\Http\Middleware\MobileFunctionPermission::class]
], function () {

    Route::controller(\App\Http\Controllers\Api\FlashViewApiController::class)->group(function () {
        Route::get('flash-views', 'index');
        Route::post('flash-views/{flashView}/acknowledge', 'acknowledge');
    });

    Route::controller(HomeHighlightApiController::class)->prefix('home-highlights')->group(function () {
        Route::get('/', 'index');
        Route::get('history', 'history');
        Route::get('{homeHighlight}', 'show');
    });
    Route::controller(BannerSlideshowApiController::class)->prefix('banner-slideshow')->group(function () {
        Route::get('/', 'show');
        Route::put('/', 'update');
        Route::post('reset', 'reset');
    });
    Route::controller(AppAppearanceApiController::class)->prefix('app-appearance')->group(function () {
        Route::get('/', 'show');
    });
    Route::controller(\App\Http\Controllers\Api\ThemeModeApiController::class)->prefix('theme-modes')->group(function () {
        Route::get('/', 'index');
    });
    Route::controller(\App\Http\Controllers\Api\MobileQuoteApiController::class)->prefix('quotes')->group(function () {
        Route::get('/', 'index');
    });
    Route::prefix('community-media/uploads')->controller(\App\Http\Controllers\Api\CommunityMediaUploadApiController::class)->group(function () {
        Route::post('/', 'initialize')->middleware('throttle:30,1');
        Route::post('{uploadId}/chunks', 'storeChunk')->middleware('throttle:300,1');
        Route::post('{uploadId}/complete', 'complete')->middleware('throttle:10,1');
        Route::delete('{uploadId}', 'cancel')->middleware('throttle:30,1');
    });

    Route::controller(\App\Http\Controllers\Api\SocialFeedApiController::class)->group(function () {
        Route::get('social-feed', 'index');
        Route::post('social-feed', 'store')->middleware('throttle:20,1');
        Route::get('social-feed/{post}', 'show');
        Route::post('social-feed/{post}', 'update')->middleware('throttle:30,1');
        Route::delete('social-feed/{post}', 'destroy');
        Route::get('social-feed/{post}/comments', 'comments');
        Route::get('social-feed/{post}/comments/{comment}/replies', 'replies');
        Route::post('social-feed/{post}/comments', 'comment')->middleware('throttle:30,1');
        Route::delete('social-feed/{post}/comments/{comment}', 'deleteComment');
        Route::put('social-feed/{post}/comments/{comment}', 'editComment');
        Route::put('social-feed/{post}/comments/{comment}/reaction', 'reactComment')->middleware('throttle:60,1');
        Route::put('social-feed/{post}/reaction', 'react')->middleware('throttle:60,1');
        Route::get('social-feed/{post}/reactions', 'reactions');
        Route::post('social-feed/{post}/share', 'share')->middleware('throttle:10,1');
        Route::post('social-feed/{post}/save', 'save');
        Route::delete('social-feed/{post}/save', 'unsave');
        Route::post('social-feed/{post}/report', 'report')->middleware('throttle:10,1');
        Route::post('social-feed/{post}/pin', 'pin');
        Route::post('social-feed/{post}/poll/vote', 'vote');
        Route::post('social-feed/{post}/notifications', 'toggleNotifications');
        Route::post('social-feed/{post}/hide', 'hide');
        Route::post('social-users/{user}/block', 'blockUser')->middleware('throttle:30,1');
        Route::delete('social-users/{user}/block', 'unblockUser')->middleware('throttle:30,1');
        Route::get('social-blocked-users', 'blockedUsers');
        Route::get('social-saved', 'saved');
        Route::get('social-search', 'search');
        Route::get('social-notifications', 'notifications');
        Route::post('social-notifications/{notification}/read', 'markNotificationRead');
        Route::post('social-notifications/read-all', 'markNotificationsRead');
    });
    Route::controller(\App\Http\Controllers\Api\UserBlockApiController::class)->group(function () {
        Route::get('user-blocks', 'index');
        Route::post('user-blocks', 'storeFromBody')->middleware('throttle:30,1');
        Route::post('user-blocks/{user}', 'store')->middleware('throttle:30,1');
        Route::delete('user-blocks/{user}', 'destroy')->middleware('throttle:30,1');
    });
    Route::controller(\App\Http\Controllers\Api\SocialStoryApiController::class)->group(function () {
        Route::get('social-stories', 'index');
        Route::post('social-stories', 'store')->middleware('throttle:20,1');
        Route::post('social-stories/{story}/view', 'view')->middleware('throttle:120,1');
        Route::put('social-stories/{story}/reaction', 'react')->middleware('throttle:120,1');
        Route::get('social-stories/{story}/reactions', 'reactions');
        Route::delete('social-stories/{story}', 'destroy');
    });

    /**   user logout **/
    Route::get('logout', [AuthApiController::class, 'logout'])
        ->middleware('throttle:10,1')
        ->withoutMiddleware(['app.security', 'permission', \App\Http\Middleware\MobileFunctionPermission::class]);

    /** Users Routes **/
    Route::get('users/profile', [UserProfileApiController::class, 'userProfileDetail']);
    Route::post('users/change-password', [UserProfileApiController::class, 'changePassword']);
    Route::post('users/update-profile', [UserProfileApiController::class, 'updateUserProfile']);
    Route::post('users/update-fcm-token', [UserProfileApiController::class, 'updateFcmToken']);
    Route::get('users/my-contract', [EmployeeContractApiController::class, 'show']);
    Route::post('users/my-contract/acknowledge', [EmployeeContractApiController::class, 'acknowledge']);
    Route::post('users/my-contract/request-reschedule', [EmployeeContractApiController::class, 'requestReschedule']);
    Route::get('user/theme', [UserThemeController::class, 'show']);
    Route::post('user/theme', [UserThemeController::class, 'update']);
    Route::get('users/profile-detail/{userId}', [UserProfileApiController::class, 'findEmployeeDetailById']);
    Route::get('users/company/team-sheet', [UserProfileApiController::class, 'getTeamSheetOfCompany']);
    Route::post('users/location',[UserProfileApiController::class, 'storeLocation']);
    Route::post('location/update', [LocationController::class, 'update']);
    /** content management Routes **/
        /** app links Routes **/
    Route::get('app-links', [AppLinkApiController::class, 'index']);
    Route::get('static-page-content/{contentType}', [StaticPageContentApiController::class, 'getStaticPageContentByContentType']);
    Route::get('company-rules', [StaticPageContentApiController::class, 'getCompanyRulesDetail']);
    Route::get('static-page-content/{contentType}/{titleSlug}', [StaticPageContentApiController::class, 'getStaticPageContentByContentTypeAndTitleSlug']);

    /** notifications Routes **/
    Route::get('notifications', [NotificationApiController::class, 'getAllRecentPublishedNotification']);
    Route::post('notifications/{id}/read', [NotificationApiController::class, 'changeUserNotificationSeenStatus']);

    /** notice Routes **/
    Route::get('notices', [NoticeApiController::class, 'getAllRecentlyReceivedNotice']);
    Route::get('notices/{id}', [NoticeApiController::class, 'getReceivedNoticeDetail']);

    /** Dashboard Routes **/
    Route::get('dashboard', [DashboardApiController::class, 'userDashboardDetail']);
    Route::get('mobile-features', [DashboardApiController::class, 'mobileFeatures']);
    Route::get('mobile-layout', [DashboardApiController::class, 'mobileLayout']);
    Route::get('dashboard/attendance-summary', [DashboardApiController::class, 'attendanceSummary']);

    /** Attendance Routes **/
    /**
     * @Deprecated Don't use this now
     */
    Route::post('employees/check-in', [AttendanceApiController::class, 'employeeCheckIn']);
    /**
     * @Deprecated Don't use this now
     */
    Route::post('employees/check-out', [AttendanceApiController::class, 'employeeCheckOut']);
    Route::get('employees/attendance-detail', [AttendanceApiController::class, 'getEmployeeAllAttendanceDetailOfTheMonth']);
    Route::get('employees/active-branch-route', [AttendanceApiController::class, 'activeBranchRoute']);
    Route::get('v1/employees/active-branch-route', [AttendanceApiController::class, 'activeBranchRoute']);
    Route::post('employees/attendance',[AttendanceApiController::class, 'employeeAttendance']);
    Route::get('employees/attendance/presence/config', [\App\Http\Controllers\Api\PresenceApiController::class, 'config']);
    Route::post('employees/attendance/presence/ping', [\App\Http\Controllers\Api\PresenceApiController::class, 'ping'])->middleware('throttle:30,1');
    Route::post('employees/attendance/presence/pings', [\App\Http\Controllers\Api\PresenceApiController::class, 'batch'])->middleware('throttle:30,1');
    Route::post('employees/attendance/presence/heartbeat', [\App\Http\Controllers\Api\PresenceApiController::class, 'heartbeat'])->middleware('throttle:30,1');
    Route::get('employees/attendance/popup-videos', [AttendanceApiController::class, 'activePopupVideos']);

    /** Employee 360 Profile Routes */
    Route::get('employees/{employee}/profile', [EmployeeProfileApiController::class, 'profile']);
    Route::match(['PUT', 'POST'], 'employees/{employee}/profile', [EmployeeProfileApiController::class, 'updateProfile']);
    Route::get('employees/{employee}/employment-history', [EmployeeProfileApiController::class, 'employmentHistory']);
    Route::post('employees/{employee}/employment-history', [EmployeeProfileApiController::class, 'storeEmploymentHistory']);
    Route::get('employees/{employee}/salary', [EmployeeProfileApiController::class, 'salary']);
    Route::get('employees/{employee}/salary-history', [EmployeeProfileApiController::class, 'salaryHistory']);
    Route::post('employees/{employee}/salary-adjustments', [EmployeeProfileApiController::class, 'storeSalaryAdjustment']);
    Route::match(['PUT', 'POST'], 'salary-adjustments/{salaryAdjustment}', [EmployeeProfileApiController::class, 'updateSalaryAdjustment']);
    Route::post('salary-adjustments/{salaryAdjustment}/approve', [EmployeeProfileApiController::class, 'approveSalaryAdjustment']);
    Route::post('salary-adjustments/{salaryAdjustment}/reject', [EmployeeProfileApiController::class, 'rejectSalaryAdjustment']);
    Route::get('employees/{employee}/interviews', [EmployeeProfileApiController::class, 'interviews']);
    Route::post('employees/{employee}/interviews', [EmployeeProfileApiController::class, 'storeInterview']);
    Route::get('employees/{employee}/responsibilities', [EmployeeProfileApiController::class, 'responsibilities']);
    Route::post('employees/{employee}/responsibilities', [EmployeeProfileApiController::class, 'storeResponsibility']);
    Route::get('employees/{employee}/kpis', [EmployeeProfileApiController::class, 'kpis']);
    Route::get('employees/{employee}/performance-reviews', [EmployeeProfileApiController::class, 'performanceReviews']);
    Route::post('employees/{employee}/performance-reviews', [EmployeeProfileApiController::class, 'storePerformanceReview']);
    Route::get('performance-reviews/{review}', [EmployeeProfileApiController::class, 'performanceReview']);
    Route::match(['PUT', 'POST'], 'performance-reviews/{review}', [EmployeeProfileApiController::class, 'updatePerformanceReview']);
    Route::post('performance-reviews/{review}/submit', [EmployeeProfileApiController::class, 'submitPerformanceReview']);
    Route::post('performance-reviews/{review}/acknowledge', [EmployeeProfileApiController::class, 'acknowledgePerformanceReview']);
    Route::post('performance-reviews/{review}/approve', [EmployeeProfileApiController::class, 'approvePerformanceReview']);
    Route::post('performance-reviews/{review}/hr-approve', [EmployeeProfileApiController::class, 'hrApprovePerformanceReview']);
    Route::get('employees/{employee}/attendance-summary', [EmployeeProfileApiController::class, 'attendanceSummary']);
    Route::get('employees/{employee}/training', [EmployeeProfileApiController::class, 'training']);
    Route::get('employees/{employee}/rewards', [EmployeeProfileApiController::class, 'rewards']);
    Route::get('employees/{employee}/disciplinary-records', [EmployeeProfileApiController::class, 'disciplinaryRecords']);
    Route::get('employees/{employee}/goals', [EmployeeProfileApiController::class, 'goals']);
    Route::get('employees/{employee}/improvement-plans', [EmployeeProfileApiController::class, 'improvementPlans']);
    Route::get('employees/{employee}/documents', [EmployeeProfileApiController::class, 'documents']);
    Route::get('employees/{employee}/audit-history', [EmployeeProfileApiController::class, 'auditHistory']);

    /** Leave Request Routes **/
    Route::get('leave-types', [LeaveTypeApiController::class, 'getAllLeaveTypeWithEmployeeLeaveRecord']);
    Route::post('leave-requests/store', [LeaveApiController::class, 'saveLeaveRequestDetail']);
    Route::get('leave-requests/employee-leave-requests', [LeaveApiController::class, 'getAllLeaveRequestOfEmployee']);
    Route::get('leave-requests/employee-leave-calendar', [LeaveApiController::class, 'getLeaveCountDetailOfEmployeeOfTwoMonth']);
    /**
     * @Deprecated Don't use this now
     */
    Route::get('leave-requests/employee-leave-list', [LeaveApiController::class, 'getAllEmployeeLeaveDetailBySpecificDay']);

    Route::get('employee/office-calendar', [LeaveApiController::class, 'getCalendarDetailBySpecificDay']);
    Route::get('leave-requests/cancel/{leaveRequestId}', [LeaveApiController::class, 'cancelLeaveRequest']);
    /** Time Leave Route */
    Route::post('time-leave-requests/store', [LeaveApiController::class, 'saveTimeLeaveRequest']);
    Route::get('time-leave-requests/cancel/{timeLeaveRequestId}', [LeaveApiController::class, 'cancelTimeLeaveRequest']);


    /** Team Meeting Routes **/
    Route::get('team-meetings', [TeamMeetingApiController::class, 'getAllAssignedTeamMeetingDetail']);
    Route::get('team-meetings/attendance/status', [TeamMeetingApiController::class, 'meetingAttendanceStatus']);
    Route::post('team-meetings/attendance/scan', [TeamMeetingApiController::class, 'scanMeetingAttendance']);
    Route::get('team-meetings/{id}', [TeamMeetingApiController::class, 'findTeamMeetingDetail']);

    /** Holiday route */
    Route::get('holidays', [HolidayApiController::class, 'getAllActiveHoliday']);

    /** Project Management Dashboard route */
    Route::get('project-management-dashboard', [ProjectManagementDashboardApiController::class, 'getUserProjectManagementDashboardDetail']);

    /** Project route */
    Route::get('assigned-projects-list', [ProjectApiController::class, 'getUserAssignedAllProjects']);
    Route::get('assigned-projects-detail/{projectId}', [ProjectApiController::class, 'getProjectDetailById']);

    /** Tasks route */
    Route::get('assigned-task-list', [TaskApiController::class, 'getUserAssignedAllTasks']);
    Route::get('assigned-task-detail/{taskId}', [TaskApiController::class, 'getTaskDetailById']);
    Route::get('assigned-task-detail/change-status/{taskId}', [TaskApiController::class, 'changeTaskStatus']);
    Route::get('assigned-task-comments', [TaskApiController::class, 'getTaskComments']);

    /** Task checklist route */
    Route::get('assigned-task-checklist/toggle-status/{checklistId}', [TaskChecklistApiController::class, 'toggleCheckListIsCompletedStatus']);

    /** Task Comment route */
    Route::post('assigned-task/comments/store', [TaskCommentApiController::class, 'saveComment']);
    Route::get('assigned-task/comment/delete/{commentId}', [TaskCommentApiController::class, 'deleteComment']);
    Route::get('assigned-task/reply/delete/{replyId}', [TaskCommentApiController::class, 'deleteReply']);

    /** Support route */
    Route::post('support/query-store', [SupportApiController::class, 'store']);
    Route::get('support/department-lists', [SupportApiController::class, 'getAuthUserBranchDepartmentLists']);
    Route::get('support/get-user-query-lists', [SupportApiController::class, 'getAllAuthUserSupportQueryList']);

    /** Tada route */
    Route::get('employee/tada-lists', [TadaApiController::class, 'getEmployeesTadaLists']);
    Route::get('employee/tada-details/{tadaId}', [TadaApiController::class, 'getEmployeesTadaDetail']);
    Route::post('employee/tada/store', [TadaApiController::class, 'storeTadaDetail']);
    Route::post('employee/tada/update', [TadaApiController::class, 'updateTadaDetail']);
    Route::get('employee/tada/delete-attachment/{attachmentId}', [TadaApiController::class, 'deleteTadaAttachment']);

    /** Advance Salary */
    Route::get('employee/advance-salaries-lists',[AdvanceSalaryApiController::class,'getEmployeesAdvanceSalaryDetailLists']);
    Route::post('employee/advance-salaries/store',[AdvanceSalaryApiController::class,'store']);
    Route::get('employee/advance-salaries-detail/{id}',[AdvanceSalaryApiController::class,'getEmployeeAdvanceSalaryDetailById']);
    Route::post('employee/advance-salaries-detail/update',[AdvanceSalaryApiController::class,'updateDetail']);
    Route::post('advance-salaries/{id}/update-status',[AdvanceSalaryApiController::class,'updateStatus']);
    Route::post('employee/advance-salaries/{id}/approve', [AdvanceSalaryApiController::class, 'approve']);
    Route::post('employee/advance-salaries/{id}/reject', [AdvanceSalaryApiController::class, 'reject']);

    /** Admin Advance Salary (Flutter compatibility) */
    Route::get('admin/advance-salaries-lists', [AdvanceSalaryApiController::class, 'getAdminAdvanceSalaryLists']);
    Route::post('admin/advance-salaries/store', [AdvanceSalaryApiController::class, 'adminStore']);

    /** Advance Salary Approve/Reject by body (Flutter compatibility) */
    Route::post('employee/advance-salaries-detail/approve', [AdvanceSalaryApiController::class, 'approveByBody']);
    Route::post('employee/advance-salaries-detail/reject', [AdvanceSalaryApiController::class, 'rejectByBody']);

    /** Nfc  */
    Route::post('nfc/store', [NfcApiController::class, 'save']);

    /** Push Notification */
    Route::post('employee/push',[PushNotificationController::class,'sendPushNotification']);
    Route::post('employee/chat/media-upload', [ChatMediaController::class, 'upload']);
    Route::get('employee/chat/access', [EmployeeChatApiController::class, 'access']);
    Route::get('employee/chat/contacts', [EmployeeChatApiController::class, 'contacts']);
    Route::get('employee/chat/admin/messages', [EmployeeChatApiController::class, 'messages']);
    Route::post('employee/chat/admin/messages', [EmployeeChatApiController::class, 'store']);

    /** Group Chat Routes */
    Route::get('chat/groups', [GroupChatController::class, 'index']);
    Route::post('chat/groups', [GroupChatController::class, 'store']);
    Route::post('chat/groups/media-upload', [GroupChatController::class, 'mediaUpload']);
    Route::get('chat/groups/{id}', [GroupChatController::class, 'show']);
    Route::match(['PUT', 'POST'], 'chat/groups/{id}', [GroupChatController::class, 'update']);
    Route::delete('chat/groups/{id}', [GroupChatController::class, 'destroy']);
    Route::post('chat/groups/{id}/members', [GroupChatController::class, 'addMembers']);
    Route::delete('chat/groups/{id}/members/{userId}', [GroupChatController::class, 'removeMember']);
    Route::match(['PUT', 'POST'], 'chat/groups/{id}/members/{userId}/role', [GroupChatController::class, 'updateMemberRole']);
    Route::post('chat/groups/{id}/leave', [GroupChatController::class, 'leaveGroup']);
    Route::get('chat/groups/{id}/messages', [GroupChatController::class, 'messages']);
    Route::post('chat/groups/{id}/messages/read', [GroupChatController::class, 'markMessagesRead']);
    Route::post('chat/groups/{id}/messages', [GroupChatController::class, 'sendMessage']);
    Route::post('chat/groups/{id}/messages/{messageId}', [GroupChatController::class, 'updateMessage']);
    Route::delete('chat/groups/{id}/messages/{messageId}', [GroupChatController::class, 'deleteMessage']);

    /** Telegram Notification */
    Route::post('telegram/notify', [TelegramNotificationApiController::class, 'send']);

    /** Social Rewards */
    Route::get('hr-ky-admin/social-rewards', [SocialRewardApiController::class, 'index']);
    Route::post('hr-ky-admin/social-rewards', [SocialRewardApiController::class, 'store']);
    Route::post('hr-ky-admin/social-rewards/override', [SocialRewardApiController::class, 'override']);
    Route::get('hr-ky-admin/social-rewards/today', [SocialRewardApiController::class, 'today']);
    Route::post('hr-ky-admin/social-rewards/submit', [SocialRewardApiController::class, 'submit']);
    Route::post('hr-ky-admin/social-rewards/update/{id}', [SocialRewardApiController::class, 'update']);
    Route::get('v1/hr-ky-admin/social-rewards', [SocialRewardApiController::class, 'index']);
    Route::get('v1/hr-ky-admin/social-rewards/today', [SocialRewardApiController::class, 'today']);
    Route::post('v1/hr-ky-admin/social-rewards/submit', [SocialRewardApiController::class, 'submit']);
    Route::post('v1/hr-ky-admin/social-rewards/update/{id}', [SocialRewardApiController::class, 'update']);

    /** Sell Out Report */
    Route::get('sell-out-reports', [SellOutReportController::class, 'index']);
    Route::get('sell-out-reports/commission-policy', [SellOutReportController::class, 'commissionPolicy']);
    Route::get('sell-out-reports/departments', [SellOutReportController::class, 'departments']);
    Route::post('sell-out-reports', [SellOutReportController::class, 'store']);
    Route::put('sell-out-reports/{id}', [SellOutReportController::class, 'update']);
    Route::get('sell-out-reports/{id}', [SellOutReportController::class, 'show']);
    Route::delete('sell-out-reports/{id}', [SellOutReportController::class, 'destroy']);
    Route::delete('sell-out-reports/{id}/photos/{photoId}', [SellOutReportController::class, 'destroyPhoto']);
    Route::post('sell-out-reports/{id}/resend-telegram', [SellOutReportController::class, 'resendTelegram']);

    /** Payslip */
    Route::post('employee/payslip',[EmployeePayrollApiController::class, 'getPayrollList']);
    Route::get('employee/payslip/{id}',[EmployeePayrollApiController::class, 'getEmployeePayslipDetailById']);

    /** Award */
    Route::get('awards',[AwardApiController::class, 'getEmployeeAwards']);

    /** Event Routes **/
    Route::get('events', [EventApiController::class, 'getAllAssignedEvents']);
    Route::get('event/{id}', [EventApiController::class, 'findEventDetail']);

    /** Training Routes **/
    Route::get('training', [TrainingApiController::class, 'getAllTrainings']);
    Route::get('training/{id}', [TrainingApiController::class, 'findTrainingDetail']);

    /** Resignation */
    Route::post('resignation/store', [ResignationApiController::class, 'saveResignationDetail']);
    Route::get('resignation', [ResignationApiController::class, 'resignationDetail']);

    /** Warning */
    Route::post('warning/store/{warning_id}', [WarningApiController::class, 'saveWarningResponse']);
    Route::get('warning', [WarningApiController::class, 'getAllWarnings']);

    /** Complaint */
    Route::post('complaint/store/', [ComplaintApiController::class, 'saveComplaint']);
    Route::post('complaint/response/store/{complaint_id}', [ComplaintApiController::class, 'saveComplaintResponse']);
    Route::get('complaint', [ComplaintApiController::class, 'getAllComplaints']);
    Route::get('department-employees', [ComplaintApiController::class, 'getDepartmentEmployees']);

    /** Asset */
    Route::get('assets', [AssetAssignmentApiController::class, 'index']);
    Route::post('asset-return/{id}', [AssetAssignmentApiController::class, 'store']);

    /** Admin Asset Management for Mobile App (Flutter) */
    Route::prefix('admin/assets')->group(function () {
        Route::get('/', [\App\Http\Controllers\Api\AdminAssetApiController::class, 'index']);
        Route::get('form-data', [\App\Http\Controllers\Api\AdminAssetApiController::class, 'formData']);
        Route::get('{id}', [\App\Http\Controllers\Api\AdminAssetApiController::class, 'show']);
        Route::post('/', [\App\Http\Controllers\Api\AdminAssetApiController::class, 'store']);
        Route::post('{id}', [\App\Http\Controllers\Api\AdminAssetApiController::class, 'update']);
        Route::put('{id}', [\App\Http\Controllers\Api\AdminAssetApiController::class, 'update']);
        Route::delete('{id}', [\App\Http\Controllers\Api\AdminAssetApiController::class, 'destroy']);
    });

    /** Store Phone Directory & SIM Cards for Mobile App */
    Route::get('store-phone-numbers', [\App\Http\Controllers\Api\StorePhoneNumberApiController::class, 'index']);
    Route::get('my-sim-cards', [\App\Http\Controllers\Api\StorePhoneNumberApiController::class, 'mySimCards']);

    /** SSF History */
    Route::get('payroll/ssf-history', [EmployeePayrollApiController::class, 'ssfHistory']);

    /** Certificate Management API */
    Route::get('certificates', [\App\Http\Controllers\Api\CertificateApiController::class, 'index']);
    Route::post('certificates', [\App\Http\Controllers\Api\CertificateApiController::class, 'store']);
    Route::get('certificates/employees', [\App\Http\Controllers\Api\CertificateApiController::class, 'getEmployees']);
    Route::get('certificates/{id}', [\App\Http\Controllers\Api\CertificateApiController::class, 'show']);
});

/** HR Certificate API (authenticated + permission checked) */
Route::prefix('hr/certificates')
    ->middleware(['auth:api', 'app.security', 'permission', \App\Http\Middleware\MobileFunctionPermission::class])
    ->group(function () {
    Route::get('/', [\App\Http\Controllers\Api\CertificateApiController::class, 'index']);
    Route::post('/', [\App\Http\Controllers\Api\CertificateApiController::class, 'store']);
    Route::get('/employees', [\App\Http\Controllers\Api\CertificateApiController::class, 'getEmployees']);
    Route::get('/{id}', [\App\Http\Controllers\Api\CertificateApiController::class, 'show']);
});

/** HR Queue, QR Attendance & Payroll Disbursement Module */
Route::prefix('v1/hr-queue')->group(function () {
    Route::get('live', [HrQueueApiController::class, 'getLiveState']);
    Route::get('voice-stream', [HrQueueApiController::class, 'voiceStream']);
    Route::middleware(['auth:api', 'app.security', 'permission', \App\Http\Middleware\MobileFunctionPermission::class])->group(function () {
        Route::post('qr/generate', [HrQueueApiController::class, 'generateQrPass']);
        Route::post('queue/scan', [HrQueueApiController::class, 'scanToQueue']);
        Route::post('queue/call-next', [HrQueueApiController::class, 'callNext']);
        Route::get('payroll/breakdown', [HrQueueApiController::class, 'getSalaryBreakdown']);
        Route::post('payroll/disburse', [HrQueueApiController::class, 'disbursePayroll']);
    });
});

Route::prefix('v1/payroll-queue')->middleware(['auth:api', 'app.security', 'permission', \App\Http\Middleware\MobileFunctionPermission::class])->group(function () {
    Route::post('join', [PayrollQueueApiController::class, 'join'])->middleware('throttle:15,1');
    Route::get('ticket/{ticketId}', [PayrollQueueApiController::class, 'ticket'])->whereNumber('ticketId');
});

/** Company Documents API for Mobile App (Flutter) */
Route::prefix('v1/company-documents')
    ->middleware(['auth:api', 'app.security', 'permission', \App\Http\Middleware\MobileFunctionPermission::class])
    ->group(function () {
        Route::get('/', [CompanyDocumentApiController::class, 'index']);
        Route::get('meta', [CompanyDocumentApiController::class, 'meta']);
        Route::get('alerts', [CompanyDocumentApiController::class, 'alerts']);
        Route::post('/', [CompanyDocumentApiController::class, 'store']);
        Route::get('{id}', [CompanyDocumentApiController::class, 'show']);
        Route::post('{id}', [CompanyDocumentApiController::class, 'update']);
        Route::put('{id}', [CompanyDocumentApiController::class, 'update']);
        Route::delete('{id}', [CompanyDocumentApiController::class, 'destroy']);
    });

/** Delivery Tracking API for Field Drivers & Live Customer Tracking */
Route::prefix('v1/delivery')->group(function () {
    // Public customer live tracking API (no login needed)
    Route::get('public-track/{token}', [\App\Http\Controllers\Api\DeliveryApiController::class, 'publicTrack']);

    // Employee-only internal tracking; any signed-in app employee may view active routes.
    Route::middleware([
        'auth:api',
        'app.security',
        'permission',
        \App\Http\Middleware\MobileFunctionPermission::class,
        'delivery.idempotency',
    ])->group(function () {
        Route::get('internal/active', [\App\Http\Controllers\Api\DeliveryApiController::class, 'activeInternalTracking']);
        Route::get('internal/branches', [\App\Http\Controllers\Api\DeliveryApiController::class, 'internalBranches']);
        Route::post('{id}/internal-route', [\App\Http\Controllers\Api\DeliveryApiController::class, 'updateInternalTrackingRoute']);
        Route::post('{id}/internal-stop', [\App\Http\Controllers\Api\DeliveryApiController::class, 'stopInternalTracking']);
    });

    // SSE stream of active routes for the live tracking screen. Same auth as
    // internal/active but without delivery.idempotency (replay-409 middleware
    // is meaningless for a long-lived GET) — reconnects stay well under the
    // 60/min api throttle because each stream lives ~55s.
    Route::middleware([
        'auth:api',
        'app.security',
        'permission',
        \App\Http\Middleware\MobileFunctionPermission::class,
    ])->group(function () {
        Route::get('internal/stream', [\App\Http\Controllers\Api\DeliveryStreamController::class, 'stream']);
    });

    // Authenticated driver endpoints
    Route::middleware(['auth:api', 'app.security', 'permission', \App\Http\Middleware\MobileFunctionPermission::class, 'delivery.idempotency'])->group(function () {
        Route::get('/', [\App\Http\Controllers\Api\DeliveryApiController::class, 'index']);
        Route::get('branches', [\App\Http\Controllers\Api\DeliveryApiController::class, 'branches']);
        Route::get('active', [\App\Http\Controllers\Api\DeliveryApiController::class, 'active']);
        Route::post('start', [\App\Http\Controllers\Api\DeliveryApiController::class, 'store']);
        Route::post('ping-location', [\App\Http\Controllers\Api\DeliveryApiController::class, 'pingLocation']);
        Route::post('{id}/ping-location', [\App\Http\Controllers\Api\DeliveryApiController::class, 'pingLocation']);
        Route::post('{id}/arrive', [\App\Http\Controllers\Api\DeliveryApiController::class, 'arrive']);
        Route::post('{id}/handover', [\App\Http\Controllers\Api\DeliveryApiController::class, 'handover']);
        Route::post('{id}/depart-branch', [\App\Http\Controllers\Api\DeliveryApiController::class, 'departBranch']);
        Route::post('{id}/complete', [\App\Http\Controllers\Api\DeliveryApiController::class, 'complete']);
        Route::post('{id}/cancel', [\App\Http\Controllers\Api\DeliveryApiController::class, 'cancel']);
    });
});


// Mobile application security endpoints. Registration is authenticated with the
// existing Passport user token, while protected business API routes additionally
// require an approved device session and per-request signature when enabled.
Route::prefix('app-security/v1')->name('app-security.')->group(function () {
    Route::post('releases/check', [\App\Modules\AppSecurity\Controllers\AppSecurityController::class, 'releaseCheck'])
        ->middleware('throttle:20,1');
    Route::get('config', [\App\Modules\AppSecurity\Controllers\AppSecurityController::class, 'config'])
        ->middleware('throttle:60,1');

    Route::middleware('auth:api')->group(function () {
        Route::post('challenge', [\App\Modules\AppSecurity\Controllers\AppSecurityController::class, 'challenge'])
            ->middleware('throttle:20,1');
        Route::post('devices/register', [\App\Modules\AppSecurity\Controllers\AppSecurityController::class, 'register'])
            ->middleware('throttle:10,1');
        Route::post('devices/status', [\App\Modules\AppSecurity\Controllers\AppSecurityController::class, 'status'])
            ->middleware('throttle:60,1');
        Route::post('integrity/report', [\App\Modules\AppSecurity\Controllers\AppSecurityController::class, 'reportIntegrity'])
            ->middleware(['app.security', 'throttle:6,1']);
        Route::post('heartbeat', [\App\Modules\AppSecurity\Controllers\AppSecurityController::class, 'heartbeat'])
            ->middleware(['app.security', 'throttle:30,1']);
        Route::post('sessions', [\App\Modules\AppSecurity\Controllers\AppSecurityController::class, 'openSession'])
            ->middleware('throttle:20,1');
        Route::post('sessions/refresh', [\App\Modules\AppSecurity\Controllers\AppSecurityController::class, 'refreshSession'])
            ->middleware('throttle:20,1');
        Route::post('sessions/logout', [\App\Modules\AppSecurity\Controllers\AppSecurityController::class, 'logout'])
            ->middleware('throttle:20,1');
    });
});

require app_path('Modules/DailyRecords/api.php');
