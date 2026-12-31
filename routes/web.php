<?php

use App\Http\Controllers\Auth\AdminAuthController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\Web\AdminController;
use App\Http\Controllers\Web\AppSettingController;
use App\Http\Controllers\Web\AssetAssignmentController;
use App\Http\Controllers\Web\AssetController;
use App\Http\Controllers\Web\AssetTypeController;
use App\Http\Controllers\Web\AttachmentController;
use App\Http\Controllers\Web\AttendanceController;
use App\Http\Controllers\Web\AttendancePopupVideoController;
use App\Http\Controllers\Web\AttendanceMonthlyController;
use App\Http\Controllers\Web\MonthlyPayrollController;
use App\Http\Controllers\Web\PayrollDashboardController;
use App\Http\Controllers\Web\PayrollQueueController;
use App\Http\Controllers\Web\SalaryIncrementImportController;
use App\Http\Controllers\Web\AttendanceSettingController;
use App\Http\Controllers\Web\AwardController;
use App\Http\Controllers\Web\BannerSlideshowController;
use App\Http\Controllers\Web\MobileQuoteController;
use App\Http\Controllers\Web\AppAppearanceController;
use App\Http\Controllers\Web\ThemeModeController;
use App\Http\Controllers\Web\CertificateController;
use App\Http\Controllers\Web\AwardTypeController;
use App\Http\Controllers\Web\BonusController;
use App\Http\Controllers\Web\BranchController;
use App\Http\Controllers\Web\ClientController;
use App\Http\Controllers\Web\CompanyController;
use App\Http\Controllers\Web\CompanyDocumentController;
use App\Http\Controllers\Web\ComplaintController;
use App\Http\Controllers\Web\ContractRenewalController;
use App\Http\Controllers\Web\EmployeeContractPortalController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\DCardPrintController;
use App\Http\Controllers\Web\DataExportController;
use App\Http\Controllers\Web\DepartmentController;
use App\Http\Controllers\Web\DepartmentEmployeeController;
use App\Http\Controllers\Web\DepartmentPositionController;
use App\Http\Controllers\Web\DeviceController;
use App\Http\Controllers\Web\EmployeeChatController;
use App\Http\Controllers\Web\EmployeeLogOutRequestController;
use App\Http\Controllers\Web\EmployeeEvaluationController;
use App\Http\Controllers\Web\EmployeeEvaluationModuleController;
use App\Http\Controllers\Web\EmployeeProfileController;
use App\Http\Controllers\Web\EmployeeSalaryController;
use App\Http\Controllers\Web\EvaluationAIController;
use App\Http\Controllers\Web\EvaluationInterviewController;
use App\Http\Controllers\Web\EventController;
use App\Http\Controllers\Web\FeatureController;
use App\Http\Controllers\Web\FiscalYearController;
use App\Http\Controllers\Web\FaceKioskController;
use App\Http\Controllers\Web\GeneralSettingController;
use App\Http\Controllers\Web\HolidayController;
use App\Http\Controllers\Web\HomeHighlightController;
use App\Http\Controllers\Web\LeaveApprovalController;
use App\Http\Controllers\Web\LeaveController;
use App\Http\Controllers\Web\LeaveTypeController;
use App\Http\Controllers\Web\LiveMapController;
use App\Http\Controllers\Web\NFCController;
use App\Http\Controllers\Web\NoticeController;
use App\Http\Controllers\Web\NotificationController;
use App\Http\Controllers\Web\OfficeTimeController;
use App\Http\Controllers\Web\OverTimeSettingController;
use App\Http\Controllers\Web\PaymentCurrencyController;
use App\Http\Controllers\Web\PaymentMethodController;
use App\Http\Controllers\Web\PostController;
use App\Http\Controllers\Web\PrivacyPolicyController;
use App\Http\Controllers\Web\ProjectController;
use App\Http\Controllers\Web\PromotionController;
use App\Http\Controllers\Web\QrCodeController;
use App\Http\Controllers\Web\ResignationController;
use App\Http\Controllers\Web\RoleController;
use App\Http\Controllers\Web\StorePhoneNumberController;
use App\Http\Controllers\Web\RouterController;
use App\Http\Controllers\Web\AdvanceSalaryController;
use App\Http\Controllers\Web\SalaryComponentController;
use App\Http\Controllers\Web\SalaryGroupController;
use App\Http\Controllers\Web\SalaryHistoryController;
use App\Http\Controllers\Web\SalaryTDSController;
use App\Http\Controllers\Web\SSFController;
use App\Http\Controllers\Web\PFController;
use App\Http\Controllers\Web\SellStaffReportController;
use App\Http\Controllers\Web\SocialMarketingController;
use App\Http\Controllers\Web\StaffRequestController;
use App\Http\Controllers\Web\StaticPageContentController;
use App\Http\Controllers\Web\AppLinkController;
use App\Http\Controllers\Web\RepairDashboardController;
use App\Http\Controllers\Web\RepairPriceWebController;
use App\Http\Controllers\Web\SupportController;
use App\Http\Controllers\Web\TadaAttachmentController;
use App\Http\Controllers\Web\TadaController;
use App\Http\Controllers\Web\TaskChecklistController;
use App\Http\Controllers\Web\TaskCommentController;
use App\Http\Controllers\Web\TaskController;
use App\Http\Controllers\Web\TaxReportController;
use App\Http\Controllers\Web\TeamMeetingController;
use App\Http\Controllers\Web\TerminationController;
use App\Http\Controllers\Web\TerminationTypeController;
use App\Http\Controllers\Web\ThemeController;
use App\Http\Controllers\Web\ThemeSettingController;
use App\Http\Controllers\Web\TimeLeaveController;
use App\Http\Controllers\Web\TrackLocationController;
use App\Http\Controllers\Web\TelegramEmployeeController;
use App\Http\Controllers\Web\TelegramGroupController;
use App\Http\Controllers\Web\TelegramNotificationRuleController;
use App\Http\Controllers\Web\TelegramReportScheduleController;
use App\Http\Controllers\Web\TelegramWebhookController;
use App\Http\Controllers\Web\TrainerController;
use App\Http\Controllers\Web\TrainingController;
use App\Http\Controllers\Web\TrainingTypeController;
use App\Http\Controllers\Web\TransferController;
use App\Http\Controllers\Web\UnderTimeSettingController;
use App\Http\Controllers\Web\UserController;
use App\Http\Controllers\Web\WarningController;
use App\Http\Controllers\Web\WorkZoneDepartureController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Auth::routes([
    'register' => false,
    'login' => false,
    'logout' => false
]);

Route::get('/', function () {
    return redirect()->route('admin.login');
});
Route::middleware('auth')->group(function () {
    Route::get('track-location', [TrackLocationController::class, 'index'])->name('track-location');
    Route::post('track-location/update', [TrackLocationController::class, 'update'])->name('track-location.update');
});

/** settings */


/** app privacy policy route */
Route::get('privacy', [PrivacyPolicyController::class, 'index'])->name('privacy-policy');
Route::get('staff-evaluations/ai-create', function () {
    return redirect()->route('admin.staff-evaluations.ai-create');
});

/** Telegram webhook */
Route::post('telegram/webhook', TelegramWebhookController::class)->name('telegram.webhook');

/** Payday Queue Employee Routes */
Route::get('payroll-queue/join/{token}', [PayrollQueueController::class, 'joinQueue'])->name('payroll-queue.join');
Route::post('payroll-queue/join/{token}', [PayrollQueueController::class, 'submitJoinQueue'])->name('payroll-queue.submit-join');
Route::get('payroll-queue/ticket/{ticketId}', [PayrollQueueController::class, 'myTicket'])->name('payroll-queue.my-ticket');
Route::get('payroll-queue/ticket/{ticketId}/status', [PayrollQueueController::class, 'ticketStatus'])->name('payroll-queue.ticket-status');

/** Employee Contract Self-Service & Signed Links */
Route::middleware(['web', 'signed'])->prefix('contract-renewal/view')->name('employee.contract.')->group(function () {
    Route::get('{employee}', [EmployeeContractPortalController::class, 'signedView'])->name('signed');
    Route::post('{employee}/acknowledge', [EmployeeContractPortalController::class, 'acknowledge'])->name('signed-acknowledge');
    Route::post('{employee}/request-reschedule', [EmployeeContractPortalController::class, 'requestReschedule'])->name('signed-reschedule');
});

Route::middleware(['web', 'auth:web'])->prefix('employee')->name('employee.contract.')->group(function () {
    Route::get('my-contract', [EmployeeContractPortalController::class, 'myContract'])->name('my');
    Route::post('my-contract/acknowledge', [EmployeeContractPortalController::class, 'acknowledge'])->name('acknowledge');
    Route::post('my-contract/request-reschedule', [EmployeeContractPortalController::class, 'requestReschedule'])->name('request-reschedule');
});

Route::group([
    'prefix' => 'admin',
    'as' => 'admin.',
    'middleware' => ['web']
], function () {
    Route::get('login', [AdminAuthController::class, 'showAdminLoginForm'])->name('login');
    Route::post('login', [AdminAuthController::class, 'login'])->name('login.process');



    Route::group(['middleware' => ['admin.auth','permission']], function () {

        Route::controller(\App\Http\Controllers\Web\CommunityController::class)->prefix('community')->name('community.')->group(function () {
            Route::get('flash-views', 'flashes')->name('flashes');
            Route::get('flash-views/create', 'editFlash')->name('flash-create');
            Route::get('flash-views/employees', 'flashEmployees')->name('flash-employees');
            Route::get('flash-views/{flashView}/edit', 'editFlash')->name('flash-edit');
            Route::post('flash-views', 'saveFlash')->name('flash-store');
            Route::post('flash-views/{flashView}', 'saveFlash')->name('flash-update');
            Route::post('flash-views/{flashView}/toggle', 'toggleFlash')->name('flash-toggle');
            Route::post('flash-views/{flashView}/send-alert', 'sendFlashAlert')->name('flash-send-alert');
            Route::delete('flash-views/{flashView}', 'deleteFlash')->name('flash-delete');
            Route::get('social-feed', 'feed')->name('feed');
            Route::get('social-feed/create', 'createPost')->name('post-create');
            Route::post('social-feed', 'storePost')->name('post-store');
            Route::get('social-feed/{post}/edit', 'editPost')->name('post-edit');
            Route::post('social-feed/{post}/edit', 'updatePost')->name('post-update');
            Route::post('social-feed/{post}/promote', 'togglePostPromotion')->name('post-promote');
            Route::post('social-feed/{post}/pin', 'togglePostPin')->name('post-pin');
            Route::get('social-reports', 'reports')->name('reports');
            Route::post('social-reports/{report}/resolve', 'resolveReport')->name('report-resolve');
            Route::get('social-feed/{post}/comments', 'comments')->name('comments');
            Route::delete('social-feed/{post}', 'deletePost')->name('post-delete');
            Route::delete('social-comments/{comment}', 'deleteComment')->name('comment-delete');
        });

        Route::controller(HomeHighlightController::class)->prefix('home-highlights')->name('community.home-highlights.')->group(function () {
            Route::post('display-settings', 'saveDisplaySettings')->name('display-settings');
            Route::get('/', 'index')->name('index');
            Route::get('create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('{homeHighlight}/edit', 'edit')->name('edit');
            Route::post('{homeHighlight}', 'update')->name('update');
            Route::post('{homeHighlight}/toggle', 'toggle')->name('toggle');
            Route::post('{homeHighlight}/send-now', 'sendNow')->middleware('throttle:5,1')->name('send-now');
            Route::delete('{homeHighlight}', 'destroy')->name('destroy');
        });

        Route::prefix('mobile-tools')->name('mobile-tools.')->group(function () {
            Route::get('banner-slides', [BannerSlideshowController::class, 'edit'])->name('banner-slides');
            Route::post('banner-slides', [BannerSlideshowController::class, 'update'])->name('banner-slides.update');
            Route::post('banner-slides/store', [BannerSlideshowController::class, 'storeSlide'])->name('banner-slides.store');
            Route::post('banner-slides/{slideId}/update', [BannerSlideshowController::class, 'updateSlide'])->name('banner-slides.update-slide');
            Route::post('banner-slides/{slideId}/toggle', [BannerSlideshowController::class, 'toggleSlide'])->name('banner-slides.toggle');
            Route::post('banner-slides/{slideId}/reorder', [BannerSlideshowController::class, 'reorderSlide'])->name('banner-slides.reorder');
            Route::delete('banner-slides/{slideId}', [BannerSlideshowController::class, 'destroySlide'])->name('banner-slides.destroy');
            Route::post('banner-slides/playback', [BannerSlideshowController::class, 'updatePlayback'])->name('banner-slides.playback');
            Route::post('banner-slides/reset', [BannerSlideshowController::class, 'reset'])->name('banner-slides.reset');
            Route::get('quotes', [MobileQuoteController::class, 'index'])->name('quotes');
            Route::post('quotes/playback', [MobileQuoteController::class, 'updatePlayback'])->name('quotes.playback');
            Route::post('quotes', [MobileQuoteController::class, 'store'])->name('quotes.store');
            Route::post('quotes/{quoteId}/update', [MobileQuoteController::class, 'update'])->name('quotes.update');
            Route::post('quotes/{quoteId}/toggle', [MobileQuoteController::class, 'toggle'])->name('quotes.toggle');
            Route::delete('quotes/{quoteId}', [MobileQuoteController::class, 'destroy'])->name('quotes.destroy');
            Route::get('app-appearance', [AppAppearanceController::class, 'edit'])->name('app-appearance');
            Route::post('app-appearance', [AppAppearanceController::class, 'update'])->name('app-appearance.update');
            Route::post('app-appearance/reset', [AppAppearanceController::class, 'reset'])->name('app-appearance.reset');
            Route::get('theme-modes', [ThemeModeController::class, 'index'])->name('theme-modes');
            Route::post('theme-modes', [ThemeModeController::class, 'store'])->name('theme-modes.store');
            Route::post('theme-modes/reset', [ThemeModeController::class, 'reset'])->name('theme-modes.reset');
            Route::post('theme-modes/{key}/update', [ThemeModeController::class, 'update'])->name('theme-modes.update');
            Route::post('theme-modes/{key}/reset-one', [ThemeModeController::class, 'resetTheme'])->name('theme-modes.reset-theme');
            Route::post('theme-modes/{key}/toggle', [ThemeModeController::class, 'toggle'])->name('theme-modes.toggle');
            Route::delete('theme-modes/{key}', [ThemeModeController::class, 'destroy'])->name('theme-modes.destroy');
        });


        Route::controller(SocialMarketingController::class)->prefix('social-marketing')->name('social-marketing.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('{socialReward}', 'show')->name('show');
            Route::get('{socialReward}/edit', 'edit')->name('edit');
            Route::put('{socialReward}', 'update')->name('update');
            Route::delete('{socialReward}', 'destroy')->name('destroy');
        });

        Route::post('logout', [AdminAuthController::class, 'logout'])->name('logout');
        Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('maintenance/diagnostics', \App\Http\Controllers\Web\SystemDiagnosticsController::class)
            ->middleware('superAdmin')->name('maintenance.diagnostics');
        Route::post('dashboard/summary-detail', [DashboardController::class, 'summaryDetail'])->name('dashboard.summary-detail');
        Route::get('showQR', [DashboardController::class, 'showQR'])->name('showQR');
        Route::prefix('staff-evaluations')->name('staff-evaluations.')->group(function () {
            Route::get('/', [EmployeeEvaluationModuleController::class, 'dashboard'])->name('dashboard');
            Route::get('ai-create', [EvaluationInterviewController::class, 'create'])->name('ai-create');
            Route::post('ai-create', [EvaluationInterviewController::class, 'store'])->name('ai-create.store');
            Route::get('job-descriptions', [EmployeeEvaluationModuleController::class, 'jobDescriptions'])->name('job-descriptions.index');
            Route::get('interviews/{interview}', [EvaluationInterviewController::class, 'show'])->name('interviews.show');
            Route::post('interviews/{interview}/answer', [EvaluationInterviewController::class, 'answer'])->name('interviews.answer');
            Route::get('interviews/{interview}/summary', [EvaluationInterviewController::class, 'summary'])->name('interviews.summary');
            Route::put('interviews/{interview}/summary', [EvaluationInterviewController::class, 'updateSummary'])->name('interviews.summary.update');
            Route::post('interviews/{interview}/confirm', [EvaluationInterviewController::class, 'confirm'])->name('interviews.confirm');
            Route::get('job-descriptions/{jobDescription}/generate-template', [EvaluationAIController::class, 'generate'])->name('templates.generate');
            Route::get('templates', [EmployeeEvaluationModuleController::class, 'templates'])->name('templates.index');
            Route::get('templates/{template}', [EmployeeEvaluationController::class, 'showTemplate'])->name('templates.show');
            Route::put('templates/{template}', [EmployeeEvaluationController::class, 'updateTemplate'])->name('templates.update');
            Route::get('templates/{template}/print-blank', [EmployeeEvaluationController::class, 'printTemplate'])->name('templates.print-blank');
            Route::post('templates/{template}/start', [EmployeeEvaluationController::class, 'start'])->name('templates.start');
            Route::get('history', [EmployeeEvaluationModuleController::class, 'history'])->name('history');
            Route::get('reports', [EmployeeEvaluationModuleController::class, 'reports'])->name('reports');
            Route::get('settings', [EmployeeEvaluationModuleController::class, 'settings'])->name('settings');
            Route::get('evaluations/{evaluation}', [EmployeeEvaluationController::class, 'show'])->name('evaluations.show');
            Route::post('evaluations/{evaluation}', [EmployeeEvaluationController::class, 'submit'])->name('evaluations.submit');
            Route::post('evaluations/{evaluation}/ai-summary', [EmployeeEvaluationController::class, 'summary'])->name('evaluations.ai-summary');
            Route::get('{evaluation}/print', [EmployeeEvaluationController::class, 'print'])->name('print');
        });
            Route::get('employee-chat', [EmployeeChatController::class, 'index'])->name('employee-chat');
            Route::get('employee-chat/staff', [EmployeeChatController::class, 'staff'])->name('employee-chat.staff');
            Route::get('employee-chat/messages', [EmployeeChatController::class, 'messages'])->name('employee-chat.messages');
            Route::post('employee-chat/messages', [EmployeeChatController::class, 'store'])->name('employee-chat.store');
        Route::get('d-card-print', [DCardPrintController::class, 'index'])->name('d-card-print.index');
        Route::post('d-card-print/employees', [DCardPrintController::class, 'store'])->name('d-card-print.employees.store');
        Route::put('d-card-print/employees/{employee}', [DCardPrintController::class, 'update'])->name('d-card-print.employees.update');
        Route::delete('d-card-print/employees/{employee}', [DCardPrintController::class, 'destroy'])->name('d-card-print.employees.destroy');

        /** Telegram group routes are controlled by their per-role permissions. */
        Route::resource('telegram-groups', TelegramGroupController::class)->except(['show', 'destroy']);
        Route::post('telegram-groups/send-test', [TelegramGroupController::class, 'sendTestMessage'])->name('telegram-groups.send-test');
        Route::get('telegram-groups/toggle-status/{id}', [TelegramGroupController::class, 'toggleStatus'])->name('telegram-groups.toggle-status');
        Route::get('telegram-groups/test/{id}', [TelegramGroupController::class, 'test'])->name('telegram-groups.test');
        Route::get('telegram-groups/delete/{id}', [TelegramGroupController::class, 'delete'])->name('telegram-groups.delete');

        /** Telegram Notification Rules (Decoupled Event-to-Channel Routing) */
        Route::resource('telegram-rules', TelegramNotificationRuleController::class)->except(['show', 'destroy']);
        Route::post('telegram-rules/sync-default', [TelegramNotificationRuleController::class, 'syncDefault'])->name('telegram-rules.sync-default');
        Route::get('telegram-rules/toggle-status/{id}', [TelegramNotificationRuleController::class, 'toggleStatus'])->name('telegram-rules.toggle-status');
        Route::get('telegram-rules/test/{id}', [TelegramNotificationRuleController::class, 'testRule'])->name('telegram-rules.test');
        Route::get('telegram-rules/delete/{id}', [TelegramNotificationRuleController::class, 'delete'])->name('telegram-rules.delete');

        /** Telegram Dynamic Scheduled Reports */
        Route::resource('telegram-schedules', TelegramReportScheduleController::class)->except(['show', 'destroy']);
        Route::get('telegram-schedules/toggle-status/{id}', [TelegramReportScheduleController::class, 'toggleStatus'])->name('telegram-schedules.toggle-status');
        Route::post('telegram-schedules/send-now/{id}', [TelegramReportScheduleController::class, 'sendNow'])->name('telegram-schedules.send-now');
        Route::get('telegram-schedules/delete/{id}', [TelegramReportScheduleController::class, 'delete'])->name('telegram-schedules.delete');

        /** Staff & Budget Requests (បែបបទស្នើសុំ និងដោះស្រាយសំណើបុគ្គលិក / ស្នើសុំថវិកា) */
        Route::prefix('staff-requests')->name('staff-requests.')->group(function () {
            Route::get('/', [StaffRequestController::class, 'index'])->name('index');
            Route::get('create', [StaffRequestController::class, 'create'])->name('create');
            Route::post('/', [StaffRequestController::class, 'store'])->name('store');
            Route::get('print-blank', [StaffRequestController::class, 'printBlank'])->name('print-blank');
            Route::get('{id}', [StaffRequestController::class, 'show'])->whereNumber('id')->name('show');
            Route::get('{id}/edit', [StaffRequestController::class, 'edit'])->whereNumber('id')->name('edit');
            Route::put('{id}', [StaffRequestController::class, 'update'])->whereNumber('id')->name('update');
            Route::post('{id}/workflow', [StaffRequestController::class, 'updateWorkflow'])->whereNumber('id')->name('workflow');
            Route::get('{id}/print', [StaffRequestController::class, 'printView'])->whereNumber('id')->name('print');
            Route::get('{id}/word', [StaffRequestController::class, 'exportWord'])->whereNumber('id')->name('word');
            Route::get('{id}/attachment/{index}', [StaffRequestController::class, 'downloadAttachment'])->whereNumber(['id', 'index'])->name('attachment');
            Route::match(['get', 'delete'], 'delete/{id}', [StaffRequestController::class, 'delete'])->whereNumber('id')->name('delete');
        });

        Route::group(['middleware' => 'superAdmin'], function () {


            /** User route */
            Route::resource('users', AdminController::class);
            Route::get('users/toggle-status/{id}', [AdminController::class, 'toggleStatus'])->name('users.toggle-status');
            Route::get('users/delete/{id}', [AdminController::class, 'delete'])->name('users.delete');
            Route::post('users/change-password/{userId}', [AdminController::class, 'changePassword'])->name('users.change-password');

            /** company route */
            Route::resource('company', CompanyController::class);

            /** branch route */
            Route::resource('branch', BranchController::class);
            Route::get('branch/toggle-status/{id}', [BranchController::class, 'toggleStatus'])->name('branch.toggle-status');
            Route::get('branch/delete/{id}', [BranchController::class, 'delete'])->name('branch.delete');

            /** app settings */
            Route::get('app-settings/index', [AppSettingController::class, 'index'])->name('app-settings.index');
            Route::get('app-settings/toggle-status/{id}', [AppSettingController::class, 'toggleStatus'])->name('app-settings.toggle-status');
            Route::post('app-settings/android-apk', [AppSettingController::class, 'updateAndroidApk'])->name('app-settings.android-apk.update');
            Route::post('app-settings/app-version', [AppSettingController::class, 'updateAppVersion'])->name('app-settings.app-version.update');
            Route::post('app-settings/send-update-alert', [AppSettingController::class, 'sendAppUpdateAlert'])->name('app-settings.send-update-alert');

            /** Telegram employee administration routes remain super-admin only. */
            Route::get('telegram-employees', [TelegramEmployeeController::class, 'index'])->name('telegram-employees.index');
            Route::get('telegram-employees/detail/{type}', [TelegramEmployeeController::class, 'detail'])->name('telegram-employees.detail');
            Route::post('telegram-employees/sync-starts', [TelegramEmployeeController::class, 'syncStarts'])->name('telegram-employees.sync-starts');
            Route::put('telegram-employees/{employee}', [TelegramEmployeeController::class, 'update'])->name('telegram-employees.update');
            Route::delete('telegram-employees/{employee}/unlink', [TelegramEmployeeController::class, 'unlink'])->name('telegram-employees.unlink');
            Route::post('telegram-employees/{employee}/send', [TelegramEmployeeController::class, 'send'])->name('telegram-employees.send');
            Route::post('telegram-employees/broadcast', [TelegramEmployeeController::class, 'broadcast'])->name('telegram-employees.broadcast');

            /** General settings */
            Route::resource('general-settings', GeneralSettingController::class);
            Route::get('general-settings/delete/{id}', [GeneralSettingController::class, 'delete'])->name('general-settings.delete');

            /** app settings */
            Route::get('feature/index', [FeatureController::class, 'index'])->name('feature.index');
            Route::put('feature/status', [FeatureController::class, 'updateStatus'])->name('feature.status.update');

            /** roles & permissions route */
            Route::resource('roles', RoleController::class);
            Route::get('roles/toggle-status/{id}', [RoleController::class, 'toggleStatus'])->name('roles.toggle-status');
            Route::get('roles/delete/{id}', [RoleController::class, 'delete'])->name('roles.delete');
            Route::get('roles/permissions/{roleId}', [RoleController::class, 'createPermission'])->name('roles.permission');
            Route::put('roles/assign-permissions/{roleId}', [RoleController::class, 'assignPermissionToRole'])->name('role.assign-permissions');


        });

        /** Company Enterprise Documents & Compliance */
        Route::prefix('company-documents')->name('company-documents.')->group(function () {
            Route::get('/', [CompanyDocumentController::class, 'index'])->name('index');
            Route::post('/', [CompanyDocumentController::class, 'store'])->name('store');
            Route::get('alerts', [CompanyDocumentController::class, 'expiringAlerts'])->name('alerts');
            Route::get('{id}', [CompanyDocumentController::class, 'show'])->name('show');
            Route::put('{id}', [CompanyDocumentController::class, 'update'])->name('update');
            Route::delete('{id}', [CompanyDocumentController::class, 'destroy'])->name('destroy');
            Route::get('{id}/download', [CompanyDocumentController::class, 'download'])->name('download');
            Route::get('{id}/preview', [CompanyDocumentController::class, 'preview'])->name('preview');
        });

        /** Employee Location Logs */
        Route::get('employee/location-logs', [UserController::class, 'logs'])->name('employee.log');
        Route::get('live-map', [LiveMapController::class, 'index'])->name('live-map');
        Route::get('live-map/locations', [LiveMapController::class, 'locations'])->name('live-map.locations');
        /** Employees route */
        Route::get('employees/profile-directory', [EmployeeProfileController::class, 'index'])->name('employees.profile.index');
        Route::prefix('employees/{employee}/profile')->name('employees.profile.')->group(function () {
            Route::get('/', [EmployeeProfileController::class, 'show'])->name('show');
            Route::post('form-records', [EmployeeProfileController::class, 'savePrintForm'])->name('form-records.store');
            Route::post('form-records/warning-number', [EmployeeProfileController::class, 'reserveWarningNumber'])->name('form-records.warning-number');
            Route::get('form-records', [EmployeeProfileController::class, 'printFormHistory'])->name('form-records.index');
            Route::post('print-records', [EmployeeProfileController::class, 'recordPrint'])->name('print-records.store');
            Route::get('salary-certificate/word', [EmployeeProfileController::class, 'downloadSalaryCertificateWord'])->name('salary-certificate.word');
            Route::get('employment-certificate/word', [EmployeeProfileController::class, 'downloadEmploymentCertificateWord'])->name('employment-certificate.word');
            Route::put('/', [EmployeeProfileController::class, 'updateProfile'])->name('update');
            Route::post('rehire', [EmployeeProfileController::class, 'rehire'])->name('rehire');
            Route::post('employment-periods', [EmployeeProfileController::class, 'storeHistoricalEmploymentPeriod'])->name('employment-periods.store');
            Route::patch('employment-periods/{period}', [EmployeeProfileController::class, 'updateEndedEmploymentPeriod'])->name('employment-periods.update');
            Route::post('employment-history', [EmployeeProfileController::class, 'storeEmployment'])->name('employment.store');
            Route::patch('salary-history/{salary}/status', [EmployeeProfileController::class, 'updateSalaryStatus'])->name('salary.status');
            Route::post('salary-history', [EmployeeProfileController::class, 'storeSalary'])->name('salary.store');
            Route::get('salary-history/{salary}/edit', [EmployeeProfileController::class, 'editSalaryHistory'])->name('salary.edit');
            Route::put('salary-history/{salary}', [EmployeeProfileController::class, 'updateSalaryHistory'])->name('salary.update');
            Route::delete('salary-history/{salary}', [EmployeeProfileController::class, 'deleteSalaryHistory'])->name('salary.destroy');
            Route::post('interviews', [EmployeeProfileController::class, 'storeInterview'])->name('interviews.store');
            Route::post('department-defaults', [EmployeeProfileController::class, 'applyDepartmentDefaults'])->name('department-defaults.apply');
            Route::put('responsibilities/{responsibility}', [EmployeeProfileController::class, 'updateResponsibility'])->name('responsibilities.update');
            Route::delete('responsibilities/{responsibility}', [EmployeeProfileController::class, 'destroyResponsibility'])->name('responsibilities.destroy');
            Route::post('responsibilities', [EmployeeProfileController::class, 'storeResponsibility'])->name('responsibilities.store');
            Route::put('kpis/{kpi}', [EmployeeProfileController::class, 'updateKpi'])->name('kpis.update');
            Route::delete('kpis/{kpi}', [EmployeeProfileController::class, 'destroyKpi'])->name('kpis.destroy');
            Route::post('kpis', [EmployeeProfileController::class, 'storeKpi'])->name('kpis.store');
            Route::post('performance-reviews', [EmployeeProfileController::class, 'storeReview'])->name('reviews.store');
            Route::post('training', [EmployeeProfileController::class, 'storeTraining'])->name('training.store');
            Route::post('rewards', [EmployeeProfileController::class, 'storeReward'])->name('rewards.store');
            Route::post('discipline', [EmployeeProfileController::class, 'storeDiscipline'])->name('discipline.store');
            Route::put('discipline/{discipline}', [EmployeeProfileController::class, 'updateDiscipline'])->name('discipline.update');
            Route::delete('discipline/{discipline}', [EmployeeProfileController::class, 'destroyDiscipline'])->name('discipline.destroy');
            Route::get('discipline/{discipline}/attachment', [EmployeeProfileController::class, 'viewDisciplineAttachment'])->name('discipline.attachment');
            Route::post('overview-notes', [EmployeeProfileController::class, 'storeOverviewNote'])->name('overview-notes.store');
            Route::put('overview-notes/{overviewNote}', [EmployeeProfileController::class, 'updateOverviewNote'])->name('overview-notes.update');
            Route::delete('overview-notes/{overviewNote}', [EmployeeProfileController::class, 'destroyOverviewNote'])->name('overview-notes.destroy');
            Route::post('goals', [EmployeeProfileController::class, 'storeGoal'])->name('goals.store');
            Route::post('improvement-plans', [EmployeeProfileController::class, 'storeImprovementPlan'])->name('improvement-plans.store');
            Route::post('documents', [EmployeeProfileController::class, 'storeDocument'])->name('documents.store');
            Route::get('documents/{document}/view', [EmployeeProfileController::class, 'viewDocument'])->name('documents.view');
            Route::put('documents/{document}', [EmployeeProfileController::class, 'updateDocument'])->name('documents.update');
            Route::delete('documents/{document}', [EmployeeProfileController::class, 'destroyDocument'])->name('documents.destroy');
            Route::post('contract', [EmployeeProfileController::class, 'saveContract'])->name('contract.save');
            Route::get('documents/{document}/download', [EmployeeProfileController::class, 'downloadDocument'])->name('documents.download');
        });

        /** Expiring Contracts & HR Renewal Appointments */
        Route::prefix('contract-renewals')->name('contract-renewals.')->group(function () {
            Route::get('/', [ContractRenewalController::class, 'index'])->name('index');
            Route::post('{employee}/schedule', [ContractRenewalController::class, 'storeSchedule'])->name('schedule');
            Route::post('appointments/{appointment}/reschedule', [ContractRenewalController::class, 'reschedule'])->name('reschedule');
            Route::post('appointments/{appointment}/complete', [ContractRenewalController::class, 'complete'])->name('complete');
            Route::post('appointments/{appointment}/cancel', [ContractRenewalController::class, 'cancel'])->name('cancel');
            Route::get('appointments/{appointment}/history', [ContractRenewalController::class, 'history'])->name('history');
            Route::get('{employee}/employee-preview', [ContractRenewalController::class, 'employeePreview'])->name('employee-preview');
        });
        Route::get('employees/calendar', [UserController::class, 'calendar'])->name('employees.calendar');
        Route::resource('employees', UserController::class);
        Route::get('employees/toggle-status/{id}', [UserController::class, 'toggleStatus'])->name('employees.toggle-status');
        Route::get('employees/toggle-holiday-checkin/{id}', [UserController::class, 'toggleHolidayCheckIn'])->name('employees.toggle-holiday-checkin');
        Route::get('employees/delete/{id}', [UserController::class, 'delete'])->name('employees.delete');
        Route::get('employees/change-workspace/{id}', [UserController::class, 'changeWorkSpace'])->name('employees.change-workspace');
        Route::get('employees/get-company-employee/{branchId}', [UserController::class, 'getAllCompanyEmployeeDetail'])->name('employees.getAllCompanyUsers');
        Route::get('employees/get-branch-employee/{branchId}', [UserController::class, 'getAllBranchEmployees'])->name('employees.getAllBranchEmployees');
        Route::post('employees/change-password/{userId}', [UserController::class, 'changePassword'])->name('employees.change-password');
        Route::get('employees/force-logout/{userId}', [UserController::class, 'forceLogOutEmployee'])->name('employees.force-logout');
        Route::get('employees/get-all-employees/{departmentId}', [UserController::class, 'getAllEmployeeByDepartmentId'])->name('employees.getAllUsersByDepartmentId');
        Route::post('employees/fetch-employees-by-department', [UserController::class, 'fetchEmployeesByDepartment'])->name('employees.fetchByDepartment');
        Route::post('employees/fetch-employees-by-departments', [UserController::class, 'fetchDepartmentEmployees'])->name('employees.getByDepartment');
        Route::get('employees/device-activities/{id}', [UserController::class, 'getDeviceAndActivities'])->name('employees.device-activities');
        Route::post('employees/{id}/revoke-session/{tokenId}', [UserController::class, 'revokeSessionToken'])->name('employees.revoke-session');

        Route::get('face-kiosks', [FaceKioskController::class, 'index'])->name('face-kiosks.index');
        Route::post('face-kiosks/devices', [FaceKioskController::class, 'storeDevice'])->name('face-kiosks.devices.store');
        Route::post('face-kiosks/devices/{device}/rotate-token', [FaceKioskController::class, 'rotateToken'])->name('face-kiosks.devices.rotate');
        Route::patch('face-kiosks/devices/{device}/pin', [FaceKioskController::class, 'updatePin'])->name('face-kiosks.devices.pin');
        Route::patch('face-kiosks/devices/{device}/toggle', [FaceKioskController::class, 'toggle'])->name('face-kiosks.devices.toggle');


        /** Department route */
        Route::get('departments/export/table', [DepartmentController::class, 'export'])->name('departments.export');
        Route::get('departments/positions/{position}/assignment', [DepartmentPositionController::class, 'options'])->name('departments.position-assignment');
        Route::patch('departments/positions/{position}/assignment', [DepartmentPositionController::class, 'update']);
        Route::get('departments/{id}/employees', [DepartmentEmployeeController::class, 'index'])->name('departments.employees');
        Route::patch('departments/{id}/employees/bulk-move', [DepartmentEmployeeController::class, 'bulkMove'])->name('departments.employees.bulk-move');
        Route::get('departments/employees/{employee}/assignment', [DepartmentEmployeeController::class, 'options'])->name('departments.employee-assignment');
        Route::patch('departments/employees/{employee}/assignment', [DepartmentEmployeeController::class, 'update']);
        Route::get('departments/{id}/performance-defaults', [DepartmentController::class, 'performanceDefaults'])->name('departments.performance-defaults');
        Route::post('departments/{id}/performance-defaults', [DepartmentController::class, 'applyPerformanceDefaults'])->name('departments.performance-defaults.apply');
        Route::resource('departments', DepartmentController::class);
        Route::get('departments/toggle-status/{id}', [DepartmentController::class, 'toggleStatus'])->name('departments.toggle-status');
        Route::match(['get', 'delete'], 'departments/delete/{id}', [DepartmentController::class, 'delete'])->name('departments.delete');
        Route::get('departments/get-All-Departments/{branchId}', [DepartmentController::class, 'getAllDepartmentsByBranchId'])->name('departments.getAllDepartmentsByBranchId');


        /** post route */
        Route::resource('posts', PostController::class);
        Route::get('posts/toggle-status/{id}', [PostController::class, 'toggleStatus'])->name('posts.toggle-status');
        Route::get('posts/delete/{id}', [PostController::class, 'delete'])->name('posts.delete');
        Route::get('posts/get-All-posts/{deptId}', [PostController::class, 'getAllPostsByBranchId'])->name('posts.getAllPostsByBranchId');


        /** office_time route */
        Route::resource('office-times', OfficeTimeController::class);
        Route::get('office-times/{id}/employees', [OfficeTimeController::class, 'employees'])->name('office-times.employees');
        Route::get('office-times/toggle-status/{id}', [OfficeTimeController::class, 'toggleStatus'])->name('office-times.toggle-status');
        Route::get('office-times/delete/{id}', [OfficeTimeController::class, 'confirmDelete'])->name('office-times.delete');

        /** branch_router route */
        Route::resource('routers', RouterController::class);
        Route::get('routers/toggle-status/{id}', [RouterController::class, 'toggleStatus'])->name('routers.toggle-status');
        Route::get('routers/delete/{id}', [RouterController::class, 'delete'])->name('routers.delete');

        /** holiday route */
        Route::get('holidays/import-csv', [HolidayController::class, 'holidayImport'])->name('holidays.import-csv.show');
        Route::post('holidays/import-csv', [HolidayController::class, 'importHolidays'])->name('holidays.import-csv.store');
        Route::resource('holidays', HolidayController::class);
        Route::get('holidays/toggle-status/{id}', [HolidayController::class, 'toggleStatus'])->name('holidays.toggle-status');
        Route::get('holidays/delete/{id}', [HolidayController::class, 'delete'])->name('holidays.delete');


        /** Leave route */
        Route::get('leaves/export-excel', [LeaveTypeController::class, 'export'])->name('leaves.export-excel');
        Route::post('leaves/import-excel', [LeaveTypeController::class, 'import'])->name('leaves.import-excel');
        Route::resource('leaves', LeaveTypeController::class);
        Route::get('leaves/toggle-status/{id}', [LeaveTypeController::class, 'toggleStatus'])->name('leaves.toggle-status');
        Route::get('leaves/toggle-early-exit/{id}', [LeaveTypeController::class, 'toggleEarlyExit'])->name('leaves.toggle-early-exit');
        Route::get('leaves/delete/{id}', [LeaveTypeController::class, 'delete'])->name('leaves.delete');
        Route::delete('leaves/delete/{id}', [LeaveTypeController::class, 'delete']);
        Route::get('leaves/get-leave-types/{earlyExitStatus}', [LeaveTypeController::class, 'getLeaveTypesBasedOnEarlyExitStatus']);
        Route::get('leaves/get-gender-leave-types/{branchId}/{gender}', [LeaveTypeController::class, 'getGenderSpecificLeaveTypes'])->name('leaves.gender-data');
        Route::get('leaves/get-employee-leave-types/{employeeId}', [LeaveTypeController::class, 'getEmployeeLeaveTypes'])->name('leaves.employee-data');

        /** Company Content Management route */
                /** App Link Management route */
        Route::resource('app-links', AppLinkController::class);
        Route::get('app-links/toggle-status/{id}', [AppLinkController::class, 'toggleStatus'])->name('app-links.toggle-status');
        Route::get('app-links/delete/{id}', [AppLinkController::class, 'delete'])->name('app-links.delete');

        /** Repair Management routes */
        Route::group([
            'prefix' => 'repair',
            'as' => 'repair.',
        ], function () {
            Route::get('/', [RepairDashboardController::class, 'index'])->name('dashboard');
            Route::get('/dashboard', [RepairDashboardController::class, 'index']);
        });

        /** Repair Price Management routes */
        Route::prefix('repair-price')->name('repair-price.')->group(function () {
            Route::get('/', [RepairPriceWebController::class, 'index'])->name('index');
            Route::get('import', [RepairPriceWebController::class, 'import'])->name('import');
            Route::post('import', [RepairPriceWebController::class, 'processImport'])->name('import.process');
            Route::get('sample-template', [RepairPriceWebController::class, 'downloadSample'])->name('sample-template');
            Route::post('catalog/{entity}/import', [\App\Http\Controllers\Web\RepairCatalogTransferController::class, 'import'])->name('catalog.import');
            Route::get('catalog/{entity}/export', [\App\Http\Controllers\Web\RepairCatalogTransferController::class, 'export'])->name('catalog.export');
            Route::post('types', [\App\Http\Controllers\Web\RepairCatalogWebController::class, 'storeType'])->name('types.store');
            Route::put('types/{id}', [\App\Http\Controllers\Web\RepairCatalogWebController::class, 'updateType'])->name('types.update');
            Route::delete('types/delete/{id}', [\App\Http\Controllers\Web\RepairCatalogWebController::class, 'deleteType'])->name('types.delete');
            Route::post('series', [\App\Http\Controllers\Web\RepairCatalogWebController::class, 'storeSeries'])->name('series.store');
            Route::put('series/{id}', [\App\Http\Controllers\Web\RepairCatalogWebController::class, 'updateSeries'])->name('series.update');
            Route::delete('series/delete/{id}', [\App\Http\Controllers\Web\RepairCatalogWebController::class, 'deleteSeries'])->name('series.delete');
            Route::post('brands', [RepairPriceWebController::class, 'storeBrand'])->name('brands.store');
            Route::put('brands/{id}', [RepairPriceWebController::class, 'updateBrand'])->name('brands.update');
            Route::delete('brands/delete/{id}', [RepairPriceWebController::class, 'deleteBrand'])->name('brands.delete');
            Route::post('categories', [RepairPriceWebController::class, 'storeCategory'])->name('categories.store');
            Route::put('categories/{id}', [RepairPriceWebController::class, 'updateCategory'])->name('categories.update');
            Route::delete('categories/delete/{id}', [RepairPriceWebController::class, 'deleteCategory'])->name('categories.delete');
            Route::post('devices', [RepairPriceWebController::class, 'storeDevice'])->name('devices.store');
            Route::put('devices/{id}', [RepairPriceWebController::class, 'updateDevice'])->name('devices.update');
            Route::delete('devices/delete/{id}', [RepairPriceWebController::class, 'deleteDevice'])->name('devices.delete');
            Route::post('services', [RepairPriceWebController::class, 'storeService'])->name('services.store');
            Route::put('services/{id}', [RepairPriceWebController::class, 'updateService'])->name('services.update');
            Route::delete('services/delete/{id}', [RepairPriceWebController::class, 'deleteService'])->name('services.delete');
            Route::post('prices', [RepairPriceWebController::class, 'storePrice'])->name('prices.store');
            Route::put('prices/{id}', [RepairPriceWebController::class, 'updatePrice'])->name('prices.update');
            Route::delete('prices/delete/{id}', [RepairPriceWebController::class, 'deletePrice'])->name('prices.delete');
            Route::get('ajax/series/{brandId}', [RepairPriceWebController::class, 'getSeriesByBrand'])->name('ajax.series');
        });


        Route::resource('static-page-contents', StaticPageContentController::class);
        Route::get('static-page-contents/toggle-status/{id}', [StaticPageContentController::class, 'toggleStatus'])->name('static-page-contents.toggle-status');
        Route::get('static-page-contents/delete/{id}', [StaticPageContentController::class, 'delete'])->name('static-page-contents.delete');

        /** Notification route */
        Route::get('notifications/get-nav-notification', [NotificationController::class, 'getNotificationForNavBar'])->name('nav-notifications');
        Route::resource('notifications', NotificationController::class);
        Route::get('notifications/toggle-status/{id}', [NotificationController::class, 'toggleStatus'])->name('notifications.toggle-status');
        Route::get('notifications/delete/{id}', [NotificationController::class, 'delete'])->name('notifications.delete');
        Route::get('notifications/send-notification/{id}', [NotificationController::class, 'sendNotificationToAllCompanyUser'])->name('notifications.send-notification');

        /** Attendance route */
        Route::put('employees/night-attendance/{id}', [AttendanceController::class, 'updateNightAttendance'])->name('night_attendances.update');

        Route::get('attendances/leave-details', [AttendanceController::class, 'leaveDetails'])->name('attendances.leave-details');
        Route::get('attendances/copy-export', [AttendanceController::class, 'copyExport'])->name('attendances.copy-export');
        Route::get('attendance-monthly', [AttendanceMonthlyController::class, 'index'])->name('attendance-monthly.index');
        Route::get('payroll-dashboard', [PayrollDashboardController::class, 'index'])->name('payroll-dashboard.index');
        Route::redirect('payroll-dashboard/clone', '/admin/payroll-dashboard')->name('payroll-dashboard.clone');
        Route::get('monthly-payroll', [MonthlyPayrollController::class, 'index'])->name('monthly-payroll.index');
        Route::post('monthly-payroll/{payslipId}/incentive', [MonthlyPayrollController::class, 'updateIncentive'])->whereNumber('payslipId')->name('monthly-payroll.incentive');
        Route::post('monthly-payroll/generate', [MonthlyPayrollController::class, 'generate'])->name('monthly-payroll.generate');
        Route::post('monthly-payroll/import', [MonthlyPayrollController::class, 'importDirect'])->name('monthly-payroll.import');
        Route::get('monthly-payroll/import-template', [MonthlyPayrollController::class, 'importDirectTemplate'])->name('monthly-payroll.import-template');
        Route::post('monthly-payroll/records/{recordId}/regenerate', [MonthlyPayrollController::class, 'regenerate'])->whereNumber('recordId')->name('monthly-payroll.regenerate');
        Route::delete('monthly-payroll/records/{recordId}', [MonthlyPayrollController::class, 'destroyRecord'])->whereNumber('recordId')->name('monthly-payroll.records.destroy');
        Route::post('monthly-payroll/records/{recordId}/status', [MonthlyPayrollController::class, 'updateRecordStatus'])->whereNumber('recordId')->name('monthly-payroll.records.status');
        Route::post('monthly-payroll/records/{recordId}/revert-payments', [MonthlyPayrollController::class, 'revertPayments'])->whereNumber('recordId')->name('monthly-payroll.records.revert-payments');
        Route::get('monthly-payroll/preview/{token}', [MonthlyPayrollController::class, 'preview'])->name('monthly-payroll.preview');
        Route::get('monthly-payroll/preview/{token}/import-template', [MonthlyPayrollController::class, 'importTemplate'])->name('monthly-payroll.preview.import-template');
        Route::post('monthly-payroll/preview/{token}/import', [MonthlyPayrollController::class, 'importPreview'])->name('monthly-payroll.preview.import');
        Route::post('monthly-payroll/preview/{token}/save', [MonthlyPayrollController::class, 'savePreview'])->name('monthly-payroll.preview.save');

        /** Rest days allowed per month */
        Route::get('monthly-rest-days', [\App\Http\Controllers\Web\MonthlyRestDayController::class, 'index'])->name('monthly-rest-days.index');
        Route::put('monthly-rest-days', [\App\Http\Controllers\Web\MonthlyRestDayController::class, 'update'])->name('monthly-rest-days.update');
        Route::put('monthly-rest-days/conditions', [\App\Http\Controllers\Web\MonthlyRestDayController::class, 'updateConditions'])->name('monthly-rest-days.conditions');
        Route::post('monthly-rest-days/rules', [\App\Http\Controllers\Web\MonthlyRestDayController::class, 'storeRule'])->name('monthly-rest-days.rules.store');
        Route::delete('monthly-rest-days/rules/{rule}', [\App\Http\Controllers\Web\MonthlyRestDayController::class, 'destroyRule'])->whereNumber('rule')->name('monthly-rest-days.rules.destroy');

        /** Payday Queue & Waiting Management System */
        Route::get('payroll-queue', [PayrollQueueController::class, 'index'])->name('payroll-queue.index');
        Route::get('payroll-queue/dashboard', [PayrollQueueController::class, 'index'])->name('payroll-queue.dashboard');
        Route::get('payroll-queue/lists', [PayrollQueueController::class, 'sessions'])->name('payroll-queue.sessions.index');
        Route::post('payroll-queue/sessions', [PayrollQueueController::class, 'storeSession'])->name('payroll-queue.sessions.store');
        Route::get('payroll-queue/sessions/{sessionId}', [PayrollQueueController::class, 'showSession'])->whereNumber('sessionId')->name('payroll-queue.sessions.show');
        Route::post('payroll-queue/sessions/{sessionId}/update-counters', [PayrollQueueController::class, 'updateCounters'])->whereNumber('sessionId')->name('payroll-queue.sessions.update-counters');
        Route::get('payroll-queue/sessions/delete/{sessionId}', [PayrollQueueController::class, 'destroySession'])->whereNumber('sessionId')->name('payroll-queue.sessions.delete');
        Route::delete('payroll-queue/sessions/{sessionId}', [PayrollQueueController::class, 'destroySession'])->whereNumber('sessionId')->name('payroll-queue.sessions.destroy');
        Route::post('payroll-queue/{sessionId}/send-invites', [PayrollQueueController::class, 'sendInvites'])->whereNumber('sessionId')->name('payroll-queue.send-invites');
        Route::post('payroll-queue/{sessionId}/employees', [PayrollQueueController::class, 'addSessionEmployee'])->whereNumber('sessionId')->name('payroll-queue.employees.store');
        Route::put('payroll-queue/{sessionId}/employees/{employeeId}', [PayrollQueueController::class, 'updateSessionEmployee'])->whereNumber('sessionId')->whereNumber('employeeId')->name('payroll-queue.employees.update');
        Route::delete('payroll-queue/{sessionId}/employees/{employeeId}', [PayrollQueueController::class, 'removeSessionEmployee'])->whereNumber('sessionId')->whereNumber('employeeId')->name('payroll-queue.employees.destroy');
        Route::get('payroll-queue/{sessionId}/employees/export-columns', [PayrollQueueController::class, 'employeeExportColumns'])->whereNumber('sessionId')->name('payroll-queue.employees.export-columns');
        Route::get('payroll-queue/{sessionId}/live-status', [PayrollQueueController::class, 'liveStatus'])->name('payroll-queue.live-status');
        Route::post('payroll-queue/{sessionId}/call-next', [PayrollQueueController::class, 'callNext'])->name('payroll-queue.call-next');
        Route::post('payroll-queue/{sessionId}/choose-employee', [PayrollQueueController::class, 'chooseEmployee'])->whereNumber('sessionId')->name('payroll-queue.choose-employee');
        Route::post('payroll-queue/ticket/{ticketId}/recall', [PayrollQueueController::class, 'recallTicket'])->name('payroll-queue.recall');
        Route::post('payroll-queue/ticket/{ticketId}/skip', [PayrollQueueController::class, 'skipTicket'])->name('payroll-queue.skip');
        Route::get('payroll-queue/ticket/{ticketId}/breakdown', [PayrollQueueController::class, 'getPayslipBreakdown'])->name('payroll-queue.breakdown');
        Route::post('payroll-queue/ticket/{ticketId}/quick-update', [PayrollQueueController::class, 'quickUpdatePayroll'])->name('payroll-queue.quick-update');
        Route::post('payroll-queue/ticket/{ticketId}/disburse', [PayrollQueueController::class, 'disburseSalary'])->name('payroll-queue.disburse');
        Route::get('payroll-queue/ticket/{ticketId}/print-slip', [PayrollQueueController::class, 'printSlip'])->name('payroll-queue.print-slip');
        Route::get('payroll-queue/{sessionId}/display', [PayrollQueueController::class, 'display'])->name('payroll-queue.display');
        Route::get('payroll-queue/reception-monitor-16-9', [PayrollQueueController::class, 'receptionMonitor'])->name('payroll-queue.reception-monitor');
        Route::get('attendance-monthly/filter-options', [AttendanceMonthlyController::class, 'filterOptions'])->name('attendance-monthly.filter-options');
        Route::get('attendance-monthly/controls', [AttendanceSettingController::class, 'monthlyControls'])->name('attendance-monthly.controls');
        Route::put('attendance-monthly/controls', [AttendanceSettingController::class, 'updateMonthlyControls'])->name('attendance-monthly.controls.update');
        Route::prefix('attendance/popup-videos')->name('attendance.popup-videos.')->controller(AttendancePopupVideoController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('{popupVideo}/edit', 'edit')->name('edit');
            Route::put('{popupVideo}', 'update')->name('update');
            Route::post('{popupVideo}/toggle', 'toggle')->name('toggle');
            Route::delete('{popupVideo}', 'destroy')->name('destroy');
        });
        Route::resource('attendances', AttendanceController::class);
        Route::get('employees/attendance/check-in/{companyId}/{userId}', [AttendanceController::class, 'checkInEmployee'])->name('employees.check-in');
        Route::get('employees/attendance/check-out/{companyId}/{userId}', [AttendanceController::class, 'checkOutEmployee'])->name('employees.check-out');
        Route::get('employees/attendance/delete/{id}', [AttendanceController::class, 'delete'])->name('attendance.delete');
        Route::get('employees/attendance/change-status/{id}', [AttendanceController::class, 'changeAttendanceStatus'])->name('attendances.change-status');
        Route::post('employees/attendance/quick-approved-leave', [AttendanceController::class, 'quickApproveLeave'])->name('attendances.quick-approved-leave');
        Route::post('employees/attendance/quick-approved-time-leave', [AttendanceController::class, 'quickApproveTimeLeave'])->name('attendances.quick-approved-time-leave');
        Route::get('employees/attendance/{type}', [AttendanceController::class, 'dashboardAttendance'])->name('dashboard.takeAttendance');

        /** Leave route */
        Route::get('leave-request', [LeaveController::class, 'index'])->name('leave-request.index');
        Route::post('leave-request/store', [LeaveController::class, 'storeLeaveRequest'])->name('employee-leave-request.store');
        Route::get('leave-request/show/{leaveId}', [LeaveController::class, 'show'])->name('leave-request.show');
        Route::get('leave-request/{leaveId}/print', [LeaveController::class, 'print'])->name('leave-request.print');
        Route::put('leave-request/status-update/{leaveRequestId}', [LeaveController::class, 'updateLeaveRequestStatus'])->name('leave-request.update-status');
        Route::get('leave-request/delete/{leaveRequestId}', [LeaveController::class, 'delete'])->name('leave-request.delete');
        Route::get('leave-request/create', [LeaveController::class, 'createLeaveRequest'])->name('leave-request.create');
        Route::get('leave-request/add', [LeaveController::class, 'addLeaveRequest'])->name('leave-request.add');
        Route::post('leave-request/add', [LeaveController::class, 'saveLeaveRequest'])->name('leave-request.save');
        Route::get('leave-request/copy-export', [LeaveController::class, 'copyExport'])->name('leave-request.copy-export');
        Route::get('leave-request/export-data', [LeaveController::class, 'exportData'])->name('leave-request.export-data');
        Route::get('leave-request/export', [LeaveController::class, 'export'])->name('leave-request.export');

        /** Time Leave Route */
        Route::get('time-leave-request', [TimeLeaveController::class, 'index'])->name('time-leave-request.index');
        Route::put('time-leave-request/status-update/{leaveRequestId}', [TimeLeaveController::class, 'updateLeaveRequestStatus'])->name('time-leave-request.update-status');
        Route::get('time-leave-request/show/{leaveId}', [TimeLeaveController::class, 'show'])->name('time-leave-request.show');
        Route::get('time-leave-request/create', [TimeLeaveController::class, 'createLeaveRequest'])->name('time-leave-request.create');
        Route::post('time-leave-request/store', [TimeLeaveController::class, 'storeLeaveRequest'])->name('time-leave-request.store');


        /**logout request Routes */
        Route::get('employee/logout-requests', [EmployeeLogOutRequestController::class, 'getAllCompanyEmployeeLogOutRequest'])->name('logout-requests.index');
        Route::patch('employee/logout-requests/{employeeId}/accept', [EmployeeLogOutRequestController::class, 'acceptLogoutRequest'])->name('logout-requests.accept');

        /** Notice route */
        Route::resource('notices', NoticeController::class);
        Route::post('notices/upload-image', [NoticeController::class, 'uploadDescriptionImage'])->name('notices.upload-image');
        Route::get('notices/toggle-status/{id}', [NoticeController::class, 'toggleStatus'])->name('notices.toggle-status');
        Route::get('notices/delete/{id}', [NoticeController::class, 'delete'])->name('notices.delete');
        Route::get('notices/send-notice/{id}', [NoticeController::class, 'sendNotice'])->name('notices.send-notice');

        /** Team Meeting route */
        Route::get('team-meetings/{id}/attendance', [\App\Http\Controllers\Web\MeetingAttendanceController::class, 'show'])->name('team-meetings.attendance');
        Route::put('team-meetings/{id}/attendance', [\App\Http\Controllers\Web\MeetingAttendanceController::class, 'update'])->name('team-meetings.attendance.update');
        Route::post('team-meetings/{id}/attendance/rotate', [\App\Http\Controllers\Web\MeetingAttendanceController::class, 'rotate'])->name('team-meetings.attendance.rotate');
        Route::get('team-meetings/{id}/attendance/export', [\App\Http\Controllers\Web\MeetingAttendanceController::class, 'export'])->name('team-meetings.attendance.export');
        Route::get('team-meetings/{id}/attendance/joined', [\App\Http\Controllers\Web\MeetingAttendanceController::class, 'joinList'])->name('team-meetings.attendance.joined');

        Route::get('team-meetings/employee-join', [TeamMeetingController::class, 'employeeJoin'])->name('team-meetings.employee-join');

        Route::resource('team-meetings', TeamMeetingController::class);
        Route::get('team-meetings/delete/{id}', [TeamMeetingController::class, 'delete'])->name('team-meetings.delete');
        Route::get('team-meetings/remove-image/{id}', [TeamMeetingController::class, 'removeImage'])->name('team-meetings.remove-image');

        /** Clients route */
        Route::post('clients/ajax/store', [ClientController::class, 'ajaxClientStore'])->name('clients.ajax-store');
        Route::resource('clients', ClientController::class);
        Route::get('clients/delete/{id}', [ClientController::class, 'delete'])->name('clients.delete');
        Route::get('clients/toggle-status/{id}', [ClientController::class, 'toggleIsActiveStatus'])->name('clients.toggle-status');

        /** Project Management route */
        Route::resource('projects', ProjectController::class);
        Route::get('projects/delete/{id}', [ProjectController::class, 'delete'])->name('projects.delete');
        Route::get('projects/toggle-status/{id}', [ProjectController::class, 'toggleStatus'])->name('projects.toggle-status');
        Route::get('projects/get-assigned-members/{projectId}', [ProjectController::class, 'getProjectAssignedMembersByProjectId'])->name('projects.get-assigned-members');
        Route::get('projects/get-employees-to-add/{addEmployeeType}/{projectId}', [ProjectController::class, 'getEmployeesToAddTpProject'])->name('projects.add-employee');
        Route::post('projects/update-leaders', [ProjectController::class, 'updateLeaderToProject'])->name('projects.update-leader-data');
        Route::post('projects/update-members', [ProjectController::class, 'updateMemberToProject'])->name('projects.update-member-data');

        /** Project & Task Attachment route */
        Route::get('projects/attachment/create/{projectId}', [AttachmentController::class, 'createProjectAttachment'])->name('project-attachment.create');
        Route::post('projects/attachment/store', [AttachmentController::class, 'storeProjectAttachment'])->name('project-attachment.store');
        Route::get('tasks/attachment/create/{taskId}', [AttachmentController::class, 'createTaskAttachment'])->name('task-attachment.create');
        Route::post('tasks/attachment/store', [AttachmentController::class, 'storeTaskAttachment'])->name('task-attachment.store');
        Route::get('attachment/delete/{id}', [AttachmentController::class, 'deleteAttachmentById'])->name('attachment.delete');


        /** Task Management route */
        Route::resource('tasks', TaskController::class);
        Route::get('projects/task/create/{projectId}', [TaskController::class, 'createTaskFromProjectPage'])->name('project-task.create');
        Route::get('tasks/delete/{id}', [TaskController::class, 'delete'])->name('tasks.delete');
        Route::get('tasks/toggle-status/{id}', [TaskController::class, 'toggleStatus'])->name('tasks.toggle-status');
        Route::get('tasks/get-all-tasks/{projectId}', [TaskController::class, 'getAllTaskByProjectId'])->name('employees.getAllTaskByProjectId');

        /** Task Checklist route */
        Route::post('task-checklists/save', [TaskChecklistController::class, 'store'])->name('task-checklists.store');
        Route::get('task-checklists/edit/{id}', [TaskChecklistController::class, 'edit'])->name('task-checklists.edit');
        Route::put('task-checklists/update/{id}', [TaskChecklistController::class, 'update'])->name('task-checklists.update');
        Route::get('task-checklists/delete/{id}', [TaskChecklistController::class, 'delete'])->name('task-checklists.delete');
        Route::get('task-checklists/toggle-status/{id}', [TaskChecklistController::class, 'toggleIsCompletedStatus'])->name('task-checklists.toggle-status');

        /** Task Comments  route */
        Route::post('task-comment/store', [TaskCommentController::class, 'saveCommentDetail'])->name('task-comment.store');
        Route::get('task-comment/delete/{commentId}', [TaskCommentController::class, 'deleteComment'])->name('comment.delete');
        Route::get('task-comment/reply/delete/{replyId}', [TaskCommentController::class, 'deleteReply'])->name('reply.delete');


        /** Support route */
        Route::get('supports/get-all-query',[SupportController::class,'getAllQueriesPaginated'])->name('supports.index');
        Route::get('supports/change-seen-status/{queryId}', [SupportController::class, 'changeIsSeenStatus'])->name('supports.changeSeenStatus');
        Route::put('supports/update-status/{id}', [SupportController::class, 'changeQueryStatus'])->name('supports.updateStatus');
        Route::get('supports/delete/{id}', [SupportController::class, 'delete'])->name('supports.delete');

        /** Tada route */
        Route::put('tadas/update-status/{id}', [TadaController::class, 'changeTadaStatus'])->name('tadas.update-status');
        Route::resource('tadas', TadaController::class);
        Route::get('tadas/delete/{id}', [TadaController::class, 'delete'])->name('tadas.delete');
        Route::get('tadas/toggle-active-status/{id}', [TadaController::class, 'toggleTadaIsActive'])->name('tadas.toggle-status');

        /** Tada Attachment route */
        Route::get('tadas/attachment/create/{tadaId}', [TadaAttachmentController::class, 'create'])->name('tadas.attachment.create');
        Route::post('tadas/attachment/store', [TadaAttachmentController::class, 'store'])->name('tadas.attachment.store');
        Route::get('tadas/attachment/delete/{id}', [TadaAttachmentController::class, 'delete'])->name('tadas.attachment-delete');

        /** Export data route */
        Route::get('leave-types-export', [DataExportController::class, 'exportLeaveType'])->name('leave-type-export');
        Route::get('leave-requests-export', [DataExportController::class, 'exportEmployeeLeaveRequestLists'])->name('leave-request-export');
        Route::get('employee-detail-export', [DataExportController::class, 'exportEmployeeDetail'])->name('employee-lists-export');
        Route::get('attendance-detail-export', [DataExportController::class, 'exportAttendanceDetail'])->name('attendance-lists-export');

        /** Asset Management route */
        Route::resource('asset-types', AssetTypeController::class,[
            'except' => ['destroy']
        ]);
        Route::get('asset-types/delete/{id}', [AssetTypeController::class, 'delete'])->name('asset-types.delete');
        Route::get('asset-types/toggle-status/{id}', [AssetTypeController::class, 'toggleIsActiveStatus'])->name('asset-types.toggle-status');

        Route::get('asset-activity', [AssetController::class, 'activity'])->name('assets.activity');
        Route::resource('assets', AssetController::class,[
            'except' => ['destroy']
        ]);
        Route::get('assets/delete/{id}', [AssetController::class, 'delete'])->name('assets.delete');
        Route::get('assets/toggle-status/{id}', [AssetController::class, 'changeAvailabilityStatus'])->name('assets.change-Availability-status');

        /** Store Phone Numbers & SIM Management route */
        Route::resource('store-phone-numbers', StorePhoneNumberController::class);

        /** Salary Component route */
        Route::resource('salary-components', SalaryComponentController::class,[
            'except' => ['destroy','show']
        ]);
        Route::get('salary-components/delete/{id}', [SalaryComponentController::class, 'delete'])->name('salary-components.delete');
        Route::get('salary-components/change-status/{id}', [SalaryComponentController::class, 'toggleSalaryComponentStatus'])->name('salary-components.toggle-status');

        /** Payment Methods route */
        Route::resource('payment-methods', PaymentMethodController::class,[
            'except' => ['destroy','show','edit']
        ]);
        Route::get('payment-methods/delete/{id}', [PaymentMethodController::class, 'deletePaymentMethod'])->name('payment-methods.delete');
        Route::get('payment-methods/change-status/{id}', [PaymentMethodController::class, 'togglePaymentMethodStatus'])->name('payment-methods.toggle-status');

        /** Payment Currency route */
        Route::get('payment-currency', [PaymentCurrencyController::class, 'index'])->name('payment-currency.index');
        Route::post('payment-currency', [PaymentCurrencyController::class, 'updateOrSetPaymentCurrency'])->name('payment-currency.save');

        /** Salary TDS route */
        Route::resource('salary-tds', SalaryTDSController::class,[
            'except' => ['destroy','show']
        ]);
        Route::get('salary-tds/delete/{id}', [SalaryTDSController::class, 'deleteSalaryTDS'])->name('salary-tds.delete');
        Route::get('salary-tds/change-status/{id}', [SalaryTDSController::class, 'toggleSalaryTDSStatus'])->name('salary-tds.toggle-status');

        /** Salary Group route */
        Route::resource('salary-groups', SalaryGroupController::class,[
            'except' => ['destroy','show']
        ]);
        Route::get('salary-groups/delete/{id}', [SalaryGroupController::class, 'deleteSalaryGroup'])->name('salary-groups.delete');
        Route::get('salary-groups/change-status/{id}', [SalaryGroupController::class, 'toggleSalaryGroupStatus'])->name('salary-groups.toggle-status');

        /** Employee Salary route */
        Route::resource('employee-salaries', EmployeeSalaryController::class,[
            'except' =>['destroy','create','edit','update','store','show']
        ]);
        Route::get('employee-salaries/filter-options', [EmployeeSalaryController::class, 'filterOptions'])->name('employee-salaries.filter-options');
        Route::get('employee-salaries/basic-salaries/export', [EmployeeSalaryController::class, 'exportBasicSalaries'])->name('employee-salaries.basic-salaries.export');
        Route::get('employee-salaries/basic-salaries/import', [EmployeeSalaryController::class, 'basicSalaryImport'])->name('employee-salaries.basic-salaries.import');
        Route::post('employee-salaries/basic-salaries/import', [EmployeeSalaryController::class, 'importBasicSalaries'])->name('employee-salaries.basic-salaries.import.store');
        Route::get('employee-salaries/increases/export', [EmployeeSalaryController::class, 'exportSalaryIncreases'])->name('employee-salaries.increases.export');
        Route::get('employee-salaries/increases/import', [EmployeeSalaryController::class, 'salaryIncreaseImport'])->name('employee-salaries.increases.import');
        Route::post('employee-salaries/increases/import', [EmployeeSalaryController::class, 'importSalaryIncreases'])->name('employee-salaries.increases.import.store');
        Route::get('employee-salaries/import-csv', [EmployeeSalaryController::class, 'salaryImport'])->name('employee-salaries.import-csv.show');
        Route::post('employee-salaries/import-csv', [EmployeeSalaryController::class, 'importSalaries'])->name('employee-salaries.import-csv.store');
        Route::patch('employee-salaries/update-cycle/{employeeId}/{cycle}', [EmployeeSalaryController::class, 'changeSalaryCycle'])->name('employee-salaries.update-salary-cycle');
        Route::post('employee-salaries/payroll-create', [EmployeeSalaryController::class, 'payrollCreate'])->name('employee-salaries.payroll-create');
        Route::get('employee-salaries/payroll', [EmployeeSalaryController::class, 'payroll'])->name('employee-salary.payroll');
        Route::get('employee-salaries/payroll/{payslipId}', [EmployeeSalaryController::class, 'viewPayroll'])->name('employee-salary.payroll-detail');
        Route::get('employee-salaries/payroll/{payslipId}/print', [EmployeeSalaryController::class, 'printPayslip'])->name('employee-salary.payroll-print');
        Route::get('employee-salaries/payroll/{payslipId}/edit', [EmployeeSalaryController::class, 'editPayroll'])->name('employee-salary.payroll-edit');
        Route::put('employee-salaries/payroll/{payslipId}/update', [EmployeeSalaryController::class, 'updatePayroll'])->name('employee-salary.payroll-update');
        Route::delete('employee-salaries/payroll/bulk-delete', [EmployeeSalaryController::class, 'bulkDeletePayroll'])->name('employee-salary.payroll-bulk-delete');
        Route::delete('employee-salaries/payroll/{payslipId}/delete', [EmployeeSalaryController::class, 'deletePayroll'])->name('employee-salary.payroll-delete');

        Route::get('employee-salaries/increment-import', [SalaryIncrementImportController::class, 'index'])->name('employee-salary.increment-import.index');
        Route::get('employee-salaries/increment-import/template', [SalaryIncrementImportController::class, 'template'])->name('employee-salary.increment-import.template');
        Route::post('employee-salaries/increment-import/compare', [SalaryIncrementImportController::class, 'compare'])->name('employee-salary.increment-import.compare');
        Route::post('employee-salaries/increment-import/{token}/apply/{employeeId}', [SalaryIncrementImportController::class, 'applyOne'])->whereNumber('employeeId')->name('employee-salary.increment-import.apply-one');
        Route::post('employee-salaries/increment-import/{token}/apply-all', [SalaryIncrementImportController::class, 'applyAll'])->name('employee-salary.increment-import.apply-all');

        Route::delete('employee-salaries/clear', [EmployeeSalaryController::class, 'clearSalaries'])->name('employee-salaries.clear');
        Route::get('employee-salaries/salary/create/{employeeId}', [EmployeeSalaryController::class, 'createSalary'])->name('employee-salaries.add');
        Route::post('employee-salaries/salary/{employeeId}', [EmployeeSalaryController::class, 'saveSalary'])->name('employee-salaries.store-salary');
        Route::get('employee-salaries/salary/edit/{employeeId}', [EmployeeSalaryController::class, 'editSalary'])->name('employee-salaries.edit-salary');
        Route::put('employee-salaries/salary/{employeeId}', [EmployeeSalaryController::class, 'updateSalary'])->name('employee-salaries.update-salary');
        Route::delete('employee-salaries/salary/{employeeId}', [EmployeeSalaryController::class, 'deleteSalary'])->name('employee-salaries.delete-salary');

        Route::put('employee-salaries/{payslipId}/make-payment', [EmployeeSalaryController::class, 'makePayment'])->name('employee-salaries.make_payment');

        /** get weeks list */
        Route::get('employee-salaries/getWeeks/{year}', [EmployeeSalaryController::class, 'getWeeks'])->name('employee-salaries.get-weeks');


        /** Employee Salary History route */
        Route::get('employee-salaries/salary-update/{accountId}', [SalaryHistoryController::class, 'create'])->name('employee-salaries.increase-salary');
        Route::post('employee-salaries/salary-history/store', [SalaryHistoryController::class, 'store'])->name('employee-salaries.updated-salary-store');
        Route::get('employee-salaries/salary-increment-history/{employeeId}', [SalaryHistoryController::class, 'getEmployeeAllSalaryHistory'])->name('employee-salaries.salary-revise-history.show');
        Route::get('employee-salaries/salary-increment-history/{employeeId}/{history}/edit', [SalaryHistoryController::class, 'edit'])->name('employee-salaries.salary-revise-history.edit');
        Route::get('employee-salaries/salary-increment-history/{employeeId}/{history}/delete-confirmation', [SalaryHistoryController::class, 'confirmDelete'])->name('employee-salaries.salary-revise-history.confirm-delete');
        Route::put('employee-salaries/salary-increment-history/{employeeId}/{history}', [SalaryHistoryController::class, 'update'])->name('employee-salaries.salary-revise-history.update');
        Route::delete('employee-salaries/salary-increment-history/{employeeId}/{history}', [SalaryHistoryController::class, 'destroy'])->name('employee-salaries.salary-revise-history.destroy');

        Route::get('advance-salaries/setting/', [AdvanceSalaryController::class, 'setting'])->name('advance-salaries.setting');
        Route::post('advance-salaries/setting/{id}', [AdvanceSalaryController::class, 'updateSetting'])->name('advance-salaries.setting.store');

        /** Advance Salary route */
        Route::get('advance-salaries/copy-export', [AdvanceSalaryController::class, 'copyExport'])->name('advance-salaries.copy-export');
        Route::get('advance-salaries/export', [AdvanceSalaryController::class, 'export'])->name('advance-salaries.export');
        Route::post('advance-salaries/{id}/quick-approve', [AdvanceSalaryController::class, 'quickApprove'])->name('advance-salaries.quick-approve');
        Route::resource('advance-salaries', AdvanceSalaryController::class,[
            'except' => ['destroy','edit']
        ]);
        Route::get('advance-salaries/delete/{id}', [AdvanceSalaryController::class, 'delete'])->name('advance-salaries.delete');

        /** Tax report */

        Route::get('employee-salaries/tax-report', [TaxReportController::class, 'index'])->name('payroll.tax-report.index');
        Route::get('employee-salaries/tax-report/{id}/detail', [TaxReportController::class, 'taxReport'])->name('payroll.tax-report.detail');
        Route::get('employee-salaries/tax-report/{id}/print', [TaxReportController::class, 'printTaxReport'])->name('payroll.tax-report.print');
        Route::get('employee-salaries/tax-report/{id}/edit', [TaxReportController::class, 'editTaxReport'])->name('payroll.tax-report.edit');
        Route::get('employee-salaries/tax-report/{id}/delete', [TaxReportController::class, 'deleteTaxReport'])->name('payroll.tax-report.delete');
        Route::put('employee-salaries/tax-report/{id}', [TaxReportController::class, 'updateTaxReport'])->name('payroll.tax-report.update');

        /** Sell staff report */
        Route::get('commission-settings', [\App\Http\Controllers\Web\CommissionSettingsController::class, 'index'])->name('commission-settings.index');
        Route::put('commission-settings', [\App\Http\Controllers\Web\CommissionSettingsController::class, 'update'])->name('commission-settings.update');
        Route::get('sell-staff-report', [SellStaffReportController::class, 'index'])->name('sell-staff-report.index');
        Route::get('sell-staff-report/create', [SellStaffReportController::class, 'create'])->name('sell-staff-report.create');
        Route::post('sell-staff-report', [SellStaffReportController::class, 'store'])->name('sell-staff-report.store');
        Route::get('sell-staff-report/{id}/edit', [SellStaffReportController::class, 'edit'])->name('sell-staff-report.edit');
        Route::put('sell-staff-report/{id}', [SellStaffReportController::class, 'update'])->name('sell-staff-report.update');
        Route::get('sell-staff-report/{id}/delete', [SellStaffReportController::class, 'delete'])->name('sell-staff-report.delete');
        Route::get('sell-staff-report/{id}/resend-telegram', [SellStaffReportController::class, 'resendTelegram'])->name('sell-staff-report.resend-telegram');
        Route::get('sell-staff-report/{id}', [SellStaffReportController::class, 'show'])->name('sell-staff-report.show');


        /** Payroll OverTime Setting route */
        Route::get('overtime/get-employee-by-payroll/{type}', [EmployeeSalaryController::class, 'getEmployeeSalaryData'])->name('overtime.get-employee');
        Route::resource('overtime', OverTimeSettingController::class,[
        'except' => ['destroy']
        ]);
        Route::get('overtime/delete/{id}', [OverTimeSettingController::class, 'delete'])->name('overtime.delete');
        Route::get('overtime/change-status/{id}', [OverTimeSettingController::class, 'toggleOTStatus'])->name('overtime.toggle-status');


        /** Payroll UnderTime Setting route */
        Route::resource('under-time', UnderTimeSettingController::class,[
            'except' => ['destroy']
        ]);
        Route::get('under-time/delete/{id}', [UnderTimeSettingController::class, 'delete'])->name('under-time.delete');
        Route::get('under-time/change-status/{id}', [UnderTimeSettingController::class, 'toggleUTStatus'])->name('under-time.toggle-status');


        Route::resource('qr', QrCodeController::class,[
            'except' => ['destroy','show']
        ]);
        Route::get('qr/delete/{id}', [QrCodeController::class, 'delete'])->name('qr.destroy');
        Route::get('qr/print/{id}', [QrCodeController::class, 'print'])->name('qr.print');

        Route::get('/nfc', [NFCController::class, 'index'])->name('nfc.index');
        Route::get('/nfc/create', [NFCController::class, 'create'])->name('nfc.create');
        Route::post('/nfc/store', [NFCController::class, 'store'])->name('nfc.store');
        Route::get('/nfc/delete/{id}', [NFCController::class, 'delete'])->name('nfc.destroy');


        /** delete employee leave type */
        Route::get('employees/leave_type/delete/{id}', [UserController::class, 'deleteEmployeeLeaveType'])->name('employee_leave_type.delete');


        /** Award Management route */
        Route::resource('award-types', AwardTypeController::class,[
            'except' => ['destroy']
        ]);
        Route::get('award-types/delete/{id}', [AwardTypeController::class, 'delete'])->name('award-types.delete');
        Route::get('award-types/toggle-status/{id}', [AwardTypeController::class, 'toggleStatus'])->name('award-types.toggle-status');

        Route::resource('awards', AwardController::class,[
            'except' => ['destroy']
        ]);
        Route::get('awards/delete/{id}', [AwardController::class, 'delete'])->name('awards.delete');

        /** Certificate Management Routes */
        Route::get('certificates/templates', [CertificateController::class, 'templates'])->name('certificates.templates');
        Route::post('certificates/templates', [CertificateController::class, 'storeTemplate'])->name('certificates.templates.store');
        Route::get('certificates/templates/{id}/edit', [CertificateController::class, 'editTemplate'])->name('certificates.templates.edit');
        Route::put('certificates/templates/{id}', [CertificateController::class, 'updateTemplate'])->name('certificates.templates.update');
        Route::delete('certificates/templates/{id}', [CertificateController::class, 'destroyTemplate'])->name('certificates.templates.destroy');
        Route::post('certificates/templates/{id}/set-default', [CertificateController::class, 'setDefaultTemplate'])->name('certificates.templates.setDefault');
        Route::post('certificates/templates/{id}/reset', [CertificateController::class, 'resetTemplate'])->name('certificates.templates.reset');
        Route::get('certificates/templates/{id}/preview', [CertificateController::class, 'previewTemplate'])->name('certificates.templates.preview');
        Route::get('certificates/batch', [CertificateController::class, 'batchCreate'])->name('certificates.batch');
        Route::get('certificates/batch/preview', [CertificateController::class, 'batchPreview'])->name('certificates.batchPreview');
        Route::get('certificates/batch/print', [CertificateController::class, 'batchPrint'])->name('certificates.batchPrint');
        Route::post('certificates/batch', [CertificateController::class, 'batchStore'])->name('certificates.batchStore');
        Route::get('get-branch-certificate-data/{branchId}', [CertificateController::class, 'getBranchCertificateData']);
        Route::resource('certificates', CertificateController::class);
        Route::post('certificates/{id}/apply-template', [CertificateController::class, 'applyTemplate'])->name('certificates.applyTemplate');
        Route::get('certificates/{id}/download-pdf', [CertificateController::class, 'downloadPdf'])->name('certificates.downloadPdf');
        Route::get('certificates-studio', [CertificateController::class, 'studio'])->name('certificates.studio');

        /** language route */
        Route::get('language/change', [LanguageController::class, 'change'])->name('language.change');

        /** Bonus route */
        Route::resource('bonus', BonusController::class,[
            'except' => ['destroy','show']
        ]);
        Route::get('bonus/delete/{id}', [BonusController::class, 'delete'])->name('bonus.delete');
        Route::get('bonus/change-status/{id}', [BonusController::class, 'toggleBonusStatus'])->name('bonus.toggle-status');

        /** fiscal year route */
        Route::resource('fiscal_year', FiscalYearController::class,[
            'except' => ['destroy','show']
        ]);
        Route::get('fiscal_year/delete/{id}', [FiscalYearController::class, 'delete'])->name('fiscal_year.delete');
        Route::get('fiscal_year/change-current-status/{id}', [FiscalYearController::class, 'toggleCurrentStatus'])->name('fiscal_year.toggle-current-status');

        /** SSF route */
        Route::resource('ssf', SSFController::class,[
            'except' => ['destroy','show']
        ]);

        /** Attendance Logs */
        Route::get('attendance/logs', [AttendanceController::class, 'logs'])->name('attendance.log');
        Route::delete('attendance/logs/{id}', [AttendanceController::class, 'destroyLog'])->name('attendance.log.delete');
        Route::delete('attendance/biometric-logs/{id}', [AttendanceController::class, 'destroyBiometricLog'])->name('attendance.biometric-log.delete');

        /** calculate tax */
        Route::get('calculate_tax',[EmployeeSalaryController::class, 'calculateTax'])->name('get-tax');

        /** theme change */
        Route::get('change-theme', [ThemeController::class, 'changeTheme'])->name('change-theme');

        /** leave approval route */
        Route::get('leave-approval/get-employees-by-role', [LeaveApprovalController::class, 'getEmployeesByRole'])->name('leave-approval.fetchByRole');
        Route::resource('leave-approval', LeaveApprovalController::class,[
            'except' => ['destroy']
        ]);
        Route::get('leave-approval/delete/{id}', [LeaveApprovalController::class, 'delete'])->name('leave-approval.delete');
        Route::get('leave-approval/change-status/{id}', [LeaveApprovalController::class, 'toggleStatus'])->name('leave-approval.toggle-status');

        /** get leave request approvals */
        Route::get('leave-request/get-approvers/{id}', [LeaveController::class, 'getLeaveRequestApproval'])->name('leave-request.approval-details');

        /** Attendance Export */
        Route::get('attendance/export', [AttendanceController::class, 'export'])->name('attendance.export');

        /** Event route */
        Route::resource('event', EventController::class);
        Route::get('event/delete/{id}', [EventController::class, 'delete'])->name('event.delete');
        Route::get('event/remove-image/{id}', [EventController::class, 'removeImage'])->name('event.remove-image');


        /** Training Management */
        Route::resource('training-types', TrainingTypeController::class,
            ['except' => ['destroy','create','edit']]);
        Route::get('training-types/delete/{id}', [TrainingTypeController::class, 'delete'])->name('training-types.delete');
        Route::get('training-types/toggle-status/{id}', [TrainingTypeController::class, 'toggleStatus'])->name('training-types.toggle-status');

        /** Trainer */
        Route::resource('trainers', TrainerController::class,[
            'except' => ['destroy']
        ]);
        Route::get('trainers/delete/{id}', [TrainerController::class, 'delete'])->name('trainers.delete');
        Route::get('trainers/toggle-status/{id}', [TrainerController::class, 'toggleStatus'])->name('trainers.toggle-status');
        Route::get('trainers/get-all-trainers/{type}', [TrainerController::class, 'getAllTrainersByType'])->name('trainers.getAllTrainersByType');

        /** Trainer */
        Route::resource('training', TrainingController::class,[
            'except' => ['destroy']
        ]);
        Route::get('training/delete/{id}', [TrainingController::class, 'delete'])->name('training.delete');
        Route::get('training/toggle-status/{id}', [TrainingController::class, 'toggleStatus'])->name('training.toggle-status');



        /** termination Management */
        /** termination Type */
        Route::resource('termination-types', TerminationTypeController::class,
            ['except' => ['destroy','create','edit']]);
        Route::get('termination-types/delete/{id}', [TerminationTypeController::class, 'delete'])->name('termination-types.delete');
        Route::get('termination-types/toggle-status/{id}', [TerminationTypeController::class, 'toggleStatus'])->name('termination-types.toggle-status');


        /** termination */
        Route::resource('termination', TerminationController::class,[
            'except' => ['destroy']
        ]);
        Route::get('termination/delete/{id}', [TerminationController::class, 'delete'])->name('termination.delete');
        Route::put('termination/status-update/{terminationId}', [TerminationController::class, 'updateTerminationStatus'])->name('termination.update-status');

        /** resignation */
        Route::get('resignation/employee-information/{employee}', [ResignationController::class, 'employeeInformation'])->name('resignation.employee-information');
        Route::resource('resignation', ResignationController::class,[
            'except' => ['destroy']
        ]);
        Route::get('resignation/delete/{id}', [ResignationController::class, 'delete'])->name('resignation.delete');
        Route::put('resignation/status-update/{resignationId}', [ResignationController::class, 'updateResignationStatus'])->name('resignation.update-status');


//        /** user export */
//        Route::get('/export-employees', [UserController::class, 'export'])->name('employees.export');

        /** Warning */
        Route::resource('warning', WarningController::class,[
            'except' => ['destroy']
        ]);
        Route::get('warning/delete/{id}', [WarningController::class, 'delete'])->name('warning.delete');

        /** Complaint */
        Route::resource('complaint', ComplaintController::class,[
            'except' => ['destroy']
        ]);
        Route::get('complaint/delete/{id}', [ComplaintController::class, 'delete'])->name('complaint.delete');

        /** add member to task */
        Route::get('task/get-employees-to-add/{taskId}', [TaskController::class, 'getEmployeesToAddToTask'])->name('tasks.add-employee');
        Route::post('task/update-members', [TaskController::class, 'updateTaskMember'])->name('tasks.update-member-data');


        /** Promotion */
        Route::resource('promotion', PromotionController::class,[
            'except' => ['destroy']
        ]);
        Route::get('promotion/delete/{id}', [PromotionController::class, 'delete'])->name('promotion.delete');
        Route::get('promotion/get-employees-posts/{departmentId}', [PromotionController::class, 'getEmployeeAndPostByDepartment'])->name('promotion.getUsersAndPostByDepartment');


        Route::resource('transfer', TransferController::class,[
            'except' => ['destroy']
        ]);
        Route::get('transfer/delete/{id}', [TransferController::class, 'delete'])->name('transfer.delete');
        Route::get('transfer/get-user-transfer-department-data/{departmentId}', [TransferController::class, 'getUserTransferDepartmentData']);
        Route::get('transfer/get-user-transfer-branch-data/{branchId}', [TransferController::class, 'getUserTransferBranchData']);
        Route::get('transfer/get-user-data/{employeeId}', [TransferController::class, 'getUserTransferData']);


        /** Theme Color route */
        Route::resource('theme-color-setting', ThemeSettingController::class,[
            'except' => ['destroy','show']
        ]);

        /** get branch wise client and employees in project */
        Route::get('get-branch-project-data/{branchId}', [ProjectController::class, 'getBranchProjectData']);

        /** get branch wise  employees */
        Route::get('get-branch-employee-data/{branchId}', [UserController::class, 'getBranchEmployeeData']);

        /** get branch wise asset type and employees in asset */
        Route::get('get-branch-asset-data/{branchId}', [AssetController::class, 'getBranchAssetData']);

        /** get branch wise leave type and departments in leave approval */
        Route::get('get-branch-leave-data/{branchId}', [LeaveApprovalController::class, 'getBranchLeaveData']);
        /** get branch wise termination type and departments in termination */
        Route::get('get-branch-termination-data/{branchId}', [TerminationController::class, 'getBranchTerminationData']);

        /** get branch wise award type and departments in awards */
        Route::get('get-branch-award-data/{branchId}', [AwardController::class, 'getBranchAwardData']);

        /** get branch wise award type and departments in awards */
        Route::get('get-branch-task-data/{branchId}', [TaskController::class, 'getBranchTaskData']);
        Route::get('get-project-member-data/{projectId}', [TaskController::class, 'getProjectMemberData']);

        /** get branch wise training type and departments in termination */
        Route::get('get-branch-training-data/{branchId}', [TrainingController::class, 'getBranchTrainingData']);


        /** Asset Assignment */
        Route::get('asset-receipt/{assetId}', [AssetAssignmentController::class, 'receipt'])->name('assets.receipt');
        Route::get('asset-assignment/{assetId}/options', [AssetAssignmentController::class, 'options'])->name('asset-assignment.options');
        Route::post('asset-assignment/{assetId}/employee', [AssetAssignmentController::class, 'updateEmployee'])->name('asset-assignment.employee');
        Route::post('asset-assignment/{assetId}', [AssetAssignmentController::class, 'store'])->name('asset-assignment.store');
        Route::get('asset-assignments/{assetId}', [AssetAssignmentController::class, 'index'])->name('asset-assignment.index');

        /** Asset Return */
        Route::get('asset-return', [AssetAssignmentController::class, 'returnlist'])->name('asset-return.index');
        Route::get('asset/toggle-repair-status/{id}', [AssetAssignmentController::class, 'changeRepairStatus'])->name('asset.toggle-repair-status');
        Route::post('asset-return/{id}', [AssetAssignmentController::class, 'storeReturn'])->name('asset.return');


        /** get employee to assign in overtime setting */
        Route::post('overtime/get-user-department-data', [EmployeeSalaryController::class, 'getEmployeeByDepartmentPayrollType']);

        /** get employee for bonus */
        Route::post('bonus/get-user-department-data', [BonusController::class, 'getUserDepartmentData']);

         /** PF route */
        Route::resource('pf', PFController::class,[
            'except' => ['destroy','show']
        ]);
        Route::resource('biometric-devices', DeviceController::class,[
            'except' => ['edit','show','destroy']
        ]);
        Route::get('biometric-devices/delete/{id}', [DeviceController::class, 'delete'])->name('biometric-devices.delete');

        /** log route */
        Route::get('/log', static function () {
            $log = base_path('storage/logs/laravel.log');
            if (file_exists($log)) {
                $content = file($log);
                $lines = array_slice($content, -500); // show last 100 lines
                $output = implode("", $lines);
                return response($output, 200)->header('Content-Type', 'text/plain');
            }

            return response('Log file not found', 404);
        })->middleware('superAdmin'); // logs can contain tokens and personal data

        Route::get('attendance-settings', [AttendanceSettingController::class, 'index'])->name('attendance-settings.index');
        Route::put('attendance-settings', [AttendanceSettingController::class, 'update'])->name('attendance-settings.update');
        Route::get('attendance-settings/toggle-status/{id}', [AttendanceSettingController::class, 'toggleStatus'])->name('attendance-settings.toggle-status');
        Route::get('employee-presence', [\App\Http\Controllers\Web\EmployeePresenceController::class, 'index'])->name('employee-presence.index');
        Route::get('employee-presence/history', [\App\Http\Controllers\Web\EmployeePresenceController::class, 'history'])->name('employee-presence.history');
        Route::get('employee-presence/departures', [WorkZoneDepartureController::class, 'index'])->name('employee-presence.departures.index');
        Route::put('employee-presence/departures/{event}', [WorkZoneDepartureController::class, 'update'])->whereNumber('event')->name('employee-presence.departures.update');
        Route::post('employee-presence/settings', [\App\Http\Controllers\Web\EmployeePresenceController::class, 'updateSettings'])->name('employee-presence.settings');

    });
});

/** Direct /certificates-studio route inside HR layout */
Route::get('/certificates-studio', [\App\Http\Controllers\Web\CertificateController::class, 'studio'])
    ->middleware(['admin.auth', 'permission']);

/** Direct public verification endpoints (/verify/{id} and /cert/{id}) */
Route::get('/verify/{id}', [\App\Http\Controllers\CertificateController::class, 'verify'])->name('verify.direct');
Route::get('/cert/{id}', [\App\Http\Controllers\CertificateController::class, 'verify'])->name('verify.cert_direct');

/** Standalone Certificate Studio, management APIs and public verification */
Route::prefix('certificates')->group(function () {
    // Studio + all management/write endpoints require an admin-panel session.
    // Controller methods additionally check the specific certificate permission.
    Route::middleware(['admin.auth', 'permission'])->group(function () {
        Route::get('/', [\App\Http\Controllers\CertificateController::class, 'index'])->name('certificates.index');
        Route::get('/studio', [\App\Http\Controllers\CertificateController::class, 'studio'])->name('certificates.studio');

        // JSON API endpoints for Certificate Studio saving & listing
        Route::get('/api/list', [\App\Http\Controllers\CertificateController::class, 'apiIndex'])->name('certificates.api.index');
        Route::post('/api/save', [\App\Http\Controllers\CertificateController::class, 'store'])->name('certificates.api.store');
        Route::put('/api/{id}', [\App\Http\Controllers\CertificateController::class, 'update'])->name('certificates.api.update');
        Route::delete('/api/{id}', [\App\Http\Controllers\CertificateController::class, 'destroy'])->name('certificates.api.destroy');

        // Layout Models & Templates API for CertiCraft Studio
        Route::get('/api/templates', [\App\Http\Controllers\CertificateController::class, 'apiTemplates'])->name('certificates.api.templates');
        Route::post('/api/template/save', [\App\Http\Controllers\CertificateController::class, 'apiSaveTemplate'])->name('certificates.api.template.save');
        Route::post('/api/template/{id}/reset', [\App\Http\Controllers\CertificateController::class, 'apiResetTemplate'])->name('certificates.api.template.reset');
    });

    // Public QR verification and single-certificate viewing/download (no bulk data).
    Route::get('/verify/{id}', [\App\Http\Controllers\CertificateController::class, 'verify'])->name('certificates.verify');
    Route::get('/{id}/verify', [\App\Http\Controllers\CertificateController::class, 'verify'])->name('certificates.verify_legacy');
    Route::get('/{id}/download-pdf', [\App\Http\Controllers\CertificateController::class, 'downloadPdf'])->name('certificates.downloadPdf');
    Route::get('/{id}', [\App\Http\Controllers\CertificateController::class, 'show'])->name('certificates.show');
});

Route::get('/app', [\App\Modules\AppSecurity\Controllers\AppSecurityReleaseController::class, 'publicPage'])->name('app.download-page');
Route::get('/app/download/android', [\App\Modules\AppSecurity\Controllers\AppSecurityReleaseController::class, 'download'])->name('app.download-android');
Route::get('/app/releases/latest', [\App\Modules\AppSecurity\Controllers\AppSecurityReleaseController::class, 'latest'])->name('app.latest-release');
Route::get('/app/releases/{version}/checksum', [\App\Modules\AppSecurity\Controllers\AppSecurityReleaseController::class, 'checksum'])->where('version', '[A-Za-z0-9._+-]+')->name('app.release-checksum');
Route::get('/app/releases/{version}/download', [\App\Modules\AppSecurity\Controllers\AppSecurityReleaseController::class, 'downloadVersion'])->where('version', '[A-Za-z0-9._+-]+')->name('app.release-download');
Route::get('/app/releases/{version}', [\App\Modules\AppSecurity\Controllers\AppSecurityReleaseController::class, 'releaseVersion'])->where('version', '[A-Za-z0-9._+-]+')->name('app.release-version');

Route::prefix('admin/app-security')->name('admin.app-security.')->middleware(['admin.auth', 'permission'])->group(function () {
    Route::get('/', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'index'])->name('index');
    Route::get('/settings', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'showSettings'])->name('settings');
    Route::get('/logs/export', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'exportAuditLogs'])->name('logs.export');
    Route::post('/settings', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'updateSettings'])->name('settings.update');
    Route::post('/alerts/{alertId}/acknowledge', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'acknowledgeAlert'])->whereNumber('alertId')->name('alerts.acknowledge');
    Route::post('/admins/{adminId}/role', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'updateAdminRole'])->whereNumber('adminId')->name('admins.role.update');
    Route::post('/releases', [\App\Modules\AppSecurity\Controllers\AppSecurityReleaseController::class, 'store'])->name('releases.store');
    Route::post('/releases/{uuid}/activate', [\App\Modules\AppSecurity\Controllers\AppSecurityReleaseController::class, 'activate'])->name('releases.activate');
    Route::post('/releases/{uuid}/revoke', [\App\Modules\AppSecurity\Controllers\AppSecurityReleaseController::class, 'revoke'])->name('releases.revoke');

    Route::get('/dashboard', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'dashboard'])->name('dashboard');
    Route::get('/devices', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'devices'])->name('devices.index');
    Route::match(['get', 'post'], '/devices/sync-fleet', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'syncFleetAction'])->name('devices.syncFleet');
    Route::get('/devices/{uuid}/review', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'showRiskSignalReview'])->name('devices.review');
    Route::get('/devices/{uuid}/sessions', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'showDeviceSessions'])->name('devices.sessions');
    Route::post('/devices/{uuid}/sessions/{sessionUuid}/revoke', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'revokeDeviceSession'])->name('devices.sessions.revoke');
    Route::post('/devices/{uuid}/sessions/revoke-all', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'revokeAllDeviceSessions'])->name('devices.sessions.revokeAll');
    Route::get('/devices/{uuid}', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'showDevice'])->name('devices.show');
    Route::post('/risk-signals/{signalId}/review', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'reviewRiskSignal'])->whereNumber('signalId')->name('risk-signals.review');
    foreach (['approve', 'reject', 'block', 'unblock', 'revoke', 'requireReregistration'] as $action) {
        Route::post('/devices/{uuid}/'.$action, [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, $action])->name('devices.'.$action);
    }
});

// JSON endpoints use the existing administrator session and permission gate.
// Kept in the web stack so the application's session-backed admin guard and
// CSRF protections remain in force instead of introducing a parallel guard.
Route::prefix('api/admin/app-security')->name('admin.app-security.api.')
    ->middleware(['admin.auth', 'permission'])
    ->group(function () {
        Route::get('dashboard', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'dashboard'])->name('dashboard');
        Route::get('alerts', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'alerts'])->name('alerts');
        Route::post('alerts/{alertId}/acknowledge', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'acknowledgeAlert'])->whereNumber('alertId')->name('alerts.acknowledge');
        Route::get('settings', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'settings'])->name('settings');
        Route::put('settings', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'updateSettings'])->name('settings.update');
        Route::get('devices', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'devices'])->name('devices');
        Route::get('devices/{uuid}', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'showDevice'])->name('devices.show');
        Route::post('devices/{uuid}/sessions/{sessionUuid}/revoke', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'revokeDeviceSession'])->name('devices.sessions.revoke');
        foreach (['approve', 'reject', 'block', 'unblock', 'revoke', 'requireReregistration'] as $action) {
            Route::post('devices/{uuid}/'.$action, [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, $action])->name('devices.'.$action);
        }
        Route::get('releases', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'releases'])->name('releases');
        Route::post('releases', [\App\Modules\AppSecurity\Controllers\AppSecurityReleaseController::class, 'store'])->name('releases.store');
        Route::post('releases/{uuid}/activate', [\App\Modules\AppSecurity\Controllers\AppSecurityReleaseController::class, 'activate'])->name('releases.activate');
        Route::post('releases/{uuid}/revoke', [\App\Modules\AppSecurity\Controllers\AppSecurityReleaseController::class, 'revoke'])->name('releases.revoke');
        Route::get('logs', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'logs'])->name('logs');
        Route::get('risk-reports', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'riskReports'])->name('risk-reports');
        Route::post('risk-signals/{signalId}/review', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'reviewRiskSignal'])->whereNumber('signalId')->name('risk-signals.review');
        Route::get('intelligence', [\App\Modules\AppSecurity\Controllers\AppSecurityAdminController::class, 'intelligence'])->name('intelligence');
    });

require app_path('Modules/DailyRecords/web.php');

/** Admin Delivery Management */
Route::prefix('admin/deliveries')->name('admin.deliveries.')->middleware(['web', 'admin.auth', 'permission'])
    ->controller(\App\Http\Controllers\Web\DeliveryAdminController::class)->group(function () {
        Route::get('commissions', 'commissions')->name('commissions');
        Route::post('commission-rules', 'storeCommissionRule')->name('commission-rules.store');
        Route::post('commission-rules/{rule}/toggle', 'toggleCommissionRule')->name('commission-rules.toggle');
        Route::post('commissions/{commission}/status', 'updateCommissionStatus')->name('commissions.status');
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('live-locations', 'liveLocations')->name('live-locations');
        Route::get('export', 'export')->name('export');
        Route::get('{delivery}', 'show')->whereNumber('delivery')->name('show');
        Route::post('{delivery}/status', 'updateStatus')->whereNumber('delivery')->name('status');
        Route::delete('{delivery}', 'destroy')->whereNumber('delivery')->name('destroy');
    });

/** Public Live Delivery Tracking for Customers (Like Grab / Foodpanda) */
Route::get('/track/live/{token}', [\App\Http\Controllers\Web\DeliveryTrackingWebController::class, 'show'])->name('delivery.track.live');

/** Public Go Out (branch route) live tracking shared in Telegram; protected by an HMAC signature. */
Route::get('/track/go-out/{routeId}/{signature}', [\App\Modules\DailyRecords\GoOutTracking::class, 'show'])
    ->where(['routeId' => '[0-9a-fA-F-]{36}', 'signature' => '[0-9a-f]{32}'])
    ->middleware('throttle:60,1')
    ->name('go-out.track.live');

/** Shareable social feed post links: opened in the mobile app when installed,
 *  otherwise rendered as a public preview page. */
Route::get('/p/{post}', [\App\Http\Controllers\Web\SocialPostWebController::class, 'show'])
    ->whereNumber('post')->name('social.post.show');

/** Verification files for Android App Links and iOS Universal Links. */
Route::get('/.well-known/assetlinks.json', [\App\Http\Controllers\Web\AppLinksWellKnownController::class, 'assetLinks'])
    ->name('app-links.assetlinks');
Route::get('/.well-known/apple-app-site-association', [\App\Http\Controllers\Web\AppLinksWellKnownController::class, 'appleAppSiteAssociation'])
    ->name('app-links.aasa');

Route::fallback(function (\Illuminate\Http\Request $request) {
    if ($request->is('api/*') || $request->expectsJson()) {
        return response()->json(['status' => false, 'message' => 'Not found', 'status_code' => 404], 404);
    }

    return response()->view('errors.404', [], 404);
});
