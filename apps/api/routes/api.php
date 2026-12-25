<?php

use App\Http\Controllers\ClientCapabilitiesController;
use App\Modules\Account\Http\Controllers\AdminUserCenterController;
use App\Modules\Account\Http\Controllers\UserActivityController;
use App\Modules\Account\Http\Controllers\UserAddressController;
use App\Modules\Account\Http\Controllers\UserAssetOverviewController;
use App\Modules\Account\Http\Controllers\UserAvatarController;
use App\Modules\Account\Http\Controllers\UserCenterStatsController;
use App\Modules\Account\Http\Controllers\UserProfileController;
use App\Modules\Admin\Http\Controllers\AdminAuthController;
use App\Modules\Admin\Http\Controllers\AdminCurrentUserController;
use App\Modules\Admin\Http\Controllers\AdminMfaController;
use App\Modules\Admin\Http\Controllers\AdminPageFavoriteController;
use App\Modules\Admin\Http\Controllers\AdminRoleController;
use App\Modules\Admin\Http\Controllers\AdminUserManagementController;
use App\Modules\Admin\Http\Controllers\AdminWechatAuthController;
use App\Modules\Admin\Http\Controllers\IdentityConflictController;
use App\Modules\Admin\Http\Controllers\ReviewWorkbenchController;
use App\Modules\Ai\Http\Controllers\AdminAiVisionSettingsController;
use App\Modules\AiLab\Http\Controllers\AdminAiLabController;
use App\Modules\AiLab\Http\Controllers\AdminAiLabCreditController;
use App\Modules\AiLab\Http\Controllers\AiLabAssetController;
use App\Modules\AiLab\Http\Controllers\AiLabUserController;
use App\Modules\AiLab\Http\Controllers\AiLabUserCreditController;
use App\Modules\AiLab\Http\Controllers\StoreManagerAiLabController;
use App\Modules\Assets\Http\Controllers\AdminAssetAdjustmentController;
use App\Modules\Assets\Http\Controllers\AdminCouponTemplateController;
use App\Modules\Assets\Http\Controllers\AdminWalletRechargeController;
use App\Modules\Assets\Http\Controllers\PayoutNotificationController;
use App\Modules\Assets\Http\Controllers\UserAssetLedgerController;
use App\Modules\Assets\Http\Controllers\WalletRechargeController;
use App\Modules\Audit\Http\Controllers\AdminAuditLogController;
use App\Modules\Auth\Http\Controllers\AdminSmsProviderController;
use App\Modules\Auth\Http\Controllers\AdminWechatProviderController;
use App\Modules\Auth\Http\Controllers\AuthController;
use App\Modules\Auth\Http\Controllers\CurrentUserController;
use App\Modules\Auth\Http\Controllers\MiniProgramConfigController;
use App\Modules\Auth\Http\Controllers\PhoneBindingController;
use App\Modules\Auth\Http\Controllers\PhoneVerificationController;
use App\Modules\Auth\Http\Controllers\WechatAuthController;
use App\Modules\Auth\Http\Controllers\WechatJssdkController;
use App\Modules\Calendar\Http\Controllers\AdminCampusCalendarController;
use App\Modules\Calendar\Http\Controllers\CampusCalendarController;
use App\Modules\Campus\Http\Controllers\AdminCampusBackfillController;
use App\Modules\Campus\Http\Controllers\AdminCampusController;
use App\Modules\Campus\Http\Controllers\AdminDealerPrinterController;
use App\Modules\Campus\Http\Controllers\AdminDealerPurchaseOrderController;
use App\Modules\Campus\Http\Controllers\AdminRegionAgentController;
use App\Modules\Campus\Http\Controllers\AdminRegionDealerSettingController;
use App\Modules\Campus\Http\Controllers\CampusController;
use App\Modules\Campus\Http\Controllers\DealerProcurementController;
use App\Modules\CampusAddress\Http\Controllers\AdminCampusAddressController;
use App\Modules\CampusAddress\Http\Controllers\CampusAddressController;
use App\Modules\CampusAgent\Http\Controllers\AdminCampusAgentBindingController;
use App\Modules\CampusAgent\Http\Controllers\CampusAgentPostController;
use App\Modules\CampusChannel\ChannelAuthController;
use App\Modules\CampusChannel\ChannelController;
use App\Modules\CampusChannel\ChannelMembership;
use App\Modules\CardKey\Http\Controllers\AdminCardKeyController;
use App\Modules\CardKey\Http\Controllers\CardKeyZoneController;
use App\Modules\CardKey\Http\Controllers\StoreManagerCardKeyController;
use App\Modules\Carpool\Http\Controllers\AdminCarpoolController;
use App\Modules\Carpool\Http\Controllers\CarpoolController;
use App\Modules\Cart\Http\Controllers\CartController;
use App\Modules\Chat\Http\Controllers\ChatController;
use App\Modules\Circle\Http\Controllers\AdminCircleCheckinController;
use App\Modules\Circle\Http\Controllers\AdminCircleController;
use App\Modules\Circle\Http\Controllers\AdminCircleDecorationController;
use App\Modules\Circle\Http\Controllers\AdminCircleModerationLogController;
use App\Modules\Circle\Http\Controllers\CircleCheckinController;
use App\Modules\Circle\Http\Controllers\CircleController;
use App\Modules\Circle\Http\Controllers\CircleCoverController;
use App\Modules\Circle\Http\Controllers\CircleManageController;
use App\Modules\Circle\Http\Controllers\CirclePostController;
use App\Modules\Circle\Http\Controllers\CircleShellController;
use App\Modules\Community\Http\Controllers\AdminCommunityContentSecurityController;
use App\Modules\Community\Http\Controllers\AdminCommunityPromotionController;
use App\Modules\Community\Http\Controllers\AdminCommunityTopicController;
use App\Modules\Community\Http\Controllers\CommunityActivityController;
use App\Modules\Community\Http\Controllers\CommunityCommentController;
use App\Modules\Community\Http\Controllers\CommunityEngagementController;
use App\Modules\Community\Http\Controllers\CommunityHomepageController;
use App\Modules\Community\Http\Controllers\CommunityModerationController;
use App\Modules\Community\Http\Controllers\CommunityPostController;
use App\Modules\Community\Http\Controllers\CommunityPromotionController;
use App\Modules\Community\Http\Controllers\CommunitySocialController;
use App\Modules\Community\Http\Controllers\CommunityTopicController;
use App\Modules\Community\Http\Controllers\CommunityUserProfileController;
use App\Modules\Course\Http\Controllers\AdminCourseApplicationController;
use App\Modules\Course\Http\Controllers\AdminCourseCategoryController;
use App\Modules\Course\Http\Controllers\AdminCourseController;
use App\Modules\Course\Http\Controllers\AdminCourseEnrollmentController;
use App\Modules\Course\Http\Controllers\AdminCoursePackageController;
use App\Modules\Course\Http\Controllers\AdminCoursePackageEnrollmentController;
use App\Modules\Course\Http\Controllers\CourseApplicationController;
use App\Modules\Course\Http\Controllers\CourseCatalogController;
use App\Modules\Course\Http\Controllers\CourseController;
use App\Modules\Course\Http\Controllers\CourseEnrollmentController;
use App\Modules\Course\Http\Controllers\CourseLearningController;
use App\Modules\Course\Http\Controllers\CoursePackageController;
use App\Modules\Course\Http\Controllers\CoursePackageEnrollmentController;
use App\Modules\Course\Http\Controllers\CourseTutorController;
use App\Modules\Cps\Http\Controllers\AdminCpsController;
use App\Modules\Cps\Http\Controllers\AdminCpsProxyController;
use App\Modules\Cps\Http\Controllers\CpsCallbackController;
use App\Modules\Distribution\Http\Controllers\AdminDistributionController;
use App\Modules\Distribution\Http\Controllers\AdminDistributionLevelController;
use App\Modules\Distribution\Http\Controllers\AdminDistributionSettingController;
use App\Modules\Distribution\Http\Controllers\DistributionController;
use App\Modules\Exam\Http\Controllers\AdminExamController;
use App\Modules\Exam\Http\Controllers\AdminExamPaperController;
use App\Modules\Exam\Http\Controllers\AdminExamRecordController;
use App\Modules\Exam\Http\Controllers\AdminExamRequirementController;
use App\Modules\Exam\Http\Controllers\ExamController;
use App\Modules\ExpressPickup\Http\Controllers\AdminCampusPrinterController;
use App\Modules\ExpressPickup\Http\Controllers\AdminExpressPickupOrderController;
use App\Modules\ExpressPickup\Http\Controllers\AdminExpressPickupRunnerController;
use App\Modules\ExpressPickup\Http\Controllers\AdminExpressPickupSettlementController;
use App\Modules\ExpressPickup\Http\Controllers\AdminReceiptTemplateController;
use App\Modules\ExpressPickup\Http\Controllers\ExpressPickupOrderController;
use App\Modules\ExpressPickup\Http\Controllers\ExpressPickupPaymentController;
use App\Modules\ExpressPickup\Http\Controllers\ExpressPickupRunnerController;
use App\Modules\Fulfillment\Http\Controllers\FulfillmentController;
use App\Modules\Growth\Http\Controllers\AdminLotteryController;
use App\Modules\Growth\Http\Controllers\DailyCheckInController;
use App\Modules\Growth\Http\Controllers\LotteryController;
use App\Modules\Growth\Http\Controllers\MealController;
use App\Modules\Growth\Http\Controllers\ReferralController;
use App\Modules\Identity\Http\Controllers\AdminIdentityVerificationController;
use App\Modules\Identity\Http\Controllers\AdminIdentityVerificationSettingsController;
use App\Modules\Identity\Http\Controllers\UserIdentityVerificationController;
use App\Modules\Inventory\Http\Controllers\AdminInventoryController;
use App\Modules\Inventory\Http\Controllers\AdminShippingTemplateController;
use App\Modules\Inventory\Http\Controllers\ShippingQuoteController;
use App\Modules\Legal\Http\Controllers\AdminLegalDocumentController;
use App\Modules\Legal\Http\Controllers\LegalDocumentController;
use App\Modules\Legal\Http\Controllers\UserLegalConsentController;
use App\Modules\LiveCode\Http\Controllers\AdminLiveCodeController;
use App\Modules\LiveCode\Http\Controllers\LiveCodeController;
use App\Modules\Major\Http\Controllers\MajorController;
use App\Modules\Material\Http\Controllers\AdminMaterialController;
use App\Modules\Material\Http\Controllers\MaterialController;
use App\Modules\Material\Http\Controllers\MaterialRequestController;
use App\Modules\Media\Http\Controllers\AdminAgentStorageController;
use App\Modules\Media\Http\Controllers\AdminMediaController;
use App\Modules\Media\Http\Controllers\MediaAssetController;
use App\Modules\Notification\Http\Controllers\NotificationController;
use App\Modules\Operations\Http\Controllers\AdminCampusModuleController;
use App\Modules\Operations\Http\Controllers\AdminDataScreenController;
use App\Modules\Operations\Http\Controllers\AdminOperationsController;
use App\Modules\Operations\Http\Controllers\AdminProductionReadinessController;
use App\Modules\Operations\Http\Controllers\HealthController;
use App\Modules\Operations\Http\Controllers\IconConfigController;
use App\Modules\Operations\Http\Controllers\MonitoringController;
use App\Modules\Order\Http\Controllers\AdminOrderController;
use App\Modules\Order\Http\Controllers\CheckoutController;
use App\Modules\Order\Http\Controllers\OrderController;
use App\Modules\Payment\Http\Controllers\AdminPaymentCenterController;
use App\Modules\Payment\Http\Controllers\AdminReconciliationController;
use App\Modules\Payment\Http\Controllers\AdminWechatPaymentSettingsController;
use App\Modules\Payment\Http\Controllers\PaymentController;
use App\Modules\Payment\Http\Controllers\WechatPaymentNotificationController;
use App\Modules\Poster\Http\Controllers\AdminPosterTemplateController;
use App\Modules\Poster\Http\Controllers\PosterTemplateController;
use App\Modules\Privacy\Http\Controllers\AccountCancellationController;
use App\Modules\Privacy\Http\Controllers\AdminPrivacyRequestController;
use App\Modules\Privacy\Http\Controllers\PrivacyRequestController;
use App\Modules\Product\Http\Controllers\AdminCloudProductController;
use App\Modules\Product\Http\Controllers\AdminProductController;
use App\Modules\Product\Http\Controllers\ProductController;
use App\Modules\Push\Http\Controllers\AdminPushAdminController;
use App\Modules\Push\Http\Controllers\AdminPushController;
use App\Modules\Push\Http\Controllers\UserPushController;
use App\Modules\Refund\Http\Controllers\AfterSaleReasonController;
use App\Modules\Refund\Http\Controllers\ExchangeController;
use App\Modules\Refund\Http\Controllers\RefundController;
use App\Modules\Refund\Http\Controllers\ReturnShippingCompensationController;
use App\Modules\Refund\Http\Controllers\WechatRefundNotificationController;
use App\Modules\Rider\Http\Controllers\AdminRiderApplicationController;
use App\Modules\Rider\Http\Controllers\RiderApplicationController;
use App\Modules\Robot\Http\Controllers\AdminRobotAssistantController;
use App\Modules\Robot\Http\Controllers\AdminRobotBotConfigController;
use App\Modules\Robot\Http\Controllers\AdminRobotBotController;
use App\Modules\Robot\Http\Controllers\AdminRobotController;
use App\Modules\Robot\Http\Controllers\AdminRobotForwardController;
use App\Modules\Robot\Http\Controllers\AdminRobotMomentController;
use App\Modules\Robot\Http\Controllers\AdminRobotOrderBotController;
use App\Modules\Robot\Http\Controllers\AdminRobotPostBotController;
use App\Modules\Robot\Http\Controllers\RobotXpWebhookController;
use App\Modules\Saobei\Http\Controllers\AdminSaobeiAccountController;
use App\Modules\Saobei\Http\Controllers\AdminSaobeiSettingsController;
use App\Modules\Saobei\Http\Controllers\AdminSaobeiSplitController;
use App\Modules\Saobei\Http\Controllers\SaobeiPaymentNotificationController;
use App\Modules\Saobei\Http\Controllers\SaobeiRefundNotificationController;
use App\Modules\SecondHand\Http\Controllers\SecondHandItemController;
use App\Modules\SecondHand\Http\Controllers\SecondHandOrderController;
use App\Modules\SecondHand\Http\Controllers\SecondHandPhotoController;
use App\Modules\SecondHand\Http\Controllers\SecondHandRatingController;
use App\Modules\SecondHand\Http\Controllers\SecondHandRefundController;
use App\Modules\Settings\Http\Controllers\AdminPageDecorationController;
use App\Modules\Settings\Http\Controllers\AdminPageSchemeController;
use App\Modules\Settings\Http\Controllers\AdminSecretRevealController;
use App\Modules\Settings\Http\Controllers\AdminSystemSettingController;
use App\Modules\Settings\Http\Controllers\AppearanceContentController;
use App\Modules\Settings\Http\Controllers\AppNavigationController;
use App\Modules\Settings\Http\Controllers\HomeContentController;
use App\Modules\Settings\Http\Controllers\PageDecorationController;
use App\Modules\Share\Http\Controllers\ShareQrCodeController;
use App\Modules\ShortDrama\Http\Controllers\AdminShortDramaController;
use App\Modules\Store\Http\Controllers\AdminCateringCompanyController;
use App\Modules\Store\Http\Controllers\AdminChainBrandController;
use App\Modules\Store\Http\Controllers\AdminStoreAnalyticsController;
use App\Modules\Store\Http\Controllers\AdminStoreController;
use App\Modules\Store\Http\Controllers\AdminStoreImportController;
use App\Modules\Store\Http\Controllers\AdminStoreMemberController;
use App\Modules\Store\Http\Controllers\AdminStoreOperationController;
use App\Modules\Store\Http\Controllers\AdminStorePrinterController;
use App\Modules\Store\Http\Controllers\AdminStoreProductImportController;
use App\Modules\Store\Http\Controllers\AdminStoreSettlementController;
use App\Modules\Store\Http\Controllers\StoreApplicationController;
use App\Modules\Store\Http\Controllers\StoreBrowseController;
use App\Modules\Store\Http\Controllers\StoreManagerActivityController;
use App\Modules\Store\Http\Controllers\StoreManagerCategoryController;
use App\Modules\Store\Http\Controllers\StoreManagerCloudProductController;
use App\Modules\Store\Http\Controllers\StoreManagerHomeController;
use App\Modules\Store\Http\Controllers\StoreManagerInventoryController;
use App\Modules\Store\Http\Controllers\StoreManagerMediaController;
use App\Modules\Store\Http\Controllers\StoreManagerMemberController;
use App\Modules\Store\Http\Controllers\StoreManagerOrderController;
use App\Modules\Store\Http\Controllers\StoreManagerPortalController;
use App\Modules\Store\Http\Controllers\StoreManagerPrinterController;
use App\Modules\Store\Http\Controllers\StoreManagerProductController;
use App\Modules\Store\Http\Controllers\StoreManagerRefundController;
use App\Modules\Store\Http\Controllers\StoreManagerReviewController;
use App\Modules\Store\Http\Controllers\StoreManagerSessionController;
use App\Modules\Store\Http\Controllers\StoreManagerSettlementController;
use App\Modules\Store\Http\Controllers\StoreManagerStoreController;
use App\Modules\Store\Http\Controllers\StoreReviewController;
use App\Modules\Supplier\IntegrationController;
use App\Modules\Supplier\PurchaseController;
use App\Modules\Supplier\StatementController;
use App\Modules\Supplier\SupplierController;
use App\Modules\Supplier\SupplierTaskController;
use App\Modules\Support\Http\Controllers\AdminSupportTicketController;
use App\Modules\Support\Http\Controllers\SupportTicketController;
use App\Modules\Talent\Http\Controllers\AdminTalentApplicationController;
use App\Modules\Talent\Http\Controllers\AdminTalentBusinessController;
use App\Modules\Talent\Http\Controllers\AdminTalentLevelController;
use App\Modules\Talent\Http\Controllers\AdminTalentPlatformController;
use App\Modules\Talent\Http\Controllers\AdminTalentProfileChangeController;
use App\Modules\Talent\Http\Controllers\AdminTalentProfileController;
use App\Modules\Talent\Http\Controllers\AdminTalentSettlementController;
use App\Modules\Talent\Http\Controllers\AdminTalentTaskCategoryController;
use App\Modules\Talent\Http\Controllers\AdminTalentTypeController;
use App\Modules\Talent\Http\Controllers\TalentApplicationController;
use App\Modules\Task\Http\Controllers\AdminNetdiskAccountController;
use App\Modules\Task\Http\Controllers\AdminRewardBudgetController;
use App\Modules\Task\Http\Controllers\AdminTalentPublisherApplicationController;
use App\Modules\Task\Http\Controllers\AdminTaskAppealController;
use App\Modules\Task\Http\Controllers\AdminTaskBlacklistController;
use App\Modules\Task\Http\Controllers\AdminTaskCategoryQualificationController;
use App\Modules\Task\Http\Controllers\AdminTaskClaimController;
use App\Modules\Task\Http\Controllers\AdminTaskController;
use App\Modules\Task\Http\Controllers\AdminTaskDataBatchController;
use App\Modules\Task\Http\Controllers\AdminTaskMaterialAnalysisController;
use App\Modules\Task\Http\Controllers\AdminTaskMaterialBatchController;
use App\Modules\Task\Http\Controllers\AdminTaskPublicDataCollectorController;
use App\Modules\Task\Http\Controllers\AdminTaskPublishOptionController;
use App\Modules\Task\Http\Controllers\AdminTaskRiskController;
use App\Modules\Task\Http\Controllers\AdminTaskSubmissionController;
use App\Modules\Task\Http\Controllers\AdminTaskTemplateController;
use App\Modules\Task\Http\Controllers\DispatchController;
use App\Modules\Task\Http\Controllers\PlatformAccountController;
use App\Modules\Task\Http\Controllers\PublicDataAgentController;
use App\Modules\Task\Http\Controllers\TaskAppealController;
use App\Modules\Task\Http\Controllers\TaskHallController;
use App\Modules\Task\Http\Controllers\TaskPublisherAuthController;
use App\Modules\Task\Http\Controllers\TaskPublisherDepositController;
use App\Modules\Task\Http\Controllers\TaskPublisherMediaController;
use App\Modules\Task\Http\Controllers\TaskPublisherTaskController;
use App\Modules\Task\Http\Controllers\TaskRiskController;
use App\Modules\Task\Http\Controllers\UserTalentPublisherController;
use App\Modules\Task\Http\Controllers\UserTaskSubmissionController;
use App\Modules\Upload\Http\Controllers\UploadController;
use App\Modules\Wallet\Http\Controllers\UserBankCardController;
use App\Modules\Yunlaba\Http\Controllers\AdminYunlabaDeliveryController;
use App\Modules\Yunlaba\Http\Controllers\AdminYunlabaSettingsController;
use App\Modules\Yunlaba\Http\Controllers\BuyerYunlabaDeliveryController;
use App\Modules\Yunlaba\Http\Controllers\StoreManagerYunlabaDeliveryController;
use App\Modules\Yunlaba\Http\Controllers\YunlabaAuthorizeController;
use App\Modules\Yunlaba\Http\Controllers\YunlabaCallbackController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

// 组级兜底限流：必须带独立 prefix，否则会与其它无 prefix 的限流共用 IP 计数而互相误伤。
Route::prefix('supplier')->middleware('throttle:120,1,supplier-api')->group(function () {
    Route::post('integration/key', [IntegrationController::class, 'key'])->middleware('throttle:5,1,supplier-key:');
    Route::post('integration/exchange', [IntegrationController::class, 'exchange'])->middleware('throttle:120,1,supplier-machine:');
    Route::get('integration/events', [PurchaseController::class, 'events'])->middleware('throttle:60,1,supplier-feed:');
    Route::post('integration/events/{event}/ack', [PurchaseController::class, 'acknowledge'])->whereNumber('event')->middleware('throttle:120,1,supplier-ack:');
    Route::get('statements', [StatementController::class, 'listing']);
    Route::post('statements/{id}', [StatementController::class, 'invoice']);
    Route::get('ledger', [PurchaseController::class, 'ledger']);
    Route::get('purchases', [PurchaseController::class, 'index']);
    Route::post('purchases/{id}', [PurchaseController::class, 'supplier']);
    Route::post('register', [SupplierController::class, 'register'])->middleware('throttle:10,1,supplier-register:');
    Route::post('login', [SupplierController::class, 'login'])->middleware('throttle:10,1,supplier-login:');
    Route::post('logout', [SupplierController::class, 'logout']);
    Route::get('workspace', [SupplierController::class, 'workspace']);
    Route::post('resubmit', [SupplierController::class, 'resubmit']);
    Route::post('invite', [SupplierController::class, 'invite'])->middleware('throttle:10,1,supplier-invite:');
    Route::post('members/{id}/disable', [SupplierController::class, 'disable'])->whereNumber('id');
    Route::post('offers', [SupplierController::class, 'offer']);
    Route::get('proofs', [SupplierTaskController::class, 'proofs']);
    Route::get('proofs/{id}/files/{number}', [SupplierTaskController::class, 'proofFile'])->whereNumber('number');
    Route::post('proofs/{id}', [SupplierTaskController::class, 'inspect']);
    Route::get('tasks', [SupplierTaskController::class, 'index']);
    Route::post('tasks', [SupplierTaskController::class, 'store']);
    Route::post('tasks/{id}/withdraw', [SupplierTaskController::class, 'withdraw']);
    Route::post('tasks/{id}/review-mode', [SupplierTaskController::class, 'reviseReviewMode']);
});

Route::get('/health', [HealthController::class, 'live'])->name('api.health');
Route::get('/health/live', [HealthController::class, 'live'])->name('api.health.live');
Route::get('/health/ready', [HealthController::class, 'ready'])->name('api.health.ready');

Route::get('/system/version', function () {
    $release = (string) config('app.release_version', 'unknown');

    return response()->json([
        'release' => $release,
        'short' => $release === 'unknown' ? 'unknown' : substr($release, 0, 7),
        'environment' => app()->environment(),
    ]);
})->name('api.system.version');
Route::get('/internal/metrics', [MonitoringController::class, 'metrics'])->middleware('throttle:60,1');
// 本地公开数据采集 Agent：主动领取任务并回传结果，不经过用户登录态。
Route::prefix('public-data-agent')->middleware('throttle:120,1')->group(function () {
    Route::post('/jobs/lease', [PublicDataAgentController::class, 'lease']);
    Route::post('/jobs/{evidence}/result', [PublicDataAgentController::class, 'result']);
});

// auth.optional：登录用户的模块判定必须以其账号校区为准，防止伪造 X-Campus-Id 绕过本校关闭策略
Route::get('/client-capabilities', [ClientCapabilitiesController::class, 'show'])->middleware('auth.optional');
Route::get('/campus-channel/preview', [ChannelController::class, 'preview'])->middleware(['throttle:60,1', 'cache.headers:no_store']);
Route::post('/campus-channel/login', [ChannelAuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/campus-channel/phone-code', [ChannelAuthController::class, 'sendCode'])->middleware('throttle:5,1');
Route::post('/campus-channel/{action}', [ChannelAuthController::class, 'session'])
    ->whereIn('action', ['refresh', 'logout', 'phone', 'apply', 'leave', 'me', 'school'])
    ->middleware('throttle:60,1');
// 公众号内分享签名：公开接口（分享落地页可能未登录），仅接受本站域名，限流防刷。
Route::get('/wechat/jssdk-signature', [WechatJssdkController::class, 'show'])->middleware('throttle:60,1');
Route::get('/campuses', [CampusController::class, 'index'])->middleware('throttle:campus-list');
Route::post('/campuses/nearby', [CampusController::class, 'nearby'])->middleware('throttle:campus-nearby');
// 专业目录：绑校/换校流程联想选择，公开接口（未登录也能浏览），兼容自由输入
Route::get('/majors', [MajorController::class, 'index'])->middleware('throttle:60,1');
Route::get('/home-content', [HomeContentController::class, 'show']);
Route::get('/page-decoration', [PageDecorationController::class, 'show'])->middleware('throttle:60,1');
// 小程序自定义 DIY 页面：按方案 ID 公开读取单个装修页面
Route::get('/decoration/schemes/{scheme}', [PageDecorationController::class, 'scheme'])
    ->where('scheme', '[A-Za-z0-9_-]+')
    ->middleware('throttle:60,1');
Route::get('/appearance-content', [AppearanceContentController::class, 'show']);
Route::get('/app-navigation', [AppNavigationController::class, 'show']);
Route::get('/icon-configs', [IconConfigController::class, 'index']);
Route::get('/poster-templates/{code}', [PosterTemplateController::class, 'show'])->middleware('throttle:60,1');
// 分享二维码：优先生成微信小程序码，小程序未上线时返回 H5 链接（公开接口，限流防刷）
// auth.optional：圈子口令分享需要识别圈主/管理员身份，其它分享类型仍可匿名访问。
Route::get('/share/qrcode', [ShareQrCodeController::class, 'show'])->middleware(['auth.optional', 'throttle:120,1']);
Route::get('/share/qrcode/image', [ShareQrCodeController::class, 'image'])->middleware(['auth.optional', 'throttle:120,1']);
// 活码：扫码后展示管理员上传的二维码；小程序码图片供后台预览与下载（公开接口，限流防刷）
Route::get('/live-codes/{liveCode}', [LiveCodeController::class, 'show'])->middleware(['module.gate:module_referrals', 'throttle:120,1']);
Route::get('/live-codes/{liveCode}/minicode', [LiveCodeController::class, 'minicode'])->middleware(['module.gate:module_referrals', 'throttle:60,1']);
Route::get('/legal-documents', [LegalDocumentController::class, 'index']);
// 公开的小程序基础配置（仅 AppID 等公开信息，凭据绝不外泄），供发布脚本/流水线自动读取
Route::get('/app-config', [MiniProgramConfigController::class, 'show'])->middleware('throttle:60,1');
Route::middleware(['auth.optional', 'module.gate:module_tasks'])->group(function () {
    Route::get('/tasks', [TaskHallController::class, 'index']);
    Route::get('/tasks/{task}', [TaskHallController::class, 'show'])->middleware('circle.context');
});
Route::middleware(['auth.optional', 'module.gate:module_mall'])->group(function () {
    Route::get('/products', [ProductController::class, 'index']);
    Route::get('/product-categories', [ProductController::class, 'categories']);
    Route::get('/products/{product}', [ProductController::class, 'show']);
    // 卡密专区：仅展示开启卡密交付且仍有货的商品
    Route::get('/card-key-zone', [CardKeyZoneController::class, 'index'])->middleware('throttle:120,1');
});
// 多门店：门店列表、门店详情与门店商品（独立模块，便于审核期单独下线）
Route::middleware(['auth.optional', 'module.gate:module_store'])->group(function () {
    Route::get('/stores', [StoreBrowseController::class, 'index']);
    // 本校特价商品（装修组件与商家页共用）
    Route::get('/store-specials', [StoreBrowseController::class, 'specials']);
    Route::get('/stores/{store}', [StoreBrowseController::class, 'show']);
    Route::get('/stores/{store}/products', [StoreBrowseController::class, 'products']);
    Route::get('/stores/{store}/reviews', [StoreBrowseController::class, 'reviews']);
    Route::get('/stores/{store}/activities', [StoreBrowseController::class, 'activities']);
    Route::get('/store-products/{storeProduct}', [StoreBrowseController::class, 'product']);
});
Route::middleware(['auth.optional', 'module.gate:module_second_hand'])->group(function () {
    Route::get('/second-hand/categories', [SecondHandItemController::class, 'categories']);
    Route::get('/second-hand/sellers/{user}', [SecondHandItemController::class, 'sellerProfile']);
    Route::get('/second-hand/items', [SecondHandItemController::class, 'index']);
    Route::get('/second-hand/items/{item}', [SecondHandItemController::class, 'show']);
});
Route::get('/second-hand/photos/{kind}/{source}/{photo}', [SecondHandPhotoController::class, 'show'])
    ->whereIn('kind', ['item', 'order'])->middleware(['signed:relative', 'throttle:120,1'])->name('second-hand.photo');
Route::get('/media/assets/{mediaAsset}', [MediaAssetController::class, 'show'])
    ->middleware('throttle:120,1');
// 素材图同域下载：H5 批量保存到相册时必须同域，避免跳转对象存储被浏览器跨域拦截。
Route::get('/media/assets/{mediaAsset}/download', [MediaAssetController::class, 'download'])
    ->middleware('throttle:120,1');
// 校园服务者（在岗跑腿员）公开列表，供装修「接单者卡组」等区块读取真实数据。
Route::middleware(['auth.optional', 'module.gate:module_express_pickup'])->group(function () {
    Route::get('/express-pickup/runners', [ExpressPickupRunnerController::class, 'providers'])->middleware('throttle:60,1');
});
Route::get('/avatars/{file}', [UserAvatarController::class, 'show'])
    ->middleware('throttle:120,1')
    ->name('user-avatars.show');
// 圈子封面：公开读取，仅限当前圈子引用的封面文件
Route::get('/circles/{circle}/cover/{file}', [CircleCoverController::class, 'show'])
    ->middleware(['module.gate:module_circle', 'throttle:120,1'])
    ->name('circle-covers.show');
// 代理帖子图片：公开读取，供 XP 设备拉取发圈配图。
Route::get('/campus-agent/posts/{post}/images/{file}', [CampusAgentPostController::class, 'media'])
    ->middleware('throttle:120,1');
Route::middleware(['auth.optional', 'module.gate:module_community'])->group(function () {
    Route::get('/community/home', [CommunityHomepageController::class, 'show']);
    Route::get('/community/topics/current', [CommunityTopicController::class, 'current']);
    Route::get('/community/categories', [CommunityPostController::class, 'categories']);
    Route::get('/community/posts', [CommunityPostController::class, 'index']);
    Route::get('/community/posts/{post}/comments', [CommunityCommentController::class, 'index']);
    Route::get('/community/posts/{post}', [CommunityPostController::class, 'show']);
    Route::get('/community/media/{file}', [CommunityPostController::class, 'media'])->name('community.media');
    Route::get('/community/activity-categories', [CommunityActivityController::class, 'categories']);
    Route::get('/community/activities', [CommunityActivityController::class, 'index']);
    Route::get('/community/activities/media/{file}', [CommunityActivityController::class, 'media']);
    Route::get('/community/activities/{activity}', [CommunityActivityController::class, 'show']);
    Route::get('/community/users/{userId}/profile', [CommunityUserProfileController::class, 'show']);
    Route::get('/community/users/{userId}/content', [CommunityUserProfileController::class, 'content']);
});
// 校历、拼车、圈子：浏览类接口（未登录可看，按校区隔离）
Route::middleware('auth.optional')->group(function () {
    Route::get('/campus-calendar', [CampusCalendarController::class, 'index'])->middleware(['module.gate:module_campus_calendar', 'throttle:120,1']);
    Route::get('/campus-calendar/{event}', [CampusCalendarController::class, 'show'])->whereNumber('event')->middleware(['module.gate:module_campus_calendar', 'throttle:120,1']);
    Route::get('/carpool/trips', [CarpoolController::class, 'index'])->middleware(['module.gate:module_carpool', 'throttle:120,1']);
    Route::get('/carpool/trips/{trip}', [CarpoolController::class, 'show'])->middleware(['module.gate:module_carpool', 'throttle:120,1']);
    Route::get('/circles', [CircleController::class, 'index'])->middleware(['module.gate:module_circle', 'throttle:120,1']);
    // 口令入圈预览：必须注册在 /circles/{circle} 之前，否则会被详情路由吞掉
    Route::get('/circles/by-code/{code}', [CircleController::class, 'byCode'])->middleware(['module.gate:module_circle', 'throttle:30,1']);
    Route::get('/circles/{circle}', [CircleController::class, 'show'])->middleware(['module.gate:module_circle', 'throttle:120,1']);
    Route::get('/circles/{circle}/members', [CircleController::class, 'members'])->middleware(['module.gate:module_circle', 'throttle:120,1']);
    // 圈子壳：圈首页 / 动态 / 任务 / 课程 / 圈主台
    Route::middleware('circle.context')->group(function (): void {
        Route::get('/circles/{circle}/home', [CircleShellController::class, 'home'])->middleware(['module.gate:module_circle', 'throttle:120,1']);
        Route::get('/circles/{circle}/decoration', [CircleShellController::class, 'decoration'])->middleware(['module.gate:module_circle', 'throttle:120,1']);
        Route::get('/circles/{circle}/posts', [CircleShellController::class, 'posts'])->middleware(['module.gate:module_circle', 'throttle:120,1']);
        Route::get('/circles/{circle}/posts/{post}/comments', [CirclePostController::class, 'comments'])->middleware(['module.gate:module_circle', 'throttle:120,1']);
        Route::get('/circles/{circle}/my-posts', [CircleShellController::class, 'myPosts'])->middleware(['module.gate:module_circle', 'throttle:60,1']);
        Route::get('/circles/{circle}/notification-summary', [CircleShellController::class, 'notificationSummary'])->middleware(['module.gate:module_circle', 'throttle:60,1']);
        Route::get('/circles/{circle}/tasks', [CircleShellController::class, 'tasks'])->middleware(['module.gate:module_tasks', 'throttle:120,1']);
        Route::get('/circles/{circle}/courses', [CircleShellController::class, 'courses'])->middleware(['module.gate:module_course', 'throttle:120,1']);
        Route::get('/circles/{circle}/courses/{course}', [CircleShellController::class, 'course'])->middleware(['module.gate:module_course', 'throttle:120,1']);
        Route::get('/circles/{circle}/materials', [CircleShellController::class, 'materials'])->middleware(['module.gate:module_material', 'throttle:120,1']);
        Route::get('/circles/{circle}/materials/{material}', [CircleShellController::class, 'material'])->middleware(['module.gate:module_material', 'throttle:120,1']);
        Route::get('/circles/{circle}/manage', [CircleShellController::class, 'manage'])->middleware(['module.gate:module_circle', 'throttle:60,1']);
        Route::get('/circles/{circle}/announcements', [CircleShellController::class, 'announcements'])->middleware(['module.gate:module_circle', 'throttle:60,1']);
        Route::post('/circles/{circle}/announcements/read', [CircleShellController::class, 'markAnnouncementsRead'])->middleware(['module.gate:module_circle', 'throttle:60,1']);
        Route::get('/circles/{circle}/checkin', [CircleCheckinController::class, 'show'])->middleware(['module.gate:module_circle', 'throttle:120,1']);
        Route::get('/circles/{circle}/checkins', [CircleCheckinController::class, 'history'])->middleware(['module.gate:module_circle', 'throttle:120,1']);
    });
});
Route::get('/after-sale-reasons', [AfterSaleReasonController::class, 'index'])->middleware(['auth.optional', 'module.gate:module_after_sale']);

// 资料共享：浏览、搜索与详情（未登录可浏览）
Route::middleware(['auth.optional', 'module.gate:module_material'])->group(function () {
    Route::get('/materials/meta', [MaterialController::class, 'meta']);
    Route::get('/materials', [MaterialController::class, 'index']);
    Route::get('/materials/{material}', [MaterialController::class, 'show']);
});
// 在线课程：广场、详情（未登录可浏览）
Route::middleware(['auth.optional', 'module.gate:module_course'])->group(function () {
    Route::get('/courses/meta', [CourseController::class, 'meta']);
    Route::get('/courses', [CourseController::class, 'index']);
    Route::get('/courses/{course}', [CourseController::class, 'show']);
    Route::get('/course-packages', [CoursePackageController::class, 'index']);
    Route::get('/course-packages/{package}', [CoursePackageController::class, 'show']);
    Route::get('/course-catalog', [CourseCatalogController::class, 'index']);
});
Route::put('/files/{file}/content', [UploadController::class, 'proxyUpload'])->middleware('throttle:30,1');
Route::post('/payment-notifications/wechat', [WechatPaymentNotificationController::class, 'store'])->middleware('throttle:120,1');
Route::post('/refund-notifications/wechat', [WechatRefundNotificationController::class, 'store'])->middleware('throttle:120,1');
Route::post('/payment-notifications/saobei', [SaobeiPaymentNotificationController::class, 'store'])->middleware('throttle:120,1');
Route::post('/refund-notifications/saobei', [SaobeiRefundNotificationController::class, 'store'])->middleware('throttle:120,1');
Route::post('/payout-notifications', [PayoutNotificationController::class, 'store'])->middleware('throttle:120,1');
Route::post('/robot/xp/inbound', [RobotXpWebhookController::class, 'inbound'])->middleware('throttle:120,1');
Route::post('/yunlaba/callback', [YunlabaCallbackController::class, 'store'])->middleware('throttle:120,1');
Route::post('/cps/callback', [CpsCallbackController::class, 'store'])->middleware('throttle:120,1');

Route::prefix('auth')->group(function () {
    Route::post('/wechat-mini/login', [WechatAuthController::class, 'mini'])->middleware('throttle:10,1');
    Route::post('/wechat-h5/login', [WechatAuthController::class, 'officialAccount'])->middleware('throttle:10,1');
    Route::post('/phone/verification-codes', [PhoneVerificationController::class, 'store'])
        ->middleware('throttle:5,1');
    Route::post('/phone/login', [AuthController::class, 'loginWithPhone'])
        ->middleware('throttle:10,1');
    Route::post('/refresh', [AuthController::class, 'refresh'])
        ->middleware('throttle:20,1');
});

Route::post('/task-publisher/session', [TaskPublisherAuthController::class, 'store'])->middleware(['module.gate:module_task_publish', 'throttle:10,1']);
Route::middleware(['auth.publisher', 'module.gate:module_task_publish'])->prefix('task-publisher')->group(function () {
    Route::delete('/session', [TaskPublisherAuthController::class, 'destroy']);
    Route::get('/profile', [TaskPublisherAuthController::class, 'profile']);
    Route::get('/options', [TaskPublisherTaskController::class, 'options']);
    Route::get('/material-batches', [TaskPublisherTaskController::class, 'materialBatches']);
    Route::get('/budget-pools', [TaskPublisherTaskController::class, 'budgets']);
    Route::get('/deposit-account', [TaskPublisherDepositController::class, 'show']);
    Route::post('/media/assets/upload', [TaskPublisherMediaController::class, 'upload'])->middleware('throttle:30,1');
    Route::post('/media/assets/import-url', [TaskPublisherMediaController::class, 'importUrl'])->middleware('throttle:20,1');
    Route::get('/tasks', [TaskPublisherTaskController::class, 'index']);
    Route::post('/tasks', [TaskPublisherTaskController::class, 'store']);
    Route::put('/tasks/{task}', [TaskPublisherTaskController::class, 'update']);
    Route::get('/tasks/{task}', [TaskPublisherTaskController::class, 'show']);
    Route::get('/tasks/{task}/batches', [TaskPublisherTaskController::class, 'batches']);
    Route::get('/tasks/{task}/versions', [TaskPublisherTaskController::class, 'versions']);
    Route::get('/tasks/{task}/audit', [TaskPublisherTaskController::class, 'audit']);
    Route::post('/tasks/{task}/status', [TaskPublisherTaskController::class, 'status']);
});

// 买家云喇叭配送进度：注册在 store-manager 的 {delivery} 参数路由之前，确保字面路由优先匹配
Route::get('/yunlaba/deliveries/by-order', [BuyerYunlabaDeliveryController::class, 'show'])
    ->middleware(['auth.access', 'throttle:30,1']);

Route::middleware(['auth.store', 'store.console.audit', 'module.gate:module_store_apply'])->prefix('store-manager')->group(function () {
    Route::delete('/session', [StoreManagerSessionController::class, 'destroy']);
    Route::get('/profile', [StoreManagerSessionController::class, 'profile']);
    Route::post('/media/assets/upload', [StoreManagerMediaController::class, 'upload'])->middleware('throttle:30,1');
    Route::post('/media/assets/import-url', [StoreManagerMediaController::class, 'importUrl'])->middleware('throttle:20,1');
    Route::get('/overview', [StoreManagerOrderController::class, 'overview']);
    Route::put('/store', [StoreManagerStoreController::class, 'update']);
    Route::put('/store/credentials', [StoreManagerStoreController::class, 'updateCredentials']);
    Route::get('/categories', [StoreManagerCategoryController::class, 'index']);
    Route::post('/categories', [StoreManagerCategoryController::class, 'store']);
    Route::put('/categories/{storeCategory}', [StoreManagerCategoryController::class, 'update']);
    Route::delete('/categories/{storeCategory}', [StoreManagerCategoryController::class, 'destroy']);
    Route::get('/cloud-products', [StoreManagerCloudProductController::class, 'index']);
    Route::post('/cloud-products/{cloudProduct}/import', [StoreManagerCloudProductController::class, 'import'])->middleware('throttle:20,1');
    // 商品表格导入与批量编辑：固定路径需排在 {storeProduct} 之前
    Route::get('/products/import-template', [StoreManagerProductController::class, 'importTemplate']);
    Route::post('/products/import', [StoreManagerProductController::class, 'import'])->middleware('throttle:20,1');
    Route::post('/products/batch', [StoreManagerProductController::class, 'batch'])->middleware('throttle:30,1');
    Route::get('/products', [StoreManagerProductController::class, 'index']);
    Route::post('/products', [StoreManagerProductController::class, 'store'])->middleware('throttle:60,1');
    Route::get('/products/{storeProduct}', [StoreManagerProductController::class, 'show']);
    Route::put('/products/{storeProduct}', [StoreManagerProductController::class, 'update']);
    Route::delete('/products/{storeProduct}', [StoreManagerProductController::class, 'destroy']);
    Route::post('/products/{storeProduct}/status', [StoreManagerProductController::class, 'status']);
    Route::get('/inventory', [StoreManagerInventoryController::class, 'index']);
    Route::post('/inventory/{storeSku}/adjust', [StoreManagerInventoryController::class, 'adjust']);
    // 卡密：门店自有卡密池的导入、撤回与字段配置
    Route::get('/card-keys', [StoreManagerCardKeyController::class, 'index'])->middleware('throttle:60,1');
    Route::get('/card-keys/{storeSku}', [StoreManagerCardKeyController::class, 'show'])->middleware('throttle:60,1');
    Route::put('/card-keys/{storeSku}/fields', [StoreManagerCardKeyController::class, 'updateFields'])->middleware('throttle:30,1');
    Route::get('/card-keys/{storeSku}/template', [StoreManagerCardKeyController::class, 'template'])->middleware('throttle:60,1');
    Route::get('/card-keys/{storeSku}/items', [StoreManagerCardKeyController::class, 'items'])->middleware('throttle:60,1');
    Route::post('/card-keys/{storeSku}/import', [StoreManagerCardKeyController::class, 'import'])->middleware('throttle:10,1');
    Route::post('/card-keys/{storeSku}/import-text', [StoreManagerCardKeyController::class, 'importText'])->middleware('throttle:10,1');
    Route::post('/card-key-batches/{batch}/revoke', [StoreManagerCardKeyController::class, 'revokeBatch'])->middleware('throttle:20,1');
    Route::get('/orders', [StoreManagerOrderController::class, 'index']);
    Route::post('/orders/{order}/verify-pickup', [StoreManagerOrderController::class, 'verifyPickup'])->middleware('throttle:30,1');
    Route::post('/orders/{order}/cancel', [StoreManagerOrderController::class, 'cancel'])->middleware('throttle:30,1');
    Route::get('/orders/{order}', [StoreManagerOrderController::class, 'show']);
    Route::get('/yunlaba/deliveries', [StoreManagerYunlabaDeliveryController::class, 'index']);
    Route::get('/yunlaba/deliveries/{delivery}', [StoreManagerYunlabaDeliveryController::class, 'show']);
    Route::post('/yunlaba/deliveries/{delivery}/confirm', [StoreManagerYunlabaDeliveryController::class, 'confirm'])->middleware('throttle:30,1');
    Route::post('/yunlaba/deliveries/{delivery}/urge', [StoreManagerYunlabaDeliveryController::class, 'urge'])->middleware('throttle:30,1');
    Route::get('/refunds', [StoreManagerRefundController::class, 'index']);
    Route::get('/reviews', [StoreManagerReviewController::class, 'index']);
    Route::post('/reviews/{review}/reply', [StoreManagerReviewController::class, 'reply'])->middleware('throttle:30,1');
    Route::get('/home-sections', [StoreManagerHomeController::class, 'show']);
    Route::put('/home-sections', [StoreManagerHomeController::class, 'update']);
    Route::get('/printers', [StoreManagerPrinterController::class, 'index']);
    Route::post('/printers', [StoreManagerPrinterController::class, 'store'])->middleware('throttle:30,1');
    Route::put('/printers/{printer}', [StoreManagerPrinterController::class, 'update'])->middleware('throttle:30,1');
    Route::delete('/printers/{printer}', [StoreManagerPrinterController::class, 'destroy'])->middleware('throttle:30,1');
    Route::post('/printers/{printer}/test', [StoreManagerPrinterController::class, 'test'])->middleware('throttle:10,1');
    Route::get('/print-jobs', [StoreManagerPrinterController::class, 'jobs']);
    Route::post('/print-jobs/{job}/retry', [StoreManagerPrinterController::class, 'retryJob'])->middleware('throttle:30,1');
    Route::post('/orders/{order}/print', [StoreManagerPrinterController::class, 'printOrder'])->middleware('throttle:30,1');
    Route::get('/activities', [StoreManagerActivityController::class, 'index']);
    Route::post('/activities', [StoreManagerActivityController::class, 'store'])->middleware('throttle:30,1');
    Route::put('/activities/{activity}', [StoreManagerActivityController::class, 'update'])->middleware('throttle:30,1');
    Route::delete('/activities/{activity}', [StoreManagerActivityController::class, 'destroy'])->middleware('throttle:30,1');
    Route::get('/settlements', [StoreManagerSettlementController::class, 'index']);
    Route::get('/settlements/{settlement}', [StoreManagerSettlementController::class, 'show']);
    Route::get('/settlements/{settlement}/export', [StoreManagerSettlementController::class, 'export']);
    Route::post('/settlements/{settlement}/remind', [StoreManagerSettlementController::class, 'remind'])->middleware('throttle:10,1');
    Route::get('/members', [StoreManagerMemberController::class, 'index']);
    Route::post('/members', [StoreManagerMemberController::class, 'store'])->middleware('throttle:20,1');
    Route::delete('/members/{member}', [StoreManagerMemberController::class, 'destroy']);

    // AI 实验室（门店版）：三类能力的任务与额度按门店隔离
    Route::prefix('ai-lab')->middleware(['module.gate:module_ai_lab', 'throttle:60,1,ai-store-all:'])->group(function () {
        Route::get('/catalog', [StoreManagerAiLabController::class, 'catalog']);
        Route::post('/copy/tasks', [StoreManagerAiLabController::class, 'createCopy'])->middleware('throttle:10,1,ai-store-write-10:');
        Route::post('/image/tasks', [StoreManagerAiLabController::class, 'createImage'])->middleware('throttle:5,1,ai-store-write-5:');
        Route::post('/video/tasks', [StoreManagerAiLabController::class, 'createVideo'])->middleware('throttle:3,1,ai-store-write-3:');
        Route::get('/tasks', [StoreManagerAiLabController::class, 'index']);
        Route::get('/tasks/{task}', [StoreManagerAiLabController::class, 'show']);
        Route::post('/tasks/{task}/cancel', [StoreManagerAiLabController::class, 'cancel'])->middleware('throttle:10,1,ai-store-write-10:');
        Route::post('/tasks/{task}/regenerate', [StoreManagerAiLabController::class, 'regenerate'])->middleware('throttle:5,1,ai-store-write-5:');
        Route::post('/replica/resolve-link', [StoreManagerAiLabController::class, 'resolveReplicaLink'])->middleware('throttle:10,1,ai-store-write-10:');
        Route::post('/replica/sources', [StoreManagerAiLabController::class, 'uploadReplicaSource'])->middleware('throttle:5,1,ai-store-write-5:');
        Route::get('/replica/sources', [StoreManagerAiLabController::class, 'replicaSources']);
    });
});

// AI 实验室产物：短期签名 URL，供小程序 image/video 组件免鉴权播放
Route::get('/ai-lab/assets/{asset}/content', [AiLabAssetController::class, 'show'])
    ->middleware('signed')
    ->name('ai-lab.assets.show');

Route::middleware('auth.access')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/me', [CurrentUserController::class, 'show']);

    // AI 实验室（用户版）：文案/图片/视频，额度按用户隔离
    Route::prefix('ai-lab')->middleware(['module.gate:module_ai_lab', 'throttle:60,1,ai-user-all:'])->group(function () {
        Route::get('/catalog', [AiLabUserController::class, 'catalog']);
        Route::post('/copy/tasks', [AiLabUserController::class, 'createCopy'])->middleware('throttle:10,1,ai-user-write-10:');
        Route::post('/image/tasks', [AiLabUserController::class, 'createImage'])->middleware('throttle:5,1,ai-user-write-5:');
        Route::post('/video/tasks', [AiLabUserController::class, 'createVideo'])->middleware('throttle:3,1,ai-user-write-3:');
        Route::get('/tasks', [AiLabUserController::class, 'index']);
        Route::get('/tasks/{task}', [AiLabUserController::class, 'show']);
        Route::post('/tasks/{task}/cancel', [AiLabUserController::class, 'cancel'])->middleware('throttle:10,1,ai-user-write-10:');
        Route::post('/tasks/{task}/regenerate', [AiLabUserController::class, 'regenerate'])->middleware('throttle:5,1,ai-user-write-5:');
        Route::post('/replica/resolve-link', [AiLabUserController::class, 'resolveReplicaLink'])->middleware('throttle:10,1,ai-user-write-10:');
        Route::post('/replica/sources', [AiLabUserController::class, 'uploadReplicaSource'])->middleware('throttle:5,1,ai-user-write-5:');
        Route::get('/replica/sources', [AiLabUserController::class, 'replicaSources']);

        // C 端创作点：套餐、钱包支付、账户、订单与流水
        Route::prefix('credits')->group(function () {
            Route::get('/packages', [AiLabUserCreditController::class, 'packages']);
            Route::get('/account', [AiLabUserCreditController::class, 'account']);
            Route::get('/orders', [AiLabUserCreditController::class, 'orders']);
            Route::post('/orders', [AiLabUserCreditController::class, 'purchase'])
                ->middleware(['legal.consent:wallet', 'throttle:10,1,ai-user-write-10:']);
            Route::post('/orders/{order}/cancel', [AiLabUserCreditController::class, 'cancel'])->middleware('throttle:10,1,ai-user-write-10:');
            Route::get('/ledger', [AiLabUserCreditController::class, 'ledger']);
        });
    });
    // 多门店：用户开店申请与门店工作台令牌（门店入驻模块，审核期可单独下线）
    Route::get('/me/stores', [StoreApplicationController::class, 'index'])->middleware('module.gate:module_store_apply');
    Route::post('/me/stores', [StoreApplicationController::class, 'store'])->middleware(['module.gate:module_store_apply', 'throttle:5,60']);
    Route::put('/me/stores/{store}', [StoreApplicationController::class, 'update'])->middleware('module.gate:module_store_apply');
    Route::post('/me/stores/{store}/resubmit', [StoreApplicationController::class, 'resubmit'])->middleware(['module.gate:module_store_apply', 'throttle:5,60']);
    Route::post('/me/stores/{store}/manager-session', [StoreManagerSessionController::class, 'store'])->middleware(['module.gate:module_store_apply', 'throttle:store-manager-session']);
    Route::get('/yunlaba/authorize/context', [YunlabaAuthorizeController::class, 'context'])->middleware(['module.gate:module_store_apply', 'throttle:30,1']);
    Route::post('/yunlaba/authorize', [YunlabaAuthorizeController::class, 'store'])->middleware(['module.gate:module_store_apply', 'throttle:20,1']);
    // 多门店：门店评价（订单完成后）
    Route::post('/store-reviews', [StoreReviewController::class, 'store'])->middleware(['module.gate:module_store', 'throttle:20,1']);
    Route::post('/store-reviews/images', [StoreReviewController::class, 'upload'])->middleware(['module.gate:module_store', 'throttle:30,1']);
    Route::post('/me/task-publisher-session', [TaskPublisherAuthController::class, 'storeForUser'])->middleware(['module.gate:module_task_publish', 'throttle:10,1']);
    Route::get('/me/talent-publisher', [UserTalentPublisherController::class, 'show'])->middleware(['legal.consent:account', 'module.gate:module_talent']);
    Route::post('/me/talent-publisher/applications', [UserTalentPublisherController::class, 'store'])->middleware(['legal.consent:account', 'module.gate:module_talent', 'throttle:5,60']);
    Route::put('/me', [UserProfileController::class, 'update'])->middleware('legal.consent:account');
    Route::get('/me/center-stats', [UserCenterStatsController::class, 'show'])->middleware('legal.consent:account');
    // 个人中心收藏与浏览足迹（商品 / 社区帖子分类型）
    Route::post('/me/browse-history', [UserActivityController::class, 'recordView'])->middleware('legal.consent:account');
    Route::get('/me/browse-history', [UserActivityController::class, 'history'])->middleware('legal.consent:account');
    Route::get('/me/favorites', [UserActivityController::class, 'favorites'])->middleware('legal.consent:account');
    Route::post('/products/{product}/favorite', [ProductController::class, 'favorite'])->middleware('legal.consent:account');
    Route::delete('/products/{product}/favorite', [ProductController::class, 'unfavorite'])->middleware('legal.consent:account');
    Route::put('/me/campus', [CampusController::class, 'select']);
    Route::get('/me/identity-verification', [UserIdentityVerificationController::class, 'show'])
        ->middleware('legal.consent:account');
    Route::post('/me/identity-verification', [UserIdentityVerificationController::class, 'store'])
        ->middleware(['legal.consent:account', 'throttle:5,60']);
    // 钱包资产（总览/积分/钱包账户流水）
    Route::middleware('module.gate:module_wallet')->group(function () {
        Route::get('/me/asset-overview', [UserAssetOverviewController::class, 'show'])->middleware('legal.consent:account');
        Route::get('/points/account', [UserAssetLedgerController::class, 'pointAccount'])->middleware('legal.consent:account');
        Route::get('/points/batches', [UserAssetLedgerController::class, 'pointBatches'])->middleware('legal.consent:account');
        Route::get('/points/transactions', [UserAssetLedgerController::class, 'pointTransactions'])->middleware('legal.consent:account');
        Route::get('/points/debts', [UserAssetLedgerController::class, 'pointDebts'])->middleware('legal.consent:account');
        Route::get('/wallet/account', [UserAssetLedgerController::class, 'walletAccount'])->middleware('legal.consent:wallet');
        Route::get('/wallet/transactions', [UserAssetLedgerController::class, 'walletTransactions'])->middleware('legal.consent:wallet');
    });
    // 提现（含银行卡管理）
    Route::middleware('module.gate:module_withdraw')->group(function () {
        Route::get('/wallet/withdrawals', [UserAssetLedgerController::class, 'withdrawals'])->middleware('legal.consent:wallet');
        Route::get('/wallet/withdrawal-rules', [UserAssetLedgerController::class, 'withdrawalRules'])->middleware('legal.consent:wallet');
        Route::get('/wallet/withdrawal-quote', [UserAssetLedgerController::class, 'withdrawalQuote'])->middleware('legal.consent:wallet');
        Route::post('/wallet/withdrawals', [UserAssetLedgerController::class, 'createWithdrawal'])->middleware(['legal.consent:wallet', 'throttle:10,1']);
        Route::get('/wallet/bank-cards', [UserBankCardController::class, 'index'])->middleware('legal.consent:wallet');
        Route::post('/wallet/bank-cards', [UserBankCardController::class, 'store'])->middleware(['legal.consent:wallet', 'throttle:10,1']);
        Route::put('/wallet/bank-cards/{userBankCard}/default', [UserBankCardController::class, 'setDefault'])->middleware('legal.consent:wallet');
        Route::delete('/wallet/bank-cards/{userBankCard}', [UserBankCardController::class, 'destroy'])->middleware('legal.consent:wallet');
    });
    // 余额充值
    Route::middleware('module.gate:module_wallet_recharge')->group(function () {
        Route::get('/wallet/recharges', [WalletRechargeController::class, 'index'])->middleware('legal.consent:wallet');
        Route::post('/wallet/recharges', [WalletRechargeController::class, 'store'])->middleware(['legal.consent:wallet', 'throttle:10,1']);
        Route::get('/wallet/recharges/{walletRecharge}', [WalletRechargeController::class, 'show'])->middleware('legal.consent:wallet');
        Route::post('/wallet/recharges/{walletRecharge}/payments', [WalletRechargeController::class, 'pay'])->middleware(['legal.consent:wallet', 'throttle:20,1']);
    });
    Route::get('/coupons', [UserAssetLedgerController::class, 'coupons'])->middleware('legal.consent:account');
    Route::get('/coupon-center', [UserAssetLedgerController::class, 'couponCenter'])->middleware('legal.consent:account');
    Route::post('/coupon-center/{couponTemplate}/claim', [UserAssetLedgerController::class, 'claimCoupon'])->middleware(['legal.consent:account', 'throttle:10,1']);
    Route::middleware('module.gate:module_referrals')->group(function () {
        Route::get('/growth/referrals', [ReferralController::class, 'index'])->middleware('legal.consent:account');
    });
    Route::prefix('me/distribution')->middleware('module.gate:module_distribution')->group(function () {
        Route::post('/share-tokens', [DistributionController::class, 'shareToken'])->middleware(['legal.consent:account', 'throttle:60,1']);
        Route::post('/attributions/claim', [DistributionController::class, 'claim'])->middleware(['legal.consent:account', 'throttle:60,1']);
        Route::get('/overview', [DistributionController::class, 'overview']);
        Route::get('/commissions', [DistributionController::class, 'commissions']);
        Route::get('/profile', [DistributionController::class, 'profile']);
        Route::get('/applications', [DistributionController::class, 'applications']);
        Route::post('/applications', [DistributionController::class, 'storeApplication'])->middleware(['campus.bound', 'throttle:10,1']);
        Route::get('/team', [DistributionController::class, 'team']);
        Route::get('/levels', [DistributionController::class, 'levels']);
        Route::get('/invite', [DistributionController::class, 'invite']);
    });
    Route::middleware('module.gate:module_checkin')->group(function () {
        Route::get('/growth/check-in', [DailyCheckInController::class, 'show'])->middleware('legal.consent:account');
        Route::post('/growth/check-in', [DailyCheckInController::class, 'store'])->middleware(['legal.consent:account', 'throttle:10,1']);
    });
    Route::middleware('module.gate:module_lottery')->group(function () {
        Route::get('/growth/lottery', [LotteryController::class, 'show'])->middleware('legal.consent:account');
        Route::post('/growth/lottery/spin', [LotteryController::class, 'store'])->middleware(['legal.consent:account', 'throttle:20,1']);
        Route::get('/growth/lottery/records', [LotteryController::class, 'records'])->middleware('legal.consent:account');
        Route::post('/growth/lottery/records/{record}/address', [LotteryController::class, 'updateAddress'])->middleware('legal.consent:account');
        Route::post('/growth/lottery/records/{record}/confirm', [LotteryController::class, 'confirmReceipt'])->middleware('legal.consent:account');
    });
    Route::get('/notifications', [NotificationController::class, 'index'])->middleware('legal.consent:account');
    Route::get('/support-tickets', [SupportTicketController::class, 'index'])->middleware('legal.consent:account');
    Route::post('/support-tickets', [SupportTicketController::class, 'store'])->middleware(['legal.consent:account', 'throttle:10,1']);
    Route::get('/support-tickets/{supportTicket}', [SupportTicketController::class, 'show'])->middleware('legal.consent:account');
    Route::post('/support-tickets/{supportTicket}/messages', [SupportTicketController::class, 'reply'])->middleware(['legal.consent:account', 'throttle:30,1']);
    Route::post('/support-tickets/{supportTicket}/close', [SupportTicketController::class, 'close'])->middleware('legal.consent:account');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->middleware('legal.consent:account');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->middleware('legal.consent:account');
    Route::get('/notification-preferences', [NotificationController::class, 'preference'])->middleware('legal.consent:account');
    Route::put('/notification-preferences', [NotificationController::class, 'updatePreference'])->middleware('legal.consent:account');
    Route::get('/notification-subscriptions/wechat', [NotificationController::class, 'wechatSubscriptionOptions'])->middleware('legal.consent:account');
    Route::post('/notification-subscriptions/wechat', [NotificationController::class, 'recordWechatSubscriptions'])->middleware(['legal.consent:account', 'throttle:20,1']);
    Route::get('/notification-subscriptions/official-account', [NotificationController::class, 'wechatOfficialAccountTemplates'])->middleware('legal.consent:account');
    Route::post('/growth/referrals', [ReferralController::class, 'bind'])->middleware(['module.gate:module_referrals', 'legal.consent:account', 'throttle:5,1']);
    // 社区发帖/互动（浏览门禁在公开区；父链 module_community 关闭时由 gate 服务级联关闭）
    Route::middleware('module.gate:module_community_post')->group(function () {
        Route::get('/community/my-posts', [CommunityPostController::class, 'mine'])->middleware('legal.consent:community');
        Route::get('/community/shareable-products', [CommunityPostController::class, 'shareableProducts'])->middleware('legal.consent:community');
        // 付费置顶与社区广告投放：独立开关，审核期可单独下线而不影响社区发帖
        Route::middleware('module.gate:module_community_ad')->group(function () {
            Route::get('/community/ad-packages', [CommunityPromotionController::class, 'packages'])->middleware('legal.consent:community');
            Route::post('/community/posts/{post}/pin', [CommunityPromotionController::class, 'pinPost'])->middleware(['campus.bound', 'legal.consent:community', 'throttle:10,1']);
            Route::get('/community/my-pins', [CommunityPromotionController::class, 'myPins'])->middleware('legal.consent:community');
            Route::post('/community/ad-campaigns', [CommunityPromotionController::class, 'createCampaign'])->middleware(['campus.bound', 'legal.consent:community', 'throttle:10,1']);
            Route::get('/community/my-ad-campaigns', [CommunityPromotionController::class, 'myCampaigns'])->middleware('legal.consent:community');
            Route::post('/community/ad-campaigns/{campaign}/cancel', [CommunityPromotionController::class, 'cancelCampaign'])->middleware('legal.consent:community');
        });
        Route::delete('/community/comments/{comment}', [CommunityCommentController::class, 'destroy'])->middleware('legal.consent:community');
        Route::post('/community/posts', [CommunityPostController::class, 'store'])->middleware(['circle.context', 'campus.bound', 'legal.consent:community', 'throttle:20,1']);
        Route::put('/community/posts/{post}', [CommunityPostController::class, 'update'])->middleware('legal.consent:community');
        Route::delete('/community/posts/{post}', [CommunityPostController::class, 'destroy'])->middleware('legal.consent:community');
        Route::post('/community/posts/{post}/comments', [CommunityCommentController::class, 'store'])->middleware(['campus.bound', 'legal.consent:community', 'throttle:60,1']);
        Route::post('/community/posts/{post}/like', [CommunityEngagementController::class, 'like'])->middleware(['legal.consent:community', 'throttle:120,1']);
        Route::delete('/community/posts/{post}/like', [CommunityEngagementController::class, 'unlike'])->middleware(['legal.consent:community', 'throttle:120,1']);
        Route::post('/community/posts/{post}/favorite', [CommunityEngagementController::class, 'favorite'])->middleware(['legal.consent:community', 'throttle:120,1']);
        Route::delete('/community/posts/{post}/favorite', [CommunityEngagementController::class, 'unfavorite'])->middleware(['legal.consent:community', 'throttle:120,1']);
        Route::post('/community/activities', [CommunityActivityController::class, 'store'])->middleware(['campus.bound', 'legal.consent:community', 'throttle:10,1']);
        Route::post('/community/activities/{activity}/join', [CommunityActivityController::class, 'join'])->middleware(['legal.consent:community', 'throttle:30,1']);
        Route::delete('/community/activities/{activity}/join', [CommunityActivityController::class, 'leave'])->middleware(['legal.consent:community', 'throttle:30,1']);
        Route::get('/community/my-activities', [CommunityActivityController::class, 'mine'])->middleware('legal.consent:community');
    });
    // 校园拼车：发布、报名、取消（校区绑定后可用）
    Route::put('/campus-calendar/{event}/reminder', [CampusCalendarController::class, 'reminder'])->whereNumber('event')->middleware(['module.gate:module_campus_calendar', 'throttle:30,1']);
    Route::post('/carpool/trips', [CarpoolController::class, 'store'])->middleware(['module.gate:module_carpool', 'campus.bound', 'throttle:10,1']);
    Route::post('/carpool/trips/{trip}/cancel', [CarpoolController::class, 'cancel'])->middleware(['module.gate:module_carpool', 'throttle:20,1']);
    Route::post('/carpool/trips/{trip}/join', [CarpoolController::class, 'join'])->middleware(['module.gate:module_carpool', 'throttle:30,1']);
    Route::delete('/carpool/trips/{trip}/join', [CarpoolController::class, 'leave'])->middleware(['module.gate:module_carpool', 'throttle:30,1']);
    // 校园圈子：口令入圈 / 加入 / 退出
    Route::post('/circles/join-by-code', [CircleController::class, 'joinByCode'])->middleware(['module.gate:module_circle', 'throttle:20,1']);
    Route::post('/circles/{circle}/join', [CircleController::class, 'join'])->middleware(['module.gate:module_circle', 'throttle:60,1']);
    Route::delete('/circles/{circle}/join', [CircleController::class, 'leave'])->middleware(['module.gate:module_circle', 'throttle:60,1']);
    Route::put('/circles/{circle}/posts/{post}/highlight', [CirclePostController::class, 'highlight'])->middleware(['module.gate:module_circle', 'throttle:60,1']);
    Route::post('/circles/{circle}/posts/{post}/like', [CirclePostController::class, 'like'])->middleware(['module.gate:module_circle', 'throttle:60,1']);
    Route::delete('/circles/{circle}/posts/{post}/like', [CirclePostController::class, 'unlike'])->middleware(['module.gate:module_circle', 'throttle:60,1']);
    Route::post('/circles/{circle}/posts/{post}/comments', [CirclePostController::class, 'storeComment'])->middleware(['module.gate:module_circle', 'throttle:30,1']);
    // 圈内学习打卡：每天一次，发放积分并按需同步圈内动态
    Route::post('/circles/{circle}/checkin', [CircleCheckinController::class, 'store'])->middleware(['module.gate:module_circle', 'throttle:20,1']);
    // 圈主台：公告与成员管理
    Route::get('/circles/{circle}/applications', [CircleManageController::class, 'applications'])->middleware(['module.gate:module_circle', 'throttle:60,1']);
    Route::post('/circles/{circle}/applications/{application}', [CircleManageController::class, 'review'])->whereNumber('application')->middleware(['module.gate:module_circle', 'throttle:60,1']);
    Route::put('/circles/{circle}/settings', [CircleManageController::class, 'updateSettings'])->middleware(['module.gate:module_circle', 'throttle:30,1']);
    Route::put('/circles/{circle}/announcement', [CircleManageController::class, 'updateAnnouncement'])->middleware(['module.gate:module_circle', 'throttle:30,1']);
    Route::put('/circles/{circle}/members/{user}/role', [CircleManageController::class, 'updateMemberRole'])->middleware(['module.gate:module_circle', 'throttle:30,1']);
    Route::delete('/circles/{circle}/members/{user}', [CircleManageController::class, 'removeMember'])->middleware(['module.gate:module_circle', 'throttle:30,1']);
    // 成员治理：禁言、批量移出、公告未读明细与一键提醒
    Route::put('/circles/{circle}/members/{user}/mute', [CircleManageController::class, 'muteMember'])->middleware(['module.gate:module_circle', 'throttle:30,1']);
    Route::post('/circles/{circle}/members/batch-remove', [CircleManageController::class, 'removeMembers'])->middleware(['module.gate:module_circle', 'throttle:20,1']);
    Route::get('/circles/{circle}/announcement-reads', [CircleManageController::class, 'announcementReads'])->middleware(['module.gate:module_circle', 'throttle:60,1']);
    Route::post('/circles/{circle}/announcements/remind', [CircleManageController::class, 'remindAnnouncement'])->middleware(['module.gate:module_circle', 'throttle:10,1']);
    // 校园骑手认证：申请与状态查询
    Route::get('/me/rider-application', [RiderApplicationController::class, 'show'])->middleware('module.gate:module_rider');
    Route::post('/me/rider-application', [RiderApplicationController::class, 'store'])->middleware(['module.gate:module_rider', 'campus.bound', 'throttle:10,1']);
    Route::middleware('module.gate:module_follow')->group(function () {
        Route::get('/community/social/stats', [CommunitySocialController::class, 'stats'])->middleware('legal.consent:community');
        Route::get('/community/users/{userId}/following', [CommunitySocialController::class, 'following'])->middleware('legal.consent:community');
        Route::get('/community/users/{userId}/followers', [CommunitySocialController::class, 'followers'])->middleware('legal.consent:community');
        Route::post('/community/users/{userId}/follow', [CommunitySocialController::class, 'follow'])->middleware(['legal.consent:community', 'throttle:120,1']);
        Route::delete('/community/users/{userId}/follow', [CommunitySocialController::class, 'unfollow'])->middleware(['legal.consent:community', 'throttle:120,1']);
    });
    Route::post('/community/users/{userId}/block', [CommunityUserProfileController::class, 'block'])->middleware(['legal.consent:community', 'throttle:60,1']);
    Route::delete('/community/users/{userId}/block', [CommunityUserProfileController::class, 'unblock'])->middleware(['legal.consent:community', 'throttle:60,1']);
    // 举报/申诉属于安全治理通道，任何时候都可用，不挂模块门禁
    Route::post('/community/content/{contentType}/{contentId}/reports', [CommunityModerationController::class, 'report'])->middleware(['legal.consent:community', 'throttle:20,1']);
    Route::post('/community/moderation-actions/{action}/appeals', [CommunityModerationController::class, 'appeal'])->middleware(['legal.consent:community', 'throttle:10,1']);
    Route::get('/community/my-moderation-actions', [CommunityModerationController::class, 'mine'])->middleware('legal.consent:community');
    // 任务领取/提交/申诉
    Route::middleware('module.gate:module_tasks')->group(function () {
        Route::prefix('meal-draws')->middleware(['legal.consent:task', 'module.gate:module_meal_draw', 'throttle:40,1,meal-draws:'])->group(function () {
            Route::get('/', [MealController::class, 'index']);
            Route::post('/{draw}/join', [MealController::class, 'join'])->middleware('campus.bound');
            Route::post('/redeem', [MealController::class, 'redeem'])->middleware('throttle:10,1,meal-redeem:');
            Route::post('/{draw}/appeal', [MealController::class, 'appeal']);
            Route::post('/{draw}/submit', [MealController::class, 'submit']);
        });
        Route::post('/tasks/{task}/decline', [DispatchController::class, 'decline'])->middleware(['circle.context', 'campus.bound', 'legal.consent:task', 'throttle:20,1']);
        Route::post('/tasks/{task}/claims', [TaskHallController::class, 'claim'])->middleware(['circle.context', 'campus.bound', 'legal.consent:task', 'throttle:20,1']);
        Route::post('/tasks/{task}/reports', [TaskRiskController::class, 'report'])->middleware(['legal.consent:task', 'throttle:10,1']);
        Route::get('/task-accounts', [PlatformAccountController::class, 'mine'])->middleware('legal.consent:task');
        Route::post('/task-accounts', [PlatformAccountController::class, 'store'])->middleware(['legal.consent:task', 'throttle:20,1']);
        Route::get('/task-batches/{batch}', [PlatformAccountController::class, 'batch'])->middleware('legal.consent:task');
        Route::get('/task-claims', [TaskHallController::class, 'myClaims'])->middleware('legal.consent:task');
        Route::get('/task-claims/{taskClaim}', [TaskHallController::class, 'showClaim'])->middleware('legal.consent:task');
        Route::post('/task-claims/{taskClaim}/cancel', [TaskHallController::class, 'cancel'])->middleware('legal.consent:task');
        Route::get('/task-claims/{taskClaim}/submissions', [UserTaskSubmissionController::class, 'index'])->middleware('legal.consent:task');
        Route::post('/task-claims/{taskClaim}/submissions', [UserTaskSubmissionController::class, 'store'])->middleware(['legal.consent:task', 'throttle:20,1']);
        Route::post('/task-submissions/{taskSubmission}/withdraw', [UserTaskSubmissionController::class, 'withdraw'])->middleware('legal.consent:task');
        Route::get('/task-claims/{taskClaim}/rewards', [UserTaskSubmissionController::class, 'rewards'])->middleware('legal.consent:task');
        Route::post('/task-claims/{taskClaim}/appeals', [TaskAppealController::class, 'store'])->middleware(['legal.consent:task', 'throttle:10,1']);
        Route::post('/task-claims/{taskClaim}/material-viewed', [TaskHallController::class, 'markMaterialViewed'])->middleware(['legal.consent:task', 'throttle:60,1']);
    });
    // 培训考核：学习进度、考试与接单资格
    Route::middleware(['module.gate:module_exam', 'legal.consent:task'])->prefix('exam')->group(function () {
        Route::get('/requirements', [ExamController::class, 'requirements']);
        Route::get('/requirements/{requirement}', [ExamController::class, 'requirement']);
        Route::post('/requirements/{requirement}/attempts', [ExamController::class, 'start'])->middleware('throttle:20,1');
        Route::get('/materials/{material}', [ExamController::class, 'material']);
        Route::put('/materials/{material}/progress', [ExamController::class, 'progress'])->middleware('throttle:120,1');
        Route::get('/attempts', [ExamController::class, 'attempts']);
        Route::get('/attempts/{attempt}', [ExamController::class, 'attempt']);
        Route::post('/attempts/{attempt}/submit', [ExamController::class, 'submit'])->middleware('throttle:30,1');
        // 答题草稿：刷新或换端后可续考，不参与判分。
        Route::put('/attempts/{attempt}/answers', [ExamController::class, 'saveAnswers'])->middleware('throttle:120,1');
        Route::get('/qualifications', [ExamController::class, 'qualifications']);
        Route::get('/status', [ExamController::class, 'status']);
    });
    Route::get('/campus-address', [CampusAddressController::class, 'show'])->middleware('legal.consent:account');
    Route::get('/addresses', [UserAddressController::class, 'index'])->middleware('legal.consent:account');
    Route::post('/addresses', [UserAddressController::class, 'store'])->middleware('legal.consent:account');
    Route::put('/addresses/{address}', [UserAddressController::class, 'update'])->middleware('legal.consent:account');
    Route::delete('/addresses/{address}', [UserAddressController::class, 'destroy'])->middleware('legal.consent:account');
    // 商城交易：购物车/结算/订单/支付（父链 module_mall 关闭时级联关闭）
    Route::middleware('module.gate:module_mall_trade')->group(function () {
        Route::get('/cart', [CartController::class, 'show'])->middleware('legal.consent:account');
        Route::post('/cart/items', [CartController::class, 'store'])->middleware('legal.consent:account');
        Route::put('/cart/items/{cartItem}', [CartController::class, 'update'])->middleware('legal.consent:account');
        Route::delete('/cart/items/{cartItem}', [CartController::class, 'destroy'])->middleware('legal.consent:account');
        Route::post('/shipping/quote', [ShippingQuoteController::class, 'show'])->middleware('legal.consent:account');
        Route::post('/checkout/preview', [CheckoutController::class, 'preview'])->middleware('legal.consent:account');
        Route::get('/orders', [OrderController::class, 'index'])->middleware('legal.consent:account');
        Route::get('/orders/stats', [OrderController::class, 'stats'])->middleware('legal.consent:account');
        Route::post('/orders', [CheckoutController::class, 'store'])->middleware('legal.consent:account');
        Route::get('/orders/{order}', [OrderController::class, 'show'])->middleware('legal.consent:account');
        Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->middleware(['legal.consent:account', 'throttle:20,1']);
        Route::post('/orders/{order}/complete', [FulfillmentController::class, 'complete'])->middleware('legal.consent:account');
        Route::get('/orders/{order}/payments', [PaymentController::class, 'index'])->middleware('legal.consent:account');
        Route::post('/orders/{order}/payments', [PaymentController::class, 'store'])->middleware(['legal.consent:account', 'throttle:20,1']);
        Route::get('/payments/{payment}', [PaymentController::class, 'show'])->middleware('legal.consent:account');
        Route::get('/order-batches/{orderBatch}', [OrderController::class, 'batch'])->middleware('legal.consent:account');
    });
    // 售后服务（退款/换货；父链 mall_trade → mall 关闭时级联关闭）
    Route::middleware('module.gate:module_after_sale')->group(function () {
        Route::get('/refunds', [RefundController::class, 'index'])->middleware('legal.consent:account');
        Route::post('/refunds', [RefundController::class, 'store'])->middleware('legal.consent:account');
        Route::post('/refunds/{refund}/return-shipment', [RefundController::class, 'submitReturn'])->middleware('legal.consent:account');
        Route::post('/refunds/{refund}/cancel', [RefundController::class, 'cancel'])->middleware('legal.consent:account');
        Route::post('/exchanges', [ExchangeController::class, 'store'])->middleware('legal.consent:account');
        Route::get('/exchanges', [ExchangeController::class, 'index'])->middleware('legal.consent:account');
        Route::get('/exchanges/{exchange}', [ExchangeController::class, 'show'])->middleware('legal.consent:account');
        Route::post('/exchanges/{exchange}/return-shipment', [ExchangeController::class, 'submitReturn'])->middleware('legal.consent:account');
        Route::post('/exchanges/{exchange}/complete', [ExchangeController::class, 'complete'])->middleware('legal.consent:account');
        Route::post('/exchanges/{exchange}/cancel', [ExchangeController::class, 'cancel'])->middleware('legal.consent:account');
    });
    Route::get('/me/legal-consents', [UserLegalConsentController::class, 'index']);
    Route::get('/me/legal-consents/pending', [UserLegalConsentController::class, 'pending']);
    Route::post('/me/legal-consents', [UserLegalConsentController::class, 'store']);
    Route::put('/me/phone', [PhoneBindingController::class, 'store'])
        ->middleware('legal.consent:account');
    Route::put('/me/phone/wechat', [PhoneBindingController::class, 'storeFromWechat'])
        ->middleware(['legal.consent:account', 'throttle:10,1']);
    Route::put('/me/phone/change', [PhoneBindingController::class, 'change'])
        ->middleware(['legal.consent:account', 'throttle:10,1']);
    Route::get('/me/privacy-requests', [PrivacyRequestController::class, 'index'])->middleware('legal.consent:account');
    Route::post('/me/privacy-requests', [PrivacyRequestController::class, 'store'])->middleware('legal.consent:account');
    Route::get('/me/account-cancellation/eligibility', [AccountCancellationController::class, 'eligibility'])->middleware('legal.consent:account_cancellation');
    Route::get('/me/account-cancellation', [AccountCancellationController::class, 'show'])->middleware('legal.consent:account_cancellation');
    Route::post('/me/account-cancellation', [AccountCancellationController::class, 'store'])->middleware('legal.consent:account_cancellation');
    Route::delete('/me/account-cancellation', [AccountCancellationController::class, 'destroy'])->middleware('legal.consent:account_cancellation');
    Route::post('/files/upload-tickets', [UploadController::class, 'ticket'])->middleware('throttle:20,1');
    Route::post('/files/{file}/complete', [UploadController::class, 'complete'])->middleware('throttle:30,1');
    Route::get('/files/{file}', [UploadController::class, 'show']);
    Route::get('/files/{file}/content', [UploadController::class, 'download'])->middleware('throttle:60,1');

    // 二手闲置（含 IM 聊天：会话依附闲置/交易场景）
    Route::middleware('module.gate:module_second_hand')->group(function () {
        Route::post('/second-hand/items', [SecondHandItemController::class, 'store'])->middleware(['campus.bound', 'legal.consent:account', 'throttle:20,1']);
        Route::put('/second-hand/items/{item}', [SecondHandItemController::class, 'update'])->middleware('legal.consent:account');
        Route::delete('/second-hand/items/{item}', [SecondHandItemController::class, 'destroy'])->middleware('legal.consent:account');
        Route::post('/second-hand/items/{item}/relist', [SecondHandItemController::class, 'relist'])->middleware('legal.consent:account');
        Route::get('/second-hand/my-items', [SecondHandItemController::class, 'mine'])->middleware('legal.consent:account');
        Route::post('/second-hand/items/{item}/favorite', [SecondHandItemController::class, 'favorite'])->middleware('legal.consent:account');
        Route::delete('/second-hand/items/{item}/favorite', [SecondHandItemController::class, 'unfavorite'])->middleware('legal.consent:account');
        Route::get('/second-hand/orders', [SecondHandOrderController::class, 'index'])->middleware('legal.consent:account');
        Route::post('/second-hand/orders', [SecondHandOrderController::class, 'store'])->middleware(['campus.bound', 'legal.consent:account', 'throttle:20,1']);
        Route::get('/second-hand/orders/{order}', [SecondHandOrderController::class, 'show'])->middleware('legal.consent:account');
        Route::post('/second-hand/orders/{order}/pay', [SecondHandOrderController::class, 'pay'])->middleware(['legal.consent:account', 'throttle:10,1']);
        Route::post('/second-hand/orders/{order}/ship', [SecondHandOrderController::class, 'ship'])->middleware('legal.consent:account');
        Route::post('/second-hand/orders/{order}/complete', [SecondHandOrderController::class, 'complete'])->middleware('legal.consent:account');
        Route::post('/second-hand/orders/{order}/cancel', [SecondHandOrderController::class, 'cancel'])->middleware('legal.consent:account');
        Route::post('/second-hand/orders/{order}/rate', [SecondHandRatingController::class, 'store'])->middleware('legal.consent:account');
        Route::get('/second-hand/orders/{order}/ratings', [SecondHandRatingController::class, 'index'])->middleware('legal.consent:account');
        Route::put('/second-hand/ratings/{rating}/reply', [SecondHandRatingController::class, 'reply'])->middleware('legal.consent:account');
        Route::get('/users/{user}/second-hand-ratings', [SecondHandRatingController::class, 'userRatings']);
        Route::post('/second-hand/orders/{order}/refund', [SecondHandRefundController::class, 'request'])->middleware('legal.consent:account');
        Route::post('/second-hand/orders/{order}/refund/respond', [SecondHandRefundController::class, 'respond'])->middleware('legal.consent:account');
        Route::get('/second-hand/orders/{order}/refund', [SecondHandRefundController::class, 'show'])->middleware('legal.consent:account');
        Route::post('/second-hand/orders/{order}/refund/cancel', [SecondHandRefundController::class, 'cancel'])->middleware('legal.consent:account');
        Route::post('/second-hand/orders/{order}/refund/escalate', [SecondHandRefundController::class, 'escalate'])->middleware('legal.consent:account');

        // IM 聊天：受 module_chat 门禁控制（审核期自动关闭）
        Route::middleware('module.gate:module_chat')->group(function () {
            Route::get('/chat/conversations', [ChatController::class, 'conversations'])->middleware('legal.consent:account');
            Route::post('/chat/conversations', [ChatController::class, 'store'])->middleware('legal.consent:account');
            Route::get('/chat/conversations/{conversation}/messages', [ChatController::class, 'messages'])->middleware('legal.consent:account');
            Route::post('/chat/conversations/{conversation}/messages', [ChatController::class, 'send'])->middleware(['legal.consent:account', 'throttle:30,1']);
            Route::post('/chat/conversations/{conversation}/read', [ChatController::class, 'read'])->middleware('legal.consent:account');
        });
    });

    // 资料共享：获取网盘地址、投喂、求资料与举报
    Route::middleware('module.gate:module_material')->group(function () {
        Route::post('/materials/{material}/fetch', [MaterialController::class, 'fetch'])->middleware(['legal.consent:account', 'throttle:30,1']);
        Route::post('/materials/{material}/reports', [MaterialController::class, 'report'])->middleware(['legal.consent:account', 'throttle:20,1']);
        Route::get('/my-material-fetches', [MaterialController::class, 'myFetches'])->middleware('legal.consent:account');
    });
    Route::middleware('module.gate:module_material_post')->group(function () {
        Route::get('/my-materials', [MaterialController::class, 'mine'])->middleware('legal.consent:account');
        Route::post('/materials', [MaterialController::class, 'store'])->middleware(['circle.context', 'campus.bound', 'legal.consent:account', 'throttle:10,1']);
    });
    Route::middleware('module.gate:module_material_request')->group(function () {
        Route::get('/my-material-requests', [MaterialRequestController::class, 'mine'])->middleware('legal.consent:account');
        Route::post('/material-requests', [MaterialRequestController::class, 'store'])->middleware(['campus.bound', 'legal.consent:account', 'throttle:10,1']);
    });

    // 在线课程：报名、支付、学习与认证申请
    Route::middleware('module.gate:module_course')->group(function () {
        Route::post('/courses/{course}/enrollments', [CourseEnrollmentController::class, 'store'])->middleware(['circle.context', 'campus.bound', 'throttle:20,1']);
        Route::get('/course-enrollments', [CourseEnrollmentController::class, 'index']);
        Route::get('/course-enrollments/{enrollment}', [CourseEnrollmentController::class, 'show']);
        Route::post('/course-enrollments/{enrollment}/payments', [CourseEnrollmentController::class, 'pay'])->middleware('throttle:20,1');
        Route::post('/course-enrollments/{enrollment}/cancel', [CourseEnrollmentController::class, 'cancel'])->middleware('throttle:20,1');
        Route::get('/course-enrollments/{enrollment}/outline', [CourseLearningController::class, 'outline']);
        Route::put('/course-enrollments/{enrollment}/lessons/{lesson}/progress', [CourseLearningController::class, 'progress'])->middleware('throttle:120,1');
        Route::get('/course-enrollments/{enrollment}/lessons/{lesson}/notes', [CourseLearningController::class, 'notes'])->middleware('throttle:120,1');
        Route::post('/course-enrollments/{enrollment}/lessons/{lesson}/notes', [CourseLearningController::class, 'saveNote'])->middleware('throttle:30,1');
        Route::post('/course-enrollments/{enrollment}/quizzes/{quiz}/attempts', [CourseLearningController::class, 'quiz'])->middleware('throttle:30,1');
        Route::post('/course-packages/{package}/enrollments', [CoursePackageEnrollmentController::class, 'store'])->middleware(['circle.context', 'campus.bound', 'throttle:20,1']);
        Route::get('/course-package-enrollments', [CoursePackageEnrollmentController::class, 'index']);
        Route::post('/course-package-enrollments/{enrollment}/payments', [CoursePackageEnrollmentController::class, 'pay'])->middleware('throttle:20,1');
        Route::post('/course-package-enrollments/{enrollment}/cancel', [CoursePackageEnrollmentController::class, 'cancel'])->middleware('throttle:20,1');
    });
    Route::middleware('module.gate:module_course_apply')->group(function () {
        Route::get('/me/course-role-applications', [CourseApplicationController::class, 'index']);
        Route::post('/me/course-role-applications', [CourseApplicationController::class, 'store'])->middleware(['campus.bound', 'throttle:5,60']);
    });
    Route::middleware('module.gate:module_course_tutor')->prefix('course-tutor')->group(function () {
        Route::post('/media/assets/upload', [CourseTutorController::class, 'uploadMedia'])->middleware('throttle:20,1');
        Route::get('/dashboard', [CourseTutorController::class, 'dashboard']);
        Route::get('/courses', [CourseTutorController::class, 'courses']);
        Route::post('/courses', [CourseTutorController::class, 'store'])->middleware('throttle:20,1');
        Route::get('/courses/{course}', [CourseTutorController::class, 'show']);
        Route::put('/courses/{course}', [CourseTutorController::class, 'update']);
        Route::put('/courses/{course}/outline', [CourseTutorController::class, 'outline']);
        Route::post('/courses/{course}/submit', [CourseTutorController::class, 'submit'])->middleware('throttle:20,1');
        Route::get('/courses/{course}/students', [CourseTutorController::class, 'students']);
    });

    // 达人中心：入驻申请、进度与达人中心
    Route::middleware('module.gate:module_talent')->prefix('me/talent')->group(function () {
        Route::get('/meta', [TalentApplicationController::class, 'meta']);
        Route::get('/applications', [TalentApplicationController::class, 'index']);
        Route::post('/applications', [TalentApplicationController::class, 'store'])->middleware(['campus.bound', 'throttle:5,60']);
        Route::post('/applications/{application}/withdraw', [TalentApplicationController::class, 'withdraw'])->middleware('throttle:10,1');
        Route::post('/reauthorization', [TalentApplicationController::class, 'requestReauthorization'])->middleware('throttle:5,1');
        Route::get('/center', [TalentApplicationController::class, 'center']);
        Route::put('/profile', [TalentApplicationController::class, 'updateProfile'])->middleware('throttle:20,1');
        Route::get('/profile-change-requests', [TalentApplicationController::class, 'profileChangeRequests']);
        Route::post('/accounts', [TalentApplicationController::class, 'storeAccount'])->middleware('throttle:20,1');
        Route::put('/accounts/{account}', [TalentApplicationController::class, 'updateAccount'])->middleware('throttle:20,1');
        Route::delete('/accounts/{account}', [TalentApplicationController::class, 'destroyAccount'])->middleware('throttle:20,1');
    });

    // 快递代取：下单、支付、跑腿抢单与确认完成
    Route::prefix('express-pickup')->middleware('module.gate:module_express_pickup')->group(function () {
        Route::get('/orders', [ExpressPickupOrderController::class, 'index']);
        Route::post('/orders', [ExpressPickupOrderController::class, 'store'])->middleware('throttle:20,1');
        Route::get('/orders/{order}', [ExpressPickupOrderController::class, 'show']);
        Route::post('/orders/{order}/cancel', [ExpressPickupOrderController::class, 'cancel'])->middleware('throttle:20,1');
        Route::post('/orders/{order}/confirm', [ExpressPickupOrderController::class, 'confirm'])->middleware('throttle:20,1');
        Route::post('/orders/{order}/dispute', [ExpressPickupOrderController::class, 'dispute'])->middleware('throttle:10,1');
        Route::post('/orders/{order}/payments', [ExpressPickupPaymentController::class, 'store'])->middleware('throttle:20,1');

        Route::get('/runners/me', [ExpressPickupRunnerController::class, 'profile']);
        Route::post('/runners/apply', [ExpressPickupRunnerController::class, 'apply'])->middleware('throttle:5,1');
        Route::get('/runner/orders', [ExpressPickupRunnerController::class, 'hall']);
        Route::get('/runner/mine', [ExpressPickupRunnerController::class, 'mine']);
        Route::post('/runner/orders/{order}/accept', [ExpressPickupRunnerController::class, 'accept'])->middleware('throttle:20,1');
        Route::post('/runner/orders/{order}/pickup', [ExpressPickupRunnerController::class, 'pickup'])->middleware('throttle:20,1');
        Route::post('/runner/orders/{order}/deliver', [ExpressPickupRunnerController::class, 'deliver'])->middleware('throttle:20,1');
    });

    // 地推：团队、推广任务、推广位、交单与收益（独立于任务积分口径）
    Route::prefix('push')->middleware('module.gate:module_referrals')->group(function () {
        Route::get('/center', [UserPushController::class, 'center']);
        Route::get('/teams', [UserPushController::class, 'teams']);
        Route::get('/teams/{team}', [UserPushController::class, 'team']);
        Route::post('/teams/{team}/apply', [UserPushController::class, 'apply'])->middleware(['campus.bound', 'throttle:10,1']);
        Route::post('/leader-applications', [UserPushController::class, 'applyAsLeader'])->middleware(['campus.bound', 'throttle:5,1']);
        Route::get('/my-team', [UserPushController::class, 'myTeam']);
        Route::post('/applications/{application}/review', [UserPushController::class, 'reviewApplication'])->middleware('throttle:30,1');
        Route::post('/my-team/leave', [UserPushController::class, 'leave']);
        Route::get('/tasks', [UserPushController::class, 'tasks']);
        Route::get('/tasks/{task}', [UserPushController::class, 'task']);
        Route::post('/tasks/{task}/positions', [UserPushController::class, 'claim'])->middleware(['campus.bound', 'throttle:20,1']);
        Route::get('/positions', [UserPushController::class, 'positions']);
        Route::post('/positions/{position}/release', [UserPushController::class, 'release'])->middleware('throttle:20,1');
        Route::post('/positions/{position}/submissions', [UserPushController::class, 'submit'])->middleware('throttle:20,1');
        Route::get('/submissions', [UserPushController::class, 'submissions']);
        Route::get('/earnings', [UserPushController::class, 'earnings']);
    });

    // 校区代理交流板（仅绑定过公众号 / 小程序 openid 的代理可访问，所有代理互相可见）
    Route::prefix('campus-agent')->group(function () {
        Route::get('/posts', [CampusAgentPostController::class, 'index']);
        Route::get('/posts/{post}', [CampusAgentPostController::class, 'show']);
        Route::post('/posts', [CampusAgentPostController::class, 'store'])->middleware('throttle:20,1');
        Route::post('/posts/{post}/moments', [CampusAgentPostController::class, 'shareMoment'])->middleware('throttle:10,1');
        Route::delete('/posts/{post}', [CampusAgentPostController::class, 'destroy']);
    });

    // 广播鉴权（WebSocket 私有频道）
    Route::post('/broadcasting/auth', function (Request $request) {
        return Broadcast::auth($request);
    });
});

Route::prefix('admin')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::post('/login', [AdminAuthController::class, 'login'])->middleware('throttle:20,1');
        Route::post('/refresh', [AdminAuthController::class, 'refresh'])->middleware('throttle:30,1');
        Route::post('/mfa/verify', [AdminAuthController::class, 'verifyMfa'])->middleware('throttle:10,1');
        // 公众号 H5 免密登录：微信 code 匹配已绑定的管理员
        Route::post('/wechat/login', [AdminWechatAuthController::class, 'login'])->middleware('throttle:10,1');
    });
    // 任务订单导出中的截图使用限时签名链接，供 CSV/Excel 离线打开。
    Route::get('/task-submissions/{taskSubmission}/evidence/{file}', [AdminTaskSubmissionController::class, 'exportFile'])
        ->middleware('signed')
        ->name('admin.task-submission.evidence');

    Route::middleware(['auth.admin', 'admin.campus', 'admin.password_changed'])->group(function () {
        // 校区频道是超管专属维护入口，路由层先按 campus.manage 拦截，控制器内再校验 super_admin。
        Route::get('/campus-channels', [ChannelController::class, 'index'])
            ->middleware('admin.permission:campus.manage');
        Route::get('/campus-channels/memberships', [ChannelMembership::class, 'index'])
            ->middleware('admin.permission:campus.manage');
        Route::post('/campus-channels/memberships/{membership}', [ChannelMembership::class, 'review'])
            ->middleware(['admin.permission:campus.manage', 'admin.recent_verification', 'throttle:30,1']);
        Route::post('/campus-channels', [ChannelController::class, 'change'])
            ->middleware(['admin.permission:campus.manage', 'admin.recent_verification', 'throttle:30,1']);
        Route::post('/auth/logout', [AdminAuthController::class, 'logout']);
        Route::post('/auth/verify', [AdminAuthController::class, 'verifyRecent']);
        Route::put('/auth/password', [AdminAuthController::class, 'changePassword'])->middleware('throttle:5,1');
        // 微信绑定状态与绑定/解绑（账号安全操作，要求近期验证）
        Route::get('/auth/wechat/binding', [AdminWechatAuthController::class, 'show'])->middleware('throttle:30,1');
        Route::post('/auth/wechat/bind', [AdminWechatAuthController::class, 'bind'])
            ->middleware(['admin.recent_verification', 'throttle:5,1']);
        Route::delete('/auth/wechat/binding', [AdminWechatAuthController::class, 'unbind'])
            ->middleware(['admin.recent_verification', 'throttle:5,1']);
        Route::get('/me', [AdminCurrentUserController::class, 'show']);
        Route::get('/navigation', [AdminCurrentUserController::class, 'navigation']);
        // 店长PC工作台：门店列表与平台重置店长密码（首次登录仍需强制改密）
        Route::get('/manager/stores', [StoreManagerPortalController::class, 'stores'])->middleware('admin.permission:store.manager_portal');
        // 平台单店管理控制台：门店摘要与当前管理员能力
        Route::get('/stores/{store}/console-context', [StoreManagerPortalController::class, 'context'])->middleware('admin.permission:store.manage');
        Route::post('/store-managers/reset-password', [StoreManagerPortalController::class, 'resetPassword'])->middleware('admin.permission:store.manage|rbac.manage');
        // 管理员个人页面收藏（常用收藏菜单），属个人偏好，不挂功能权限。
        Route::get('/page-favorites', [AdminPageFavoriteController::class, 'index']);
        Route::post('/page-favorites', [AdminPageFavoriteController::class, 'store']);
        Route::delete('/page-favorites', [AdminPageFavoriteController::class, 'destroy']);
        Route::get('/campuses', [AdminCampusController::class, 'index'])->middleware('admin.permission:campus.manage');
        Route::get('/campus-backfill/reports', [AdminCampusBackfillController::class, 'index'])->middleware('admin.permission:campus.manage');
        Route::get('/campus-backfill/reports/{batch}', [AdminCampusBackfillController::class, 'show'])->middleware('admin.permission:campus.manage');
        Route::post('/campuses', [AdminCampusController::class, 'store'])->middleware('admin.permission:rbac.manage');
        Route::get('/campuses/{campus}', [AdminCampusController::class, 'show'])->middleware('admin.permission:campus.manage');
        Route::put('/campuses/{campus}', [AdminCampusController::class, 'update'])->middleware('admin.permission:campus.manage');
        Route::put('/campuses/{campus}/agents', [AdminCampusController::class, 'agents'])->middleware('admin.permission:rbac.manage');
        Route::get('/campus-agents', [AdminCampusController::class, 'agentIndex'])->middleware('admin.permission:rbac.manage');
        Route::get('/campus-agent-options', [AdminCampusController::class, 'agentOptions'])->middleware('admin.permission:rbac.manage');
        Route::get('/campus-options', [AdminCampusController::class, 'options'])->middleware('admin.permission:rbac.manage|campus.manage');
        Route::get('/region-agents', [AdminRegionAgentController::class, 'index'])->middleware('admin.permission:rbac.manage');
        Route::get('/region-agent-regions', [AdminRegionAgentController::class, 'regionOptions'])->middleware('admin.permission:rbac.manage');
        Route::put('/region-agents/{adminUser}/assignments', [AdminRegionAgentController::class, 'assignments'])
            ->middleware(['admin.permission:rbac.manage', 'admin.recent_verification']);
        Route::get('/region-agents/{adminUser}/storage', [AdminAgentStorageController::class, 'show'])
            ->middleware(['admin.permission:rbac.manage', 'admin.platform']);
        Route::put('/region-agents/{adminUser}/storage', [AdminAgentStorageController::class, 'update'])
            ->middleware(['admin.permission:rbac.manage', 'admin.recent_verification', 'admin.platform']);
        Route::post('/region-agents/{adminUser}/storage/test', [AdminAgentStorageController::class, 'test'])
            ->middleware(['admin.permission:rbac.manage', 'admin.recent_verification', 'admin.platform']);
        Route::get('/campus-agents/{adminUser}/storage', [AdminAgentStorageController::class, 'show'])
            ->middleware(['admin.permission:rbac.manage', 'admin.platform']);
        Route::put('/campus-agents/{adminUser}/storage', [AdminAgentStorageController::class, 'update'])
            ->middleware(['admin.permission:rbac.manage', 'admin.recent_verification', 'admin.platform']);
        Route::post('/campus-agents/{adminUser}/storage/test', [AdminAgentStorageController::class, 'test'])
            ->middleware(['admin.permission:rbac.manage', 'admin.recent_verification', 'admin.platform']);

        Route::prefix('campus-address')->middleware('admin.permission:campus_address.manage')->group(function () {
            Route::get('/', [AdminCampusAddressController::class, 'show']);
            Route::put('/settings', [AdminCampusAddressController::class, 'updateSettings']);
            Route::post('/nodes', [AdminCampusAddressController::class, 'store']);
            Route::post('/nodes/batch', [AdminCampusAddressController::class, 'batchStore']);
            Route::put('/nodes/{node}', [AdminCampusAddressController::class, 'update']);
            Route::get('/fees/template', [AdminCampusAddressController::class, 'template']);
            Route::post('/fees/preview', [AdminCampusAddressController::class, 'previewImport']);
            Route::post('/fees/commit', [AdminCampusAddressController::class, 'commitImport']);
        });
        Route::get('/region-dealer-discounts', [AdminRegionDealerSettingController::class, 'show'])->middleware('admin.permission:dealer.settings_manage');
        Route::put('/region-dealer-discounts', [AdminRegionDealerSettingController::class, 'update'])
            ->middleware(['admin.permission:dealer.settings_manage', 'admin.recent_verification']);
        Route::get('/dealer-orders', [AdminDealerPurchaseOrderController::class, 'index'])->middleware('admin.permission:dealer.order_manage|dealer.ship_manage');
        Route::get('/dealer-orders/{order}', [AdminDealerPurchaseOrderController::class, 'show'])->middleware('admin.permission:dealer.order_manage|dealer.ship_manage');
        Route::post('/dealer-orders/{order}/confirm-payment', [AdminDealerPurchaseOrderController::class, 'confirmPayment'])
            ->middleware(['admin.permission:dealer.order_manage', 'admin.recent_verification']);
        Route::post('/dealer-orders/{order}/ship', [AdminDealerPurchaseOrderController::class, 'ship'])
            ->middleware(['admin.permission:dealer.ship_manage', 'admin.recent_verification', 'throttle:30,1']);
        Route::get('/dealer-printers', [AdminDealerPrinterController::class, 'index'])->middleware('admin.permission:dealer.printer_manage');
        Route::post('/dealer-printers/preview', [AdminDealerPrinterController::class, 'preview'])->middleware('admin.permission:dealer.printer_manage');
        Route::post('/dealer-printers', [AdminDealerPrinterController::class, 'store'])->middleware(['admin.permission:dealer.printer_manage', 'throttle:30,1']);
        Route::put('/dealer-printers/{dealerPrinter}', [AdminDealerPrinterController::class, 'update'])->middleware(['admin.permission:dealer.printer_manage', 'throttle:30,1']);
        Route::delete('/dealer-printers/{dealerPrinter}', [AdminDealerPrinterController::class, 'destroy'])->middleware(['admin.permission:dealer.printer_manage', 'throttle:30,1']);
        Route::post('/dealer-printers/{dealerPrinter}/test', [AdminDealerPrinterController::class, 'test'])->middleware(['admin.permission:dealer.printer_manage', 'throttle:10,1']);
        Route::post('/dealer-printers/{dealerPrinter}/reveal', [AdminDealerPrinterController::class, 'reveal'])->middleware(['admin.permission:dealer.printer_manage', 'throttle:20,1']);
        Route::get('/dealer-print-jobs', [AdminDealerPrinterController::class, 'jobs'])->middleware('admin.permission:dealer.printer_manage|dealer.ship_manage');
        Route::post('/dealer-printer-jobs/{job}/reprint', [AdminDealerPrinterController::class, 'reprint'])->middleware(['admin.permission:dealer.printer_manage|dealer.ship_manage', 'throttle:30,1']);
        Route::post('/dealer-orders/{order}/print', [AdminDealerPrinterController::class, 'printOrder'])->middleware(['admin.permission:dealer.printer_manage|dealer.ship_manage', 'throttle:30,1']);
        Route::prefix('dealer-procurement')->middleware('admin.permission:dealer.procurement')->group(function (): void {
            Route::get('/catalog', [DealerProcurementController::class, 'catalog']);
            Route::post('/preview', [DealerProcurementController::class, 'preview']);
            Route::get('/orders', [DealerProcurementController::class, 'index']);
            Route::post('/orders', [DealerProcurementController::class, 'store'])->middleware('throttle:20,1');
            Route::get('/orders/{order}', [DealerProcurementController::class, 'show']);
            Route::post('/orders/{order}/cancel', [DealerProcurementController::class, 'cancel'])->middleware('throttle:20,1');
        });

        // 资料共享管理
        Route::get('/material/categories', [AdminMaterialController::class, 'categories'])->middleware('admin.permission:material.manage');
        Route::post('/material/categories', [AdminMaterialController::class, 'storeCategory'])->middleware('admin.permission:material.manage');
        Route::put('/material/categories/{category}', [AdminMaterialController::class, 'updateCategory'])->middleware('admin.permission:material.manage');
        Route::delete('/material/categories/{category}', [AdminMaterialController::class, 'destroyCategory'])->middleware('admin.permission:material.manage');
        Route::get('/materials', [AdminMaterialController::class, 'materials'])->middleware('admin.permission:material.manage');
        Route::get('/materials/{material}', [AdminMaterialController::class, 'show'])->middleware('admin.permission:material.manage');
        Route::post('/materials/{material}/review', [AdminMaterialController::class, 'review'])->middleware('admin.permission:material.manage');
        Route::post('/materials', [AdminMaterialController::class, 'store'])->middleware('admin.permission:material.manage');
        Route::put('/materials/{material}', [AdminMaterialController::class, 'update'])->middleware('admin.permission:material.manage');
        Route::get('/material-requests', [AdminMaterialController::class, 'requests'])->middleware('admin.permission:material.manage');
        Route::put('/material-requests/{materialRequest:public_id}', [AdminMaterialController::class, 'updateRequest'])->middleware('admin.permission:material.manage');
        Route::get('/material-reports', [AdminMaterialController::class, 'reports'])->middleware('admin.permission:material.manage');
        Route::post('/material-reports/{materialReport:public_id}/handle', [AdminMaterialController::class, 'handleReport'])->middleware('admin.permission:material.manage');

        // 卡密：平台卡密池、批量导入、批次撤回、解密审计与查看日志
        Route::get('/card-keys', [AdminCardKeyController::class, 'index'])->middleware('admin.permission:card_key.view');
        Route::get('/card-key-batches', [AdminCardKeyController::class, 'batches'])->middleware('admin.permission:card_key.view');
        Route::get('/card-key-audit-logs', [AdminCardKeyController::class, 'auditLogs'])->middleware('admin.permission:card_key.view');
        Route::get('/card-key-view-logs', [AdminCardKeyController::class, 'viewLogs'])->middleware('admin.permission:card_key.view');
        Route::get('/card-keys/{productSku}', [AdminCardKeyController::class, 'show'])->middleware('admin.permission:card_key.view');
        Route::put('/card-keys/{productSku}/fields', [AdminCardKeyController::class, 'updateFields'])->middleware(['admin.permission:card_key.manage', 'throttle:30,1']);
        Route::get('/card-keys/{productSku}/template', [AdminCardKeyController::class, 'template'])->middleware('admin.permission:card_key.manage');
        Route::get('/card-keys/{productSku}/items', [AdminCardKeyController::class, 'items'])->middleware('admin.permission:card_key.view');
        Route::post('/card-keys/{productSku}/import', [AdminCardKeyController::class, 'import'])->middleware(['admin.permission:card_key.manage', 'throttle:10,1']);
        Route::post('/card-keys/{productSku}/import-text', [AdminCardKeyController::class, 'importText'])->middleware(['admin.permission:card_key.manage', 'throttle:10,1']);
        Route::post('/card-key-items/{item}/void', [AdminCardKeyController::class, 'voidItem'])->middleware(['admin.permission:card_key.manage', 'throttle:30,1']);
        Route::post('/card-key-items/{item}/reveal', [AdminCardKeyController::class, 'reveal'])->middleware(['admin.permission:card_key.decrypt', 'admin.recent_verification', 'throttle:20,1']);
        Route::post('/card-key-batches/{batch}/revoke', [AdminCardKeyController::class, 'revokeBatch'])->middleware(['admin.permission:card_key.manage', 'throttle:20,1']);

        // 活码管理
        Route::get('/live-codes', [AdminLiveCodeController::class, 'index'])->middleware('admin.permission:live_code.manage');
        Route::post('/live-codes', [AdminLiveCodeController::class, 'store'])->middleware('admin.permission:live_code.manage');
        Route::put('/live-codes/{liveCode}', [AdminLiveCodeController::class, 'update'])->middleware('admin.permission:live_code.manage');
        Route::delete('/live-codes/{liveCode}', [AdminLiveCodeController::class, 'destroy'])->middleware('admin.permission:live_code.manage');

        // 课程中心：类目、课程审核与导师/班主任认证
        Route::get('/course/categories', [AdminCourseCategoryController::class, 'index'])->middleware('admin.permission:course.category_manage');
        Route::post('/course/categories', [AdminCourseCategoryController::class, 'store'])->middleware('admin.permission:course.category_manage');
        Route::put('/course/categories/{category}', [AdminCourseCategoryController::class, 'update'])->middleware('admin.permission:course.category_manage');
        Route::delete('/course/categories/{category}', [AdminCourseCategoryController::class, 'destroy'])->middleware('admin.permission:course.category_manage');
        Route::get('/course-enrollments', [AdminCourseEnrollmentController::class, 'index'])->middleware('admin.permission:course.view');
        Route::get('/courses', [AdminCourseController::class, 'index'])->middleware('admin.permission:course.view');
        Route::get('/courses/{course}', [AdminCourseController::class, 'show'])->middleware('admin.permission:course.view');
        Route::post('/courses/{course}/review', [AdminCourseController::class, 'review'])->middleware(['admin.permission:course.review', 'throttle:30,1']);
        Route::post('/courses/{course}/status', [AdminCourseController::class, 'status'])->middleware(['admin.permission:course.review', 'throttle:30,1']);
        Route::put('/courses/{course}/access', [AdminCourseController::class, 'access'])->middleware(['admin.permission:course.review', 'throttle:30,1']);
        Route::get('/course-packages', [AdminCoursePackageController::class, 'index'])->middleware('admin.permission:course.view');
        Route::post('/course-packages', [AdminCoursePackageController::class, 'store'])->middleware(['admin.permission:course.review', 'throttle:30,1']);
        Route::get('/course-packages/{package}', [AdminCoursePackageController::class, 'show'])->middleware('admin.permission:course.view');
        Route::get('/course-packages/{package}/enrollments', [AdminCoursePackageController::class, 'enrollments'])->middleware('admin.permission:course.view');
        Route::put('/course-packages/{package}', [AdminCoursePackageController::class, 'update'])->middleware(['admin.permission:course.review', 'throttle:30,1']);
        Route::put('/course-packages/{package}/access', [AdminCoursePackageController::class, 'access'])->middleware(['admin.permission:course.review', 'throttle:30,1']);
        Route::post('/course-packages/{package}/status', [AdminCoursePackageController::class, 'status'])->middleware(['admin.permission:course.review', 'throttle:30,1']);
        Route::get('/course-applications', [AdminCourseApplicationController::class, 'index'])->middleware('admin.permission:course.application_review');
        Route::post('/course-applications/{application}/review', [AdminCourseApplicationController::class, 'review'])->middleware(['admin.permission:course.application_review', 'throttle:30,1']);

        // 现金报名退款：钱包原路退回余额，线上支付提交渠道退款后取消报名
        Route::post('/course-enrollments/{enrollment}/refund', [AdminCourseEnrollmentController::class, 'refund'])->middleware(['admin.permission:after_sale.review|finance.manage', 'admin.recent_verification', 'throttle:30,1']);
        Route::post('/course-package-enrollments/{enrollment}/refund', [AdminCoursePackageEnrollmentController::class, 'refund'])->middleware(['admin.permission:after_sale.review|finance.manage', 'admin.recent_verification', 'throttle:30,1']);

        // 培训考核：试题库、试卷、考核规则与成绩
        Route::prefix('exam')->group(function () {
            Route::get('/meta', [AdminExamController::class, 'meta'])->middleware('admin.permission:exam.view');
            Route::get('/questions', [AdminExamController::class, 'questions'])->middleware('admin.permission:exam.view');
            Route::post('/questions', [AdminExamController::class, 'storeQuestion'])->middleware('admin.permission:exam.question_manage');
            Route::put('/questions/{question}', [AdminExamController::class, 'updateQuestion'])->middleware('admin.permission:exam.question_manage');
            Route::delete('/questions/{question}', [AdminExamController::class, 'destroyQuestion'])->middleware('admin.permission:exam.question_manage');
            Route::post('/questions/import', [AdminExamController::class, 'import'])->middleware(['admin.permission:exam.question_manage', 'throttle:20,1']);
            Route::get('/questions/template', [AdminExamController::class, 'template'])->middleware('admin.permission:exam.view');
            Route::get('/import-batches', [AdminExamController::class, 'importBatches'])->middleware('admin.permission:exam.view');
            Route::post('/import-batches/{batch}/rollback', [AdminExamController::class, 'rollback'])->middleware('admin.permission:exam.question_manage');

            Route::get('/papers', [AdminExamPaperController::class, 'index'])->middleware('admin.permission:exam.view');
            Route::post('/papers', [AdminExamPaperController::class, 'store'])->middleware('admin.permission:exam.paper_manage');
            Route::get('/papers/{paper}', [AdminExamPaperController::class, 'show'])->middleware('admin.permission:exam.view');
            Route::put('/papers/{paper}', [AdminExamPaperController::class, 'update'])->middleware('admin.permission:exam.paper_manage');
            Route::delete('/papers/{paper}', [AdminExamPaperController::class, 'destroy'])->middleware('admin.permission:exam.paper_manage');

            Route::get('/requirements', [AdminExamRequirementController::class, 'index'])->middleware('admin.permission:exam.view');
            Route::post('/requirements', [AdminExamRequirementController::class, 'store'])->middleware('admin.permission:exam.requirement_manage');
            Route::get('/requirements/{requirement}', [AdminExamRequirementController::class, 'show'])->middleware('admin.permission:exam.view');
            Route::put('/requirements/{requirement}', [AdminExamRequirementController::class, 'update'])->middleware('admin.permission:exam.requirement_manage');
            Route::delete('/requirements/{requirement}', [AdminExamRequirementController::class, 'destroy'])->middleware('admin.permission:exam.requirement_manage');
            Route::get('/course-lessons', [AdminExamRequirementController::class, 'courseLessons'])->middleware('admin.permission:exam.view');
            Route::get('/courses', [AdminExamRequirementController::class, 'courses'])->middleware('admin.permission:exam.view');

            Route::get('/attempts', [AdminExamRecordController::class, 'attempts'])->middleware('admin.permission:exam.attempt_view');
            Route::get('/attempts/export', [AdminExamRecordController::class, 'export'])->middleware('admin.permission:exam.attempt_view');
            Route::get('/attempts/{attempt}', [AdminExamRecordController::class, 'show'])->middleware('admin.permission:exam.attempt_view');
            Route::get('/qualifications', [AdminExamRecordController::class, 'qualifications'])->middleware('admin.permission:exam.attempt_view');
        });

        // 达人中心：入驻审核、达人库、商务合作与结算
        Route::get('/talent/meta', [AdminTalentProfileController::class, 'meta'])->middleware('admin.permission:talent.view');
        Route::get('/talent/applications', [AdminTalentApplicationController::class, 'index'])->middleware('admin.permission:talent.view');
        Route::post('/talent/applications/{application}/review', [AdminTalentApplicationController::class, 'review'])->middleware(['admin.permission:talent.review', 'throttle:30,1']);
        Route::get('/talent/profiles', [AdminTalentProfileController::class, 'index'])->middleware('admin.permission:talent.view');
        Route::get('/talent/profiles/export', [AdminTalentProfileController::class, 'export'])->middleware('admin.permission:talent.view');
        Route::get('/talent/report', [AdminTalentProfileController::class, 'report'])->middleware('admin.permission:talent.view');
        Route::get('/talent/profiles/{profile}', [AdminTalentProfileController::class, 'show'])->middleware('admin.permission:talent.view');
        Route::post('/talent/profiles/{profile}/status', [AdminTalentProfileController::class, 'status'])->middleware(['admin.permission:talent.manage', 'throttle:30,1']);
        Route::get('/talent/profile-change-requests', [AdminTalentProfileChangeController::class, 'index'])->middleware('admin.permission:talent.view');
        Route::post('/talent/profile-change-requests/{changeRequest}/review', [AdminTalentProfileChangeController::class, 'review'])->middleware(['admin.permission:talent.review', 'throttle:30,1']);
        Route::get('/talent/business-records', [AdminTalentBusinessController::class, 'index'])->middleware('admin.permission:talent.business_manage');
        Route::post('/talent/business-records', [AdminTalentBusinessController::class, 'store'])->middleware(['admin.permission:talent.business_manage', 'throttle:30,1']);
        Route::put('/talent/business-records/{record}', [AdminTalentBusinessController::class, 'update'])->middleware(['admin.permission:talent.business_manage', 'throttle:30,1']);
        Route::post('/talent/business-records/{record}/stage', [AdminTalentBusinessController::class, 'advance'])->middleware(['admin.permission:talent.business_manage', 'throttle:30,1']);
        Route::get('/talent/settlements', [AdminTalentSettlementController::class, 'index'])->middleware('admin.permission:talent.settle');
        Route::post('/talent/settlements', [AdminTalentSettlementController::class, 'store'])->middleware(['admin.permission:talent.settle', 'throttle:30,1']);
        Route::post('/talent/settlements/{settlement}/confirm', [AdminTalentSettlementController::class, 'confirm'])->middleware(['admin.permission:talent.settle', 'throttle:30,1']);
        Route::get('/talent/levels', [AdminTalentLevelController::class, 'index'])->middleware('admin.permission:talent.view');
        Route::get('/talent/growth-logs', [AdminTalentLevelController::class, 'growthLogs'])->middleware('admin.permission:talent.view');
        // 等级与任务分类属于全局配置，写操作额外要求平台级管理员，避免校区角色改动全平台规则。
        Route::post('/talent/levels/recalculate', [AdminTalentLevelController::class, 'recalculate'])->middleware(['admin.permission:talent.manage', 'admin.recent_verification', 'admin.platform', 'throttle:10,1']);
        Route::post('/talent/levels', [AdminTalentLevelController::class, 'store'])->middleware(['admin.permission:talent.manage', 'admin.recent_verification', 'admin.platform', 'throttle:30,1']);
        Route::put('/talent/levels/{level}', [AdminTalentLevelController::class, 'update'])->middleware(['admin.permission:talent.manage', 'admin.recent_verification', 'admin.platform', 'throttle:30,1']);
        Route::get('/talent/platforms', [AdminTalentPlatformController::class, 'index'])->middleware('admin.permission:talent.view');
        Route::put('/talent/platforms/sort', [AdminTalentPlatformController::class, 'sort'])->middleware(['admin.permission:talent.manage', 'admin.recent_verification', 'admin.platform', 'throttle:30,1']);
        Route::post('/talent/platforms', [AdminTalentPlatformController::class, 'store'])->middleware(['admin.permission:talent.manage', 'admin.recent_verification', 'admin.platform', 'throttle:30,1']);
        Route::put('/talent/platforms/{platform}', [AdminTalentPlatformController::class, 'update'])->middleware(['admin.permission:talent.manage', 'admin.recent_verification', 'admin.platform', 'throttle:30,1']);
        Route::get('/talent/types', [AdminTalentTypeController::class, 'index'])->middleware('admin.permission:talent.view');
        Route::put('/talent/types/sort', [AdminTalentTypeController::class, 'sort'])->middleware(['admin.permission:talent.manage', 'admin.recent_verification', 'admin.platform', 'throttle:30,1']);
        Route::post('/talent/types', [AdminTalentTypeController::class, 'store'])->middleware(['admin.permission:talent.manage', 'admin.recent_verification', 'admin.platform', 'throttle:30,1']);
        Route::put('/talent/types/{type}', [AdminTalentTypeController::class, 'update'])->middleware(['admin.permission:talent.manage', 'admin.recent_verification', 'admin.platform', 'throttle:30,1']);
        Route::get('/talent/task-categories', [AdminTalentTaskCategoryController::class, 'index'])->middleware('admin.permission:talent.view');
        Route::put('/talent/task-categories/sort', [AdminTalentTaskCategoryController::class, 'sort'])->middleware(['admin.permission:talent.manage', 'admin.recent_verification', 'admin.platform', 'throttle:30,1']);
        Route::post('/talent/task-categories', [AdminTalentTaskCategoryController::class, 'store'])->middleware(['admin.permission:talent.manage', 'admin.recent_verification', 'admin.platform', 'throttle:30,1']);
        Route::put('/talent/task-categories/{category}', [AdminTalentTaskCategoryController::class, 'update'])->middleware(['admin.permission:talent.manage', 'admin.recent_verification', 'admin.platform', 'throttle:30,1']);

        // 快递代取：订单处理、跑腿审核、结算批次与校区小票机
        Route::prefix('express-pickup')->group(function () {
            Route::get('/orders', [AdminExpressPickupOrderController::class, 'index'])->middleware('admin.permission:express_pickup.view');
            Route::get('/orders/{order}', [AdminExpressPickupOrderController::class, 'show'])->middleware('admin.permission:express_pickup.view');
            Route::post('/orders/{order}/cancel', [AdminExpressPickupOrderController::class, 'cancel'])->middleware(['admin.permission:express_pickup.manage', 'throttle:30,1']);
            Route::post('/orders/{order}/dispute', [AdminExpressPickupOrderController::class, 'dispute'])->middleware(['admin.permission:express_pickup.manage', 'throttle:30,1']);
            Route::post('/orders/{order}/reprint', [AdminExpressPickupOrderController::class, 'reprint'])->middleware(['admin.permission:express_pickup.manage', 'throttle:30,1']);

            Route::get('/runners', [AdminExpressPickupRunnerController::class, 'index'])->middleware('admin.permission:express_pickup.view');
            Route::post('/runners/{runner}/review', [AdminExpressPickupRunnerController::class, 'review'])->middleware(['admin.permission:express_pickup.manage', 'throttle:30,1']);

            Route::get('/settlements', [AdminExpressPickupSettlementController::class, 'index'])->middleware('admin.permission:express_pickup.view');
            Route::post('/settlements', [AdminExpressPickupSettlementController::class, 'store'])->middleware(['admin.permission:express_pickup.settle', 'throttle:20,1']);
            Route::post('/settlements/{settlement}/confirm', [AdminExpressPickupSettlementController::class, 'confirm'])->middleware(['admin.permission:express_pickup.settle', 'throttle:20,1']);
            Route::post('/settlements/{settlement}/pay', [AdminExpressPickupSettlementController::class, 'pay'])->middleware(['admin.permission:express_pickup.settle', 'throttle:10,1']);

            Route::get('/printers', [AdminCampusPrinterController::class, 'index'])->middleware('admin.permission:express_pickup.printer_manage');
            Route::post('/printers/preview', [AdminCampusPrinterController::class, 'preview'])->middleware('admin.permission:express_pickup.printer_manage');
            Route::post('/printers', [AdminCampusPrinterController::class, 'store'])->middleware(['admin.permission:express_pickup.printer_manage', 'throttle:30,1']);
            Route::put('/printers/{printer}', [AdminCampusPrinterController::class, 'update'])->middleware(['admin.permission:express_pickup.printer_manage', 'throttle:30,1']);
            Route::delete('/printers/{printer}', [AdminCampusPrinterController::class, 'destroy'])->middleware(['admin.permission:express_pickup.printer_manage', 'throttle:30,1']);
            Route::post('/printers/{printer}/test', [AdminCampusPrinterController::class, 'test'])->middleware(['admin.permission:express_pickup.printer_manage', 'throttle:10,1']);
            Route::post('/printers/{printer}/reveal', [AdminCampusPrinterController::class, 'reveal'])->middleware(['admin.permission:express_pickup.printer_manage', 'throttle:20,1']);
        });
        // 地推运营：团队/成员/等级规则/推广任务/申请与交单/结算批次
        Route::prefix('push')->group(function () {
            Route::get('/teams', [AdminPushController::class, 'teams'])->middleware('admin.permission:push.view');
            // 区域/学校代理维护本区域地推运营账号（只允许分配本校或区域地推角色）
            Route::get('/admins', [AdminPushAdminController::class, 'index'])->middleware('admin.permission:push.admin_manage');
            Route::get('/campus-options', [AdminPushAdminController::class, 'campusOptions'])->middleware('admin.permission:push.admin_manage');
            Route::post('/admins', [AdminPushAdminController::class, 'store'])
                ->middleware(['admin.permission:push.admin_manage', 'admin.recent_verification']);
            Route::put('/admins/{adminUser}/roles', [AdminPushAdminController::class, 'roles'])
                ->middleware(['admin.permission:push.admin_manage', 'admin.recent_verification']);
            Route::put('/admins/{adminUser}/status', [AdminPushAdminController::class, 'status'])
                ->middleware(['admin.permission:push.admin_manage', 'admin.recent_verification']);
            Route::put('/admins/{adminUser}/password', [AdminPushAdminController::class, 'password'])
                ->middleware(['admin.permission:push.admin_manage', 'admin.recent_verification', 'throttle:10,1']);
            Route::post('/teams', [AdminPushController::class, 'storeTeam'])->middleware('admin.permission:push.team_manage');
            Route::put('/teams/{team}', [AdminPushController::class, 'updateTeam'])->middleware('admin.permission:push.team_manage');
            Route::get('/members', [AdminPushController::class, 'members'])->middleware('admin.permission:push.view');
            Route::put('/members/{member}', [AdminPushController::class, 'updateMember'])->middleware('admin.permission:push.member_manage');
            Route::get('/levels', [AdminPushController::class, 'levels'])->middleware('admin.permission:push.view');
            Route::post('/levels', [AdminPushController::class, 'storeLevel'])->middleware('admin.permission:push.rule_manage');
            Route::put('/levels/{level:code}', [AdminPushController::class, 'updateLevel'])->middleware('admin.permission:push.rule_manage');
            Route::get('/tasks', [AdminPushController::class, 'tasks'])->middleware('admin.permission:push.view');
            Route::post('/tasks', [AdminPushController::class, 'storeTask'])->middleware('admin.permission:push.task_manage');
            Route::put('/tasks/{task}', [AdminPushController::class, 'updateTask'])->middleware('admin.permission:push.task_manage');
            Route::get('/applications', [AdminPushController::class, 'applications'])->middleware('admin.permission:push.view');
            Route::post('/applications/{application}/review', [AdminPushController::class, 'reviewApplication'])->middleware('admin.permission:push.review');
            Route::get('/positions', [AdminPushController::class, 'positions'])->middleware('admin.permission:push.view');
            Route::get('/submissions', [AdminPushController::class, 'submissions'])->middleware('admin.permission:push.view');
            Route::post('/submissions/{submission}/review', [AdminPushController::class, 'reviewSubmission'])->middleware('admin.permission:push.review');
            Route::get('/settlements', [AdminPushController::class, 'settlements'])->middleware('admin.permission:push.view');
            Route::post('/settlements', [AdminPushController::class, 'storeSettlement'])->middleware('admin.permission:push.settle');
            Route::get('/settlements/{settlement}', [AdminPushController::class, 'settlement'])->middleware('admin.permission:push.view');
            Route::post('/settlements/{settlement}/confirm', [AdminPushController::class, 'confirmSettlement'])->middleware('admin.permission:push.settle');
            Route::post('/settlements/{settlement}/pay', [AdminPushController::class, 'paySettlement'])->middleware(['admin.permission:push.settle', 'admin.recent_verification']);
        });
        // XP 机器人：密钥仅由后端持有，消息以本地记录和 cmd_id 状态为准
        Route::prefix('robot')->group(function () {
            Route::get('/settings', [AdminRobotController::class, 'settings'])->middleware('admin.permission:robot.view');
            Route::put('/settings', [AdminRobotController::class, 'updateSettings'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::post('/settings/test', [AdminRobotController::class, 'testSettings'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification', 'throttle:10,1']);
            Route::get('/devices', [AdminRobotController::class, 'devices'])->middleware('admin.permission:robot.view');
            Route::get('/accounts', [AdminRobotController::class, 'accounts'])->middleware('admin.permission:robot.view');
            Route::get('/groups', [AdminRobotController::class, 'groups'])->middleware('admin.permission:robot.view');
            Route::get('/forwards', [AdminRobotForwardController::class, 'index'])->middleware('admin.permission:robot.view');
            Route::post('/forwards', [AdminRobotForwardController::class, 'store'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::post('/forwards/{forward}/duplicate', [AdminRobotForwardController::class, 'duplicate'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::get('/forwards/filter-options', [AdminRobotForwardController::class, 'filterOptions'])->middleware('admin.permission:robot.view');
            Route::get('/forwards/{forward}', [AdminRobotForwardController::class, 'show'])->middleware('admin.permission:robot.view');
            Route::put('/forwards/{forward}', [AdminRobotForwardController::class, 'update'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::delete('/forwards/{forward}', [AdminRobotForwardController::class, 'destroy'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::patch('/forwards/{forward}/status', [AdminRobotForwardController::class, 'status'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::post('/forwards/batch-status', [AdminRobotForwardController::class, 'batchStatus'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::post('/forwards/{forward}/test', [AdminRobotForwardController::class, 'test'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.permission:robot.message_send', 'admin.recent_verification', 'throttle:30,1']);
            Route::get('/assistants', [AdminRobotAssistantController::class, 'index'])->middleware('admin.permission:robot.view');
            Route::get('/post-bots', [AdminRobotPostBotController::class, 'index'])->middleware('admin.permission:robot.view');
            Route::post('/post-bots', [AdminRobotPostBotController::class, 'store'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::post('/post-bots/{bot}/duplicate', [AdminRobotPostBotController::class, 'duplicate'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::get('/post-bots/{bot}', [AdminRobotPostBotController::class, 'show'])->middleware('admin.permission:robot.view');
            Route::put('/post-bots/{bot}', [AdminRobotPostBotController::class, 'update'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::delete('/post-bots/{bot}', [AdminRobotPostBotController::class, 'destroy'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::patch('/post-bots/{bot}/status', [AdminRobotPostBotController::class, 'status'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::post('/post-bots/{bot}/publish', [AdminRobotPostBotController::class, 'publishNow'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification', 'throttle:10,1']);
            Route::get('/post-bots/{bot}/logs', [AdminRobotPostBotController::class, 'logs'])->middleware('admin.permission:robot.view');
            Route::get('/post-bots/{bot}/templates', [AdminRobotPostBotController::class, 'templates'])->middleware('admin.permission:robot.view');
            Route::post('/post-bots/{bot}/templates/ai-generate', [AdminRobotPostBotController::class, 'generateTemplates'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification', 'throttle:10,1']);
            Route::post('/post-bots/{bot}/templates/bulk', [AdminRobotPostBotController::class, 'storeTemplatesBulk'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::post('/post-bots/{bot}/templates', [AdminRobotPostBotController::class, 'storeTemplate'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::put('/post-bots/{bot}/templates/{template}', [AdminRobotPostBotController::class, 'updateTemplate'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::delete('/post-bots/{bot}/templates/{template}', [AdminRobotPostBotController::class, 'destroyTemplate'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::get('/order-bots', [AdminRobotOrderBotController::class, 'index'])->middleware('admin.permission:robot.view');
            Route::post('/order-bots', [AdminRobotOrderBotController::class, 'store'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::post('/order-bots/test-connection', [AdminRobotOrderBotController::class, 'testConnection'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification', 'throttle:20,1']);
            Route::post('/order-bots/external-options', [AdminRobotOrderBotController::class, 'scopeOptions'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification', 'throttle:30,1']);
            Route::get('/order-bots/{orderBot}', [AdminRobotOrderBotController::class, 'show'])->middleware('admin.permission:robot.view');
            Route::get('/order-bots/{orderBot}/messages', [AdminRobotOrderBotController::class, 'messages'])->middleware('admin.permission:robot.view');
            Route::post('/order-bots/{orderBot}/duplicate', [AdminRobotOrderBotController::class, 'duplicate'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::put('/order-bots/{orderBot}', [AdminRobotOrderBotController::class, 'update'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::delete('/order-bots/{orderBot}', [AdminRobotOrderBotController::class, 'destroy'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::patch('/order-bots/{orderBot}/status', [AdminRobotOrderBotController::class, 'status'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::post('/order-bots/{orderBot}/test', [AdminRobotOrderBotController::class, 'test'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.permission:robot.message_send', 'admin.recent_verification', 'throttle:30,1']);
            // 微信机器人配置预设：保存设备、账号与私信默认内容
            Route::get('/bot/configs', [AdminRobotBotConfigController::class, 'index'])->middleware('admin.permission:robot.view');
            Route::post('/bot/configs', [AdminRobotBotConfigController::class, 'store'])->middleware('admin.permission:robot.settings_manage');
            Route::put('/bot/configs/{botConfig}', [AdminRobotBotConfigController::class, 'update'])->middleware('admin.permission:robot.settings_manage');
            Route::delete('/bot/configs/{botConfig}', [AdminRobotBotConfigController::class, 'destroy'])->middleware('admin.permission:robot.settings_manage');
            // 微信机器人：好友管理、好友自动接待、群发助手与关键词回复
            Route::get('/bot/friends', [AdminRobotBotController::class, 'friends'])->middleware('admin.permission:robot.view');
            Route::get('/bot/friend-requests', [AdminRobotBotController::class, 'friendRequests'])->middleware('admin.permission:robot.view');
            Route::post('/bot/friend-requests/accept', [AdminRobotBotController::class, 'acceptFriend'])
                ->middleware(['admin.permission:robot.message_send', 'throttle:20,1']);
            Route::get('/bot/funnels/runs', [AdminRobotBotController::class, 'funnelRuns'])->middleware('admin.permission:robot.view');
            Route::get('/bot/funnels', [AdminRobotBotController::class, 'funnels'])->middleware('admin.permission:robot.view');
            Route::post('/bot/funnels', [AdminRobotBotController::class, 'storeFunnel'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::put('/bot/funnels', [AdminRobotBotController::class, 'updateFunnel'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::delete('/bot/funnels', [AdminRobotBotController::class, 'destroyFunnel'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::post('/bot/broadcast', [AdminRobotBotController::class, 'broadcast'])
                ->middleware(['admin.permission:robot.message_send', 'throttle:20,1']);
            Route::get('/bot/webhook', [AdminRobotBotController::class, 'webhook'])
                ->middleware('admin.permission:robot.settings_manage');
            Route::post('/bot/webhook/regenerate', [AdminRobotBotController::class, 'regenerateWebhook'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::get('/bot/reply-rules', [AdminRobotBotController::class, 'replyRules'])->middleware('admin.permission:robot.view');
            Route::post('/bot/reply-rules', [AdminRobotBotController::class, 'storeReplyRule'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::put('/bot/reply-rules/{replyRule}', [AdminRobotBotController::class, 'updateReplyRule'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::delete('/bot/reply-rules/{replyRule}', [AdminRobotBotController::class, 'destroyReplyRule'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::patch('/bot/reply-rules/{replyRule}/status', [AdminRobotBotController::class, 'replyRuleStatus'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::get('/bot/reply-logs', [AdminRobotBotController::class, 'replyLogs'])->middleware('admin.permission:robot.view');

            // 朋友圈转发：自动配置、手动发圈、已发列表与转发记录
            Route::get('/moments/filter-options', [AdminRobotMomentController::class, 'filterOptions'])->middleware('admin.permission:robot.view');
            Route::get('/moments/configs', [AdminRobotMomentController::class, 'index'])->middleware('admin.permission:robot.view');
            Route::post('/moments/configs', [AdminRobotMomentController::class, 'store'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::post('/moments/configs/{moment}/duplicate', [AdminRobotMomentController::class, 'duplicate'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::get('/moments/configs/{moment}', [AdminRobotMomentController::class, 'show'])->middleware('admin.permission:robot.view');
            Route::put('/moments/configs/{moment}', [AdminRobotMomentController::class, 'update'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::delete('/moments/configs/{moment}', [AdminRobotMomentController::class, 'destroy'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::patch('/moments/configs/{moment}/status', [AdminRobotMomentController::class, 'status'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::post('/moments/configs/{moment}/test', [AdminRobotMomentController::class, 'test'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.permission:robot.message_send', 'admin.recent_verification', 'throttle:30,1']);
            Route::post('/moments/preview', [AdminRobotMomentController::class, 'preview'])->middleware('admin.permission:robot.view');
            Route::post('/moments/send', [AdminRobotMomentController::class, 'send'])
                ->middleware(['admin.permission:robot.message_send', 'throttle:20,1']);
            Route::get('/moments/sent', [AdminRobotMomentController::class, 'sent'])->middleware('admin.permission:robot.view');
            Route::delete('/moments/sent', [AdminRobotMomentController::class, 'destroySent'])
                ->middleware(['admin.permission:robot.message_send', 'throttle:20,1']);
            Route::get('/moments/logs', [AdminRobotMomentController::class, 'logs'])->middleware('admin.permission:robot.view');

            Route::post('/assistants', [AdminRobotAssistantController::class, 'store'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::get('/assistants/{assistant}', [AdminRobotAssistantController::class, 'show'])->middleware('admin.permission:robot.view');
            Route::put('/assistants/{assistant}', [AdminRobotAssistantController::class, 'update'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::delete('/assistants/{assistant}', [AdminRobotAssistantController::class, 'destroy'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::patch('/assistants/{assistant}/status', [AdminRobotAssistantController::class, 'status'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::post('/assistants/{assistant}/bindings', [AdminRobotAssistantController::class, 'bind'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::delete('/assistants/{assistant}/bindings/{bindingId}', [AdminRobotAssistantController::class, 'unbind'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::get('/assistants/{assistant}/webhook', [AdminRobotAssistantController::class, 'webhook'])->middleware('admin.permission:robot.view');
            Route::post('/assistants/{assistant}/webhook/test', [AdminRobotAssistantController::class, 'testWebhook'])
                ->middleware(['admin.permission:robot.settings_manage', 'admin.recent_verification']);
            Route::get('/messages', [AdminRobotController::class, 'messages'])->middleware('admin.permission:robot.view');
            Route::post('/messages/group-text', [AdminRobotController::class, 'sendGroupText'])
                ->middleware(['admin.permission:robot.message_send', 'throttle:30,1']);
            Route::post('/messages', [AdminRobotController::class, 'sendMessage'])
                ->middleware(['admin.permission:robot.message_send', 'throttle:30,1']);
            Route::post('/message-batches', [AdminRobotController::class, 'sendMessageBatch'])
                ->middleware(['admin.permission:robot.message_send', 'throttle:30,1']);
            Route::post('/message-batches/{batchId}/cancel', [AdminRobotController::class, 'cancelMessageBatch'])
                ->middleware(['admin.permission:robot.message_send', 'throttle:30,1']);
            Route::post('/messages/{message:public_id}/cancel', [AdminRobotController::class, 'cancelMessage'])
                ->middleware(['admin.permission:robot.message_send', 'throttle:30,1']);
            Route::post('/messages/{message:public_id}/refresh', [AdminRobotController::class, 'refreshMessage'])
                ->middleware(['admin.permission:robot.view', 'throttle:30,1']);
        });
        // 校区代理小程序绑定管理：绑定/解绑/查看所有代理帖（仅平台管理员）
        Route::prefix('campus-agent-bindings')->group(function () {
            Route::get('/', [AdminCampusAgentBindingController::class, 'index'])
                ->middleware('admin.permission:rbac.manage');
            Route::post('/', [AdminCampusAgentBindingController::class, 'store'])
                ->middleware(['admin.permission:rbac.manage', 'admin.recent_verification']);
            Route::delete('/{publicId}', [AdminCampusAgentBindingController::class, 'destroy'])
                ->middleware(['admin.permission:rbac.manage', 'admin.recent_verification']);
            Route::get('/posts', [AdminCampusAgentBindingController::class, 'posts'])
                ->middleware('admin.permission:rbac.manage');
            Route::patch('/posts/{publicId}/status', [AdminCampusAgentBindingController::class, 'togglePost'])
                ->middleware(['admin.permission:rbac.manage', 'admin.recent_verification']);
        });
        // 校区功能模块矩阵：学校代理可读（只读）；写入仅持 campus.module_manage 的平台超管 + 近期二次验证
        Route::get('/campuses/{campus}/modules', [AdminCampusModuleController::class, 'show']);
        Route::put('/campuses/{campus}/modules/{code}', [AdminCampusModuleController::class, 'update'])
            ->middleware(['admin.permission:campus.module_manage', 'admin.recent_verification']);
        Route::post('/campuses/{campus}/module-packages/{package}', [AdminCampusModuleController::class, 'applyPackage'])
            ->middleware(['admin.permission:campus.module_manage', 'admin.recent_verification']);
        Route::get('/user-center/overview', [AdminUserCenterController::class, 'overview'])->middleware('admin.permission:user.view_masked|user.view_sensitive');
        Route::get('/user-center/users', [AdminUserCenterController::class, 'users'])->middleware('admin.permission:user.view_masked|user.view_sensitive');
        Route::get('/user-center/directory', [AdminUserCenterController::class, 'directory'])
            ->middleware('admin.permission:user.view_masked|user.view_sensitive')->name('admin.next.directory');
        Route::put('/user-center/users/{user:public_id}/task-publishing-permission', [AdminUserCenterController::class, 'updateTaskPublishingPermission'])
            ->middleware(['admin.permission:rbac.manage', 'admin.recent_verification']);
        // 校区隔离：用户换校历史与管理员强制改校（不受 30 天冷却限制，必填原因并写审计）
        Route::get('/user-center/campus-options', [AdminUserCenterController::class, 'campusOptions'])
            ->middleware('admin.permission:user.view_masked|user.view_sensitive');
        Route::get('/user-center/users/{user:public_id}/campus-history', [AdminUserCenterController::class, 'campusHistory'])
            ->middleware('admin.permission:user.view_masked|user.view_sensitive');
        Route::put('/user-center/users/{user:public_id}/campus', [AdminUserCenterController::class, 'forceCampus'])
            ->middleware(['admin.permission:identity.review|rbac.manage', 'admin.recent_verification']);
        Route::get('/user-center/referrals', [AdminUserCenterController::class, 'referrals'])->middleware('admin.permission:user.view_masked|user.view_sensitive');
        Route::get('/user-center/referral-teams', [AdminUserCenterController::class, 'referralTeams'])->middleware('admin.permission:user.view_masked|user.view_sensitive');
        Route::get('/user-center/referral-teams/{leader:public_id}', [AdminUserCenterController::class, 'referralTeam'])->middleware('admin.permission:user.view_masked|user.view_sensitive');
        Route::get('/user-center/verifications', [AdminUserCenterController::class, 'verifications'])->middleware('admin.permission:user.view_masked|user.view_sensitive');
        Route::get('/audit-logs', [AdminAuditLogController::class, 'index'])->middleware('admin.permission:audit.view|audit.view_own');
        Route::post('/mfa/totp/enroll', [AdminMfaController::class, 'enroll'])->middleware('admin.recent_verification');
        Route::post('/mfa/totp/confirm', [AdminMfaController::class, 'confirm'])->middleware('admin.recent_verification');
        Route::get('/admin-users', [AdminUserManagementController::class, 'index'])->middleware('admin.permission:rbac.manage');
        Route::post('/admin-users', [AdminUserManagementController::class, 'store'])->middleware(['admin.permission:rbac.manage', 'admin.recent_verification']);
        Route::put('/admin-users/{adminUser}/roles', [AdminUserManagementController::class, 'roles'])->middleware(['admin.permission:rbac.manage', 'admin.recent_verification']);
        Route::put('/admin-users/{adminUser}/status', [AdminUserManagementController::class, 'status'])->middleware(['admin.permission:rbac.manage', 'admin.recent_verification']);
        Route::post('/admin-users/{adminUser}/revoke-sessions', [AdminUserManagementController::class, 'revokeSessions'])->middleware(['admin.permission:rbac.manage', 'admin.recent_verification']);
        Route::post('/admin-users/{adminUser}/reset-mfa', [AdminUserManagementController::class, 'resetMfa'])->middleware(['admin.permission:rbac.manage', 'admin.recent_verification']);
        Route::put('/admin-users/{adminUser}/password', [AdminUserManagementController::class, 'resetPassword'])->middleware(['admin.permission:rbac.manage', 'throttle:10,1']);
        Route::get('/roles', [AdminRoleController::class, 'index'])->middleware('admin.permission:rbac.manage');
        Route::get('/permissions', [AdminRoleController::class, 'permissions'])->middleware('admin.permission:rbac.manage');
        Route::post('/roles', [AdminRoleController::class, 'store'])->middleware(['admin.permission:rbac.manage', 'admin.recent_verification']);
        Route::put('/roles/{role:code}', [AdminRoleController::class, 'update'])->middleware(['admin.permission:rbac.manage', 'admin.recent_verification']);
        Route::get('/identity-conflicts', [IdentityConflictController::class, 'index'])
            ->middleware('admin.permission:identity.resolve');
        Route::post('/identity-conflicts/{identityConflict}/resolve', [IdentityConflictController::class, 'resolve'])
            ->middleware('admin.permission:identity.resolve');
        Route::get('/legal-documents', [AdminLegalDocumentController::class, 'index'])
            ->middleware('admin.permission:legal.manage');
        Route::post('/legal-documents', [AdminLegalDocumentController::class, 'store'])
            ->middleware('admin.permission:legal.manage');
        Route::put('/legal-documents/{legalDocument}', [AdminLegalDocumentController::class, 'update'])
            ->middleware('admin.permission:legal.manage');
        Route::post('/legal-documents/{legalDocument}/publish', [AdminLegalDocumentController::class, 'publish'])
            ->middleware(['admin.permission:legal.manage', 'admin.recent_verification']);
        Route::get('/privacy-requests', [AdminPrivacyRequestController::class, 'index'])
            ->middleware('admin.permission:privacy.manage');
        Route::post('/privacy-requests/{privacyRequest}/resolve', [AdminPrivacyRequestController::class, 'resolve'])
            ->middleware(['admin.permission:privacy.manage', 'admin.recent_verification']);
        Route::get('/settings', [AdminSystemSettingController::class, 'index'])
            ->middleware('admin.permission:settings.manage');
        // 页面装修中心：草稿、发布、回滚沿用系统设置版本体系，写操作要求近期核验
        Route::get('/page-decoration', [AdminPageDecorationController::class, 'index'])
            ->middleware('admin.permission:settings.manage');
        Route::put('/page-decoration/draft', [AdminPageDecorationController::class, 'saveDraft'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::post('/page-decoration/publish', [AdminPageDecorationController::class, 'publish'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::get('/page-decoration/versions', [AdminPageDecorationController::class, 'versions'])
            ->middleware('admin.permission:settings.manage');
        Route::post('/page-decoration/rollback', [AdminPageDecorationController::class, 'rollback'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        // 装修中心：页面方案（同一页面多套方案，启用公众号渠道后镜像到页面装修）
        Route::get('/decoration/campuses', [AdminPageSchemeController::class, 'campuses'])
            ->middleware('admin.permission:settings.manage|campus.decoration_manage');
        Route::get('/decoration/schemes', [AdminPageSchemeController::class, 'index'])
            ->middleware('admin.permission:settings.manage|campus.decoration_manage');
        Route::get('/decoration/templates', [AdminPageSchemeController::class, 'templates'])
            ->middleware('admin.permission:settings.manage|campus.decoration_manage');
        Route::put('/decoration/templates/{template}', [AdminPageSchemeController::class, 'updateTemplate'])
            ->where('template', '[A-Za-z0-9_-]+')
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::post('/decoration/templates/{template}/apply', [AdminPageSchemeController::class, 'applyTemplate'])
            ->where('template', '[A-Za-z0-9_-]+')
            ->middleware(['admin.permission:settings.manage|campus.decoration_manage', 'admin.recent_verification']);
        Route::post('/decoration/schemes', [AdminPageSchemeController::class, 'store'])
            ->middleware(['admin.permission:settings.manage|campus.decoration_manage', 'admin.recent_verification']);
        Route::put('/decoration/schemes/{scheme}', [AdminPageSchemeController::class, 'update'])
            ->where('scheme', '[A-Za-z0-9_-]+')
            ->middleware(['admin.permission:settings.manage|campus.decoration_manage', 'admin.recent_verification']);
        Route::post('/decoration/schemes/{scheme}/duplicate', [AdminPageSchemeController::class, 'duplicate'])
            ->where('scheme', '[A-Za-z0-9_-]+')
            ->middleware(['admin.permission:settings.manage|campus.decoration_manage', 'admin.recent_verification']);
        Route::put('/decoration/schemes/{scheme}/channel', [AdminPageSchemeController::class, 'channel'])
            ->where('scheme', '[A-Za-z0-9_-]+')
            ->middleware(['admin.permission:settings.manage|campus.decoration_manage', 'admin.recent_verification']);
        Route::delete('/decoration/schemes/{scheme}', [AdminPageSchemeController::class, 'destroy'])
            ->where('scheme', '[A-Za-z0-9_-]+')
            ->middleware(['admin.permission:settings.manage|campus.decoration_manage', 'admin.recent_verification']);
        // 装修中心：小票打印模板（设计、启停、场景绑定与预览）
        Route::get('/decoration/receipt-templates', [AdminReceiptTemplateController::class, 'index'])
            ->middleware('admin.permission:settings.manage');
        Route::get('/decoration/receipt-templates/sync-stores', [AdminReceiptTemplateController::class, 'syncStores'])
            ->middleware('admin.permission:settings.manage');
        Route::get('/decoration/receipt-templates/sync-dealers', [AdminReceiptTemplateController::class, 'syncDealers'])
            ->middleware('admin.permission:settings.manage');
        Route::post('/decoration/receipt-templates/preview', [AdminReceiptTemplateController::class, 'preview'])
            ->middleware('admin.permission:settings.manage');
        Route::post('/decoration/receipt-templates', [AdminReceiptTemplateController::class, 'store'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::put('/decoration/receipt-templates/bindings', [AdminReceiptTemplateController::class, 'updateBindings'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::put('/decoration/receipt-templates/{receiptTemplate}', [AdminReceiptTemplateController::class, 'update'])
            ->where('receiptTemplate', '[A-Za-z0-9_-]+')
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::post('/decoration/receipt-templates/{receiptTemplate}/duplicate', [AdminReceiptTemplateController::class, 'duplicate'])
            ->where('receiptTemplate', '[A-Za-z0-9_-]+')
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::post('/decoration/receipt-templates/{receiptTemplate}/toggle', [AdminReceiptTemplateController::class, 'toggle'])
            ->where('receiptTemplate', '[A-Za-z0-9_-]+')
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::delete('/decoration/receipt-templates/{receiptTemplate}', [AdminReceiptTemplateController::class, 'destroy'])
            ->where('receiptTemplate', '[A-Za-z0-9_-]+')
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        // 海报模板：平台维护全量，学校/区域代理维护自己归属范围内的模板。
        Route::get('/poster-templates', [AdminPosterTemplateController::class, 'index'])
            ->middleware('admin.permission:settings.manage|poster.manage');
        Route::get('/poster-templates/scope-options', [AdminPosterTemplateController::class, 'scopeOptions'])
            ->middleware('admin.permission:settings.manage|poster.manage');
        Route::post('/poster-templates', [AdminPosterTemplateController::class, 'store'])
            ->middleware('admin.permission:settings.manage|poster.manage');
        Route::get('/poster-templates/{posterTemplate:public_id}', [AdminPosterTemplateController::class, 'show'])
            ->middleware('admin.permission:settings.manage|poster.manage');
        Route::put('/poster-templates/{posterTemplate:public_id}', [AdminPosterTemplateController::class, 'update'])
            ->middleware('admin.permission:settings.manage|poster.manage');
        Route::delete('/poster-templates/{posterTemplate:public_id}', [AdminPosterTemplateController::class, 'destroy'])
            ->middleware('admin.permission:settings.manage|poster.manage');
        // 校历维护（学期事件、假期、考试与校园活动）
        Route::get('/campus-calendar', [AdminCampusCalendarController::class, 'index'])
            ->middleware('admin.permission:settings.manage');
        Route::post('/campus-calendar', [AdminCampusCalendarController::class, 'store'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::put('/campus-calendar/{event}', [AdminCampusCalendarController::class, 'update'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::delete('/campus-calendar/{event}', [AdminCampusCalendarController::class, 'destroy'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        // 校园拼车管理
        Route::get('/carpool/trips', [AdminCarpoolController::class, 'index'])
            ->middleware('admin.permission:operations.manage');
        Route::post('/carpool/trips/{trip}/close', [AdminCarpoolController::class, 'close'])
            ->middleware(['admin.permission:operations.manage', 'admin.recent_verification']);
        // 校园圈子管理
        Route::get('/circles', [AdminCircleController::class, 'index'])
            ->middleware('admin.permission:community.review');
        Route::post('/circles', [AdminCircleController::class, 'store'])
            ->middleware(['admin.permission:community.review', 'admin.recent_verification']);
        Route::put('/circles/{circle}', [AdminCircleController::class, 'update'])
            ->middleware(['admin.permission:community.review', 'admin.recent_verification']);
        Route::delete('/circles/{circle}', [AdminCircleController::class, 'destroy'])
            ->middleware(['admin.permission:community.review', 'admin.recent_verification']);
        Route::get('/circles/{circle}/members', [AdminCircleController::class, 'members'])
            ->middleware('admin.permission:community.review');
        Route::get('/circles/{circle}/announcement-reads', [AdminCircleController::class, 'announcementReads'])
            ->middleware('admin.permission:community.review');
        Route::post('/circles/{circle}/announcements/remind', [AdminCircleController::class, 'remindAnnouncement'])
            ->middleware(['admin.permission:community.review', 'admin.recent_verification']);
        Route::delete('/circles/{circle}/members/{user}', [AdminCircleController::class, 'removeMember'])
            ->middleware(['admin.permission:community.review', 'throttle:30,1']);
        Route::get('/circles/{circle}/checkins', [AdminCircleCheckinController::class, 'index'])
            ->middleware('admin.permission:community.review');
        Route::get('/circles/{circle}/workbench', [AdminCircleController::class, 'workbench'])
            ->middleware('admin.permission:community.review');
        // 圈子 DIY 装修：圈首页 + 4 个一级页面
        Route::get('/circles/{circle}/decoration', [AdminCircleDecorationController::class, 'show'])
            ->middleware('admin.permission:community.review');
        Route::put('/circles/{circle}/decoration', [AdminCircleDecorationController::class, 'update'])
            ->middleware(['admin.permission:community.review', 'throttle:30,1']);
        Route::delete('/circles/{circle}/decoration', [AdminCircleDecorationController::class, 'destroy'])
            ->middleware(['admin.permission:community.review', 'throttle:10,1']);
        Route::put('/circles/{circle}/members/{user}/role', [AdminCircleController::class, 'updateMemberRole'])
            ->middleware(['admin.permission:community.review', 'admin.recent_verification']);
        Route::put('/circles/{circle}/members/{user}/mute', [AdminCircleController::class, 'muteMember'])
            ->middleware(['admin.permission:community.review', 'admin.recent_verification']);
        Route::put('/circles/{circle}/posts/{post}/highlight', [AdminCircleController::class, 'highlightPost'])
            ->middleware(['admin.permission:community.review', 'admin.recent_verification']);
        Route::get('/circle-moderation-logs', [AdminCircleModerationLogController::class, 'index'])
            ->middleware('admin.permission:community.review');
        // 校园骑手认证审核
        Route::get('/rider-applications', [AdminRiderApplicationController::class, 'index'])
            ->middleware('admin.permission:express_pickup.manage');
        Route::get('/rider-applications/{riderApplication}/files/{side}', [AdminRiderApplicationController::class, 'media'])
            ->where('side', 'front|back|student')
            ->middleware('admin.permission:express_pickup.manage');
        Route::post('/rider-applications/{riderApplication}/review', [AdminRiderApplicationController::class, 'review'])
            ->middleware(['admin.permission:express_pickup.manage', 'admin.recent_verification']);
        Route::get('/sms/settings', [AdminSmsProviderController::class, 'show'])
            ->middleware('admin.permission:settings.manage');
        Route::put('/sms/settings', [AdminSmsProviderController::class, 'update'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::post('/sms/settings/test', [AdminSmsProviderController::class, 'test'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification', 'throttle:30,1']);
        Route::post('/settings/secrets/reveal', AdminSecretRevealController::class)
            ->middleware(['admin.permission:settings.manage', 'throttle:20,1']);
        Route::get('/wechat/settings', [AdminWechatProviderController::class, 'show'])
            ->middleware('admin.permission:settings.manage');
        Route::put('/wechat/settings/{provider}', [AdminWechatProviderController::class, 'update'])
            ->whereIn('provider', ['mini', 'official_account'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::post('/wechat/settings/{provider}/test', [AdminWechatProviderController::class, 'test'])
            ->whereIn('provider', ['mini', 'official_account'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification', 'throttle:10,1']);
        Route::post('/wechat/verification-files', [AdminWechatProviderController::class, 'uploadVerificationFile'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification', 'throttle:10,1']);
        Route::delete('/wechat/verification-files/{filename}', [AdminWechatProviderController::class, 'deleteVerificationFile'])
            ->where('filename', 'MP_verify_[A-Za-z0-9_-]{6,64}\.txt')
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::get('/wechat/official-account/menu', [AdminWechatProviderController::class, 'menu'])
            ->middleware('admin.permission:settings.manage');
        Route::post('/wechat/official-account/menu', [AdminWechatProviderController::class, 'publishMenu'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification', 'throttle:10,1']);
        Route::get('/wechat-payment/settings', [AdminWechatPaymentSettingsController::class, 'show'])
            ->middleware('admin.permission:settings.manage');
        Route::put('/wechat-payment/settings', [AdminWechatPaymentSettingsController::class, 'update'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::post('/wechat-payment/credentials', [AdminWechatPaymentSettingsController::class, 'credentials'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification', 'throttle:10,1']);
        Route::post('/wechat-payment/settings/test', [AdminWechatPaymentSettingsController::class, 'test'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification', 'throttle:10,1']);
        Route::get('/payment-center/scenes', [AdminPaymentCenterController::class, 'scenes'])
            ->middleware('admin.permission:settings.manage');
        Route::put('/payment-center/scenes/{scene}', [AdminPaymentCenterController::class, 'updateScene'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::get('/payment-center/cashier', [AdminPaymentCenterController::class, 'cashier'])
            ->middleware('admin.permission:settings.manage');
        Route::put('/payment-center/cashier', [AdminPaymentCenterController::class, 'updateCashier'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::get('/saobei/settings', [AdminSaobeiSettingsController::class, 'show'])
            ->middleware('admin.permission:settings.manage');
        Route::put('/saobei/settings', [AdminSaobeiSettingsController::class, 'update'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::post('/saobei/settings/test', [AdminSaobeiSettingsController::class, 'test'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification', 'throttle:10,1']);
        Route::get('/yunlaba/settings', [AdminYunlabaSettingsController::class, 'show'])
            ->middleware('admin.permission:settings.manage');
        Route::get('/ai/vision/settings', [AdminAiVisionSettingsController::class, 'show'])
            ->middleware('admin.permission:settings.manage');
        Route::get('/netdisk/alipan', [AdminNetdiskAccountController::class, 'show'])
            ->middleware('admin.permission:settings.manage');
        Route::get('/netdisk/alipan/authorize-url', [AdminNetdiskAccountController::class, 'authorizeUrl'])
            ->middleware(['admin.permission:settings.manage', 'throttle:20,1']);
        Route::post('/netdisk/alipan/exchange', [AdminNetdiskAccountController::class, 'exchange'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification', 'throttle:10,1']);
        Route::post('/netdisk/alipan/connect', [AdminNetdiskAccountController::class, 'connect'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification', 'throttle:10,1']);
        Route::post('/netdisk/alipan/disconnect', [AdminNetdiskAccountController::class, 'disconnect'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::put('/ai/vision/settings', [AdminAiVisionSettingsController::class, 'update'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::post('/ai/vision/settings/test', [AdminAiVisionSettingsController::class, 'test'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification', 'throttle:10,1']);
        Route::put('/yunlaba/settings', [AdminYunlabaSettingsController::class, 'update'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::get('/yunlaba/delivery-channels', [AdminYunlabaSettingsController::class, 'channels'])
            ->middleware('admin.permission:settings.manage');
        Route::put('/yunlaba/delivery-channels', [AdminYunlabaSettingsController::class, 'updateChannels'])
            ->middleware('admin.permission:settings.manage');
        Route::prefix('cps')->group(function () {
            Route::get('/overview', [AdminCpsController::class, 'overview'])->middleware('admin.permission:cps.view');
            Route::get('/settings', [AdminCpsController::class, 'settings'])->middleware('admin.permission:cps.view');
            Route::put('/settings', [AdminCpsController::class, 'updateSettings'])->middleware('admin.permission:cps.manage');
            Route::post('/settings/test', [AdminCpsController::class, 'testSettings'])->middleware(['admin.permission:cps.manage', 'throttle:10,1']);
            Route::get('/businesses', [AdminCpsController::class, 'businesses'])->middleware('admin.permission:cps.view');
            Route::post('/businesses/sync', [AdminCpsController::class, 'syncBusinesses'])->middleware(['admin.permission:cps.manage', 'throttle:10,1']);
            Route::get('/promotions', [AdminCpsController::class, 'promotions'])->middleware('admin.permission:cps.view');
            Route::post('/promotions', [AdminCpsController::class, 'storePromotion'])->middleware('admin.permission:cps.manage');
            Route::put('/promotions/{promotion}', [AdminCpsController::class, 'updatePromotion'])->middleware('admin.permission:cps.manage');
            Route::delete('/promotions/{promotion}', [AdminCpsController::class, 'destroyPromotion'])->middleware('admin.permission:cps.manage');
            Route::get('/links', [AdminCpsController::class, 'links'])->middleware('admin.permission:cps.view');
            Route::post('/links', [AdminCpsController::class, 'storeLink'])->middleware(['admin.permission:cps.manage', 'throttle:30,1']);
            Route::get('/orders', [AdminCpsController::class, 'orders'])->middleware('admin.permission:cps.view');
            Route::post('/orders/sync', [AdminCpsController::class, 'syncOrders'])->middleware(['admin.permission:cps.manage', 'throttle:10,1']);
            Route::get('/settlements', [AdminCpsController::class, 'settlements'])->middleware('admin.permission:cps.view');
            Route::post('/settlements/sync', [AdminCpsController::class, 'syncSettlements'])->middleware(['admin.permission:cps.settle', 'throttle:10,1']);
            Route::get('/callbacks', [AdminCpsController::class, 'callbacks'])->middleware('admin.permission:cps.manage');
            Route::get('/proxy/goods', [AdminCpsProxyController::class, 'goods'])->middleware('admin.permission:cps.view');
            Route::post('/proxy/goods', [AdminCpsProxyController::class, 'storeGoods'])->middleware('admin.permission:cps.manage');
            Route::put('/proxy/goods/{goods}', [AdminCpsProxyController::class, 'updateGoods'])->middleware('admin.permission:cps.manage');
            Route::delete('/proxy/goods/{goods}', [AdminCpsProxyController::class, 'destroyGoods'])->middleware('admin.permission:cps.manage');
            Route::get('/proxy/orders', [AdminCpsProxyController::class, 'orders'])->middleware('admin.permission:cps.view');
            Route::put('/proxy/orders/{order}', [AdminCpsProxyController::class, 'updateOrder'])->middleware('admin.permission:cps.manage');
        });

        Route::get('/yunlaba/mappings', [AdminYunlabaDeliveryController::class, 'mappings'])
            ->middleware('admin.permission:yunlaba.view');
        Route::get('/yunlaba/mappings/{mapping}', [AdminYunlabaDeliveryController::class, 'mapping'])
            ->middleware('admin.permission:yunlaba.view');
        Route::post('/yunlaba/mappings/campus-authorize', [AdminYunlabaDeliveryController::class, 'authorizeCampus'])
            ->middleware(['admin.permission:yunlaba.manage', 'admin.recent_verification', 'throttle:20,1']);
        Route::post('/yunlaba/mappings/{mapping}/revoke', [AdminYunlabaDeliveryController::class, 'revokeMapping'])
            ->middleware(['admin.permission:yunlaba.manage', 'admin.recent_verification', 'throttle:20,1']);
        Route::post('/yunlaba/mappings/{mapping}/external-shop-id', [AdminYunlabaDeliveryController::class, 'updateExternalShopId'])
            ->middleware(['admin.permission:yunlaba.manage', 'admin.recent_verification', 'throttle:20,1']);
        Route::get('/yunlaba/deliveries', [AdminYunlabaDeliveryController::class, 'index'])
            ->middleware('admin.permission:yunlaba.view');
        Route::get('/yunlaba/deliveries/{delivery}', [AdminYunlabaDeliveryController::class, 'show'])
            ->middleware('admin.permission:yunlaba.view');
        Route::post('/yunlaba/deliveries/batch-push', [AdminYunlabaDeliveryController::class, 'batchPush'])
            ->middleware(['admin.permission:yunlaba.manage', 'admin.recent_verification', 'throttle:20,1']);
        Route::post('/yunlaba/deliveries/{delivery}/push', [AdminYunlabaDeliveryController::class, 'push'])
            ->middleware(['admin.permission:yunlaba.manage', 'admin.recent_verification', 'throttle:20,1']);
        Route::post('/yunlaba/deliveries/{delivery}/recreate-push', [AdminYunlabaDeliveryController::class, 'recreate'])
            ->middleware(['admin.permission:yunlaba.manage', 'admin.recent_verification', 'throttle:10,1']);
        Route::post('/yunlaba/deliveries/{delivery}/cancel', [AdminYunlabaDeliveryController::class, 'cancel'])
            ->middleware(['admin.permission:yunlaba.manage', 'admin.recent_verification', 'throttle:20,1']);
        Route::post('/yunlaba/deliveries/{delivery}/urge', [AdminYunlabaDeliveryController::class, 'urge'])
            ->middleware(['admin.permission:yunlaba.manage', 'admin.recent_verification', 'throttle:20,1']);
        Route::post('/yunlaba/deliveries/{delivery}/complete', [AdminYunlabaDeliveryController::class, 'complete'])
            ->middleware(['admin.permission:yunlaba.manage', 'admin.recent_verification', 'throttle:20,1']);
        Route::post('/yunlaba/deliveries/{delivery}/replay-callback', [AdminYunlabaDeliveryController::class, 'replayCallback'])
            ->middleware(['admin.permission:yunlaba.manage', 'admin.recent_verification', 'throttle:20,1']);
        Route::post('/yunlaba/push-records/{record}/retry', [AdminYunlabaDeliveryController::class, 'retry'])
            ->middleware(['admin.permission:yunlaba.manage', 'admin.recent_verification', 'throttle:20,1']);
        Route::get('/saobei/accounts', [AdminSaobeiAccountController::class, 'index'])
            ->middleware('admin.permission:finance.manage');
        Route::post('/saobei/accounts', [AdminSaobeiAccountController::class, 'store'])
            ->middleware(['admin.permission:finance.manage', 'admin.recent_verification']);
        Route::put('/saobei/accounts/{account}', [AdminSaobeiAccountController::class, 'update'])
            ->middleware(['admin.permission:finance.manage', 'admin.recent_verification']);
        Route::get('/saobei/split-plans', [AdminSaobeiSplitController::class, 'index'])
            ->middleware('admin.permission:finance.manage');
        Route::get('/saobei/split-plans/ratios', [AdminSaobeiSplitController::class, 'ratios'])
            ->middleware('admin.permission:finance.manage');
        Route::put('/saobei/split-plans/ratios', [AdminSaobeiSplitController::class, 'updateRatios'])
            ->middleware(['admin.permission:finance.manage', 'admin.recent_verification']);
        Route::get('/saobei/split-plans/{plan}', [AdminSaobeiSplitController::class, 'show'])
            ->middleware('admin.permission:finance.manage');
        Route::post('/saobei/split-plans/{plan}/retry', [AdminSaobeiSplitController::class, 'retry'])
            ->middleware(['admin.permission:finance.manage', 'admin.recent_verification']);
        Route::post('/saobei/split-plans/{plan}/manual', [AdminSaobeiSplitController::class, 'manual'])
            ->middleware(['admin.permission:finance.manage', 'admin.recent_verification']);
        Route::get('/identity-verification/settings', [AdminIdentityVerificationSettingsController::class, 'show'])
            ->middleware('admin.permission:settings.manage');
        Route::put('/identity-verification/settings', [AdminIdentityVerificationSettingsController::class, 'update'])
            ->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::get('/identity-verifications', [AdminIdentityVerificationController::class, 'index'])
            ->middleware('admin.permission:identity.review');
        Route::post('/identity-verifications/{verification}/review', [AdminIdentityVerificationController::class, 'review'])
            ->middleware('admin.permission:identity.review');
        Route::get('/media/storage/providers', [AdminMediaController::class, 'providers'])->middleware('admin.permission:settings.manage');
        Route::put('/media/storage/providers/{mediaStorageProvider}', [AdminMediaController::class, 'configure'])->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::post('/media/storage/providers/{mediaStorageProvider}/test', [AdminMediaController::class, 'test'])->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::post('/media/storage/providers/{mediaStorageProvider}/activate', [AdminMediaController::class, 'activate'])->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::get('/media/storage/migrations', [AdminMediaController::class, 'migrations'])->middleware('admin.permission:settings.manage');
        Route::post('/media/storage/migrations', [AdminMediaController::class, 'migrate'])->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::post('/media/storage/migrations/{mediaStorageMigration}/retry', [AdminMediaController::class, 'retry'])->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::get('/media/storage/migrations/{mediaStorageMigration}/logs', [AdminMediaController::class, 'logs'])->middleware('admin.permission:settings.manage');
        Route::post('/media/assets/upload', [AdminMediaController::class, 'upload'])->middleware(['admin.permission:product.manage|task.manage|community.review|legal.manage|privacy.manage|settings.manage|campus.manage|robot.message_send|live_code.manage', 'throttle:60,1']);
        Route::post('/media/assets/import-url', [AdminMediaController::class, 'importUrl'])->middleware(['admin.permission:product.manage|task.manage|community.review|legal.manage|privacy.manage|settings.manage|campus.manage|robot.message_send|live_code.manage', 'throttle:30,1']);
        Route::get('/production-readiness', [AdminProductionReadinessController::class, 'show'])
            ->middleware('admin.permission:settings.manage');
        Route::get('/operations/dashboard', [AdminOperationsController::class, 'dashboard'])->middleware('admin.permission:operations.manage');
        Route::get('/operations/analytics', [AdminOperationsController::class, 'analytics'])->middleware('admin.permission:operations.manage');
        Route::get('/operations/campus-options', [AdminCampusController::class, 'options'])->middleware('admin.permission:operations.manage');
        Route::get('/operations/data-screen', [AdminDataScreenController::class, 'show'])->middleware('admin.permission:operations.manage');
        Route::get('/operations/resilience', [AdminOperationsController::class, 'resilience'])->middleware('admin.permission:operations.manage');
        Route::get('/operations/uat-runs', [AdminOperationsController::class, 'uatRuns'])->middleware('admin.permission:operations.manage');
        Route::get('/operations/release-control', [AdminOperationsController::class, 'releaseControl'])->middleware('admin.permission:deployment.manage');
        Route::post('/operations/feature-flags/open-h5', [AdminOperationsController::class, 'openH5'])->middleware(['admin.permission:deployment.manage', 'admin.recent_verification']);
        Route::put('/operations/feature-flags/{flag:code}', [AdminOperationsController::class, 'updateFeatureFlag'])->middleware(['admin.permission:deployment.manage', 'admin.recent_verification']);
        Route::post('/operations/releases/{release}/transition', [AdminOperationsController::class, 'transitionRelease'])->middleware(['admin.permission:deployment.manage', 'admin.recent_verification']);
        Route::get('/icon-configs', [IconConfigController::class, 'index'])->middleware('admin.permission:settings.manage');
        Route::post('/icon-configs', [IconConfigController::class, 'store'])->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::get('/icon-configs/{iconConfig}', [IconConfigController::class, 'show'])->middleware('admin.permission:settings.manage');
        Route::put('/icon-configs/{iconConfig}', [IconConfigController::class, 'update'])->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::delete('/icon-configs/{iconConfig}', [IconConfigController::class, 'destroy'])->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::get('/notification-rules', [AdminOperationsController::class, 'notificationRules'])->middleware('admin.permission:operations.manage');
        Route::put('/notification-rules/{sceneCode}', [AdminOperationsController::class, 'updateNotificationRule'])->middleware(['admin.permission:operations.manage', 'admin.recent_verification']);
        Route::get('/notification-templates', [AdminOperationsController::class, 'templates'])->middleware('admin.permission:operations.manage');
        Route::get('/notification-templates/{notificationTemplate}', [AdminOperationsController::class, 'template'])->middleware('admin.permission:operations.manage');
        Route::post('/notification-templates', [AdminOperationsController::class, 'saveTemplate'])->middleware('admin.permission:operations.manage');
        Route::get('/notification-campaigns', [AdminOperationsController::class, 'campaigns'])->middleware('admin.permission:operations.manage');
        Route::post('/notification-campaigns', [AdminOperationsController::class, 'createCampaign'])->middleware('admin.permission:operations.manage');
        Route::post('/notification-campaigns/{notificationCampaign}/cancel', [AdminOperationsController::class, 'cancelCampaign'])->middleware('admin.permission:operations.manage');
        Route::get('/notification-deliveries', [AdminOperationsController::class, 'deliveries'])->middleware('admin.permission:operations.manage');
        Route::post('/notification-deliveries/{delivery}/retry', [AdminOperationsController::class, 'retryDelivery'])->whereNumber('delivery')->middleware('admin.permission:operations.manage');
        Route::prefix('meal-draws')->middleware('admin.permission:operations.manage')->group(function () {
            Route::get('/', [MealController::class, 'manage']);
            Route::post('/', [MealController::class, 'create']);
            Route::put('/{draw}', [MealController::class, 'create']);
            Route::post('/{draw}/status', [MealController::class, 'lifecycle']);
            Route::get('/{draw}/records', [MealController::class, 'records']);
            Route::post('/{entry}/resolve', [MealController::class, 'resolve']);
            Route::get('/{entry}/proof', [MealController::class, 'proof']);
            Route::post('/{entry}/review', [MealController::class, 'review']);
        });
        Route::prefix('lottery')->middleware('admin.permission:operations.manage')->group(function (): void {
            Route::get('/coupon-templates', [AdminLotteryController::class, 'couponTemplates']);
            Route::get('/prizes', [AdminLotteryController::class, 'prizes']);
            Route::post('/prizes', [AdminLotteryController::class, 'storePrize'])->middleware('admin.recent_verification');
            Route::put('/prizes/{lotteryPrize}', [AdminLotteryController::class, 'updatePrize'])->middleware('admin.recent_verification');
            Route::patch('/prizes/{lotteryPrize}/toggle', [AdminLotteryController::class, 'togglePrize'])->middleware('admin.recent_verification');
            Route::delete('/prizes/{lotteryPrize}', [AdminLotteryController::class, 'destroyPrize'])->middleware('admin.recent_verification');
            Route::get('/config', [AdminLotteryController::class, 'getConfig']);
            Route::put('/config', [AdminLotteryController::class, 'updateConfig'])->middleware('admin.recent_verification');
            Route::get('/records', [AdminLotteryController::class, 'records']);
            Route::post('/records/{lotteryRecord}/ship', [AdminLotteryController::class, 'ship'])->middleware('admin.recent_verification');
        });
        Route::get('/reconciliation-runs', [AdminReconciliationController::class, 'index'])->middleware('admin.permission:finance.manage');
        Route::get('/orders', [AdminOrderController::class, 'index'])->middleware('admin.permission:fulfillment.manage|after_sale.review|finance.manage');
        Route::get('/orders/{order}', [AdminOrderController::class, 'show'])->middleware('admin.permission:fulfillment.manage|after_sale.review|finance.manage');
        Route::post('/orders/{order}/cancel', [AdminOrderController::class, 'cancel'])->middleware('admin.permission:fulfillment.manage|after_sale.review');
        Route::post('/orders/{order}/fulfillments', [FulfillmentController::class, 'store'])->middleware('admin.permission:fulfillment.manage');
        Route::post('/refunds/{refund}/review', [RefundController::class, 'review'])->middleware(['admin.permission:after_sale.review', 'admin.recent_verification']);
        Route::get('/refunds', [RefundController::class, 'adminIndex'])->middleware('admin.permission:after_sale.review');
        Route::post('/refunds/{refund}/receive-return', [RefundController::class, 'receiveReturn'])->middleware(['admin.permission:after_sale.review', 'admin.recent_verification']);
        Route::post('/refunds/{refund}/sync-provider', [RefundController::class, 'syncProvider'])->middleware(['admin.permission:finance.manage', 'admin.recent_verification']);
        Route::get('/after-sale-reasons', [AfterSaleReasonController::class, 'adminIndex'])->middleware('admin.permission:after_sale.review');
        Route::put('/after-sale-reasons/{reason}', [AfterSaleReasonController::class, 'update'])->middleware(['admin.permission:after_sale.review', 'admin.recent_verification']);
        Route::post('/exchanges/{exchange}/review', [ExchangeController::class, 'review'])->middleware(['admin.permission:after_sale.review', 'admin.recent_verification']);
        Route::get('/exchanges', [ExchangeController::class, 'adminIndex'])->middleware('admin.permission:after_sale.review|fulfillment.manage');
        Route::post('/exchanges/{exchange}/receive-return', [ExchangeController::class, 'receiveReturn'])->middleware('admin.permission:fulfillment.manage');
        Route::post('/exchanges/{exchange}/replacement-fulfillment', [ExchangeController::class, 'fulfill'])->middleware('admin.permission:fulfillment.manage');
        Route::get('/return-shipping-compensations', [ReturnShippingCompensationController::class, 'index'])->middleware('admin.permission:after_sale.review');
        Route::get('/return-shipping-compensations/{compensation}/proof', [ReturnShippingCompensationController::class, 'proof'])->middleware('admin.permission:after_sale.review');
        Route::post('/return-shipping-compensations/{compensation}/review', [ReturnShippingCompensationController::class, 'review'])->middleware(['admin.permission:after_sale.review', 'admin.recent_verification']);
        Route::post('/reconciliation-runs', [AdminReconciliationController::class, 'store'])->middleware(['admin.permission:finance.manage', 'admin.recent_verification']);
        Route::get('/reconciliation-runs/{reconciliationRun}', [AdminReconciliationController::class, 'show'])->middleware('admin.permission:finance.manage');
        Route::post('/reconciliation-entries/{reconciliationEntry}/resolve', [AdminReconciliationController::class, 'resolve'])->middleware(['admin.permission:finance.manage', 'admin.recent_verification']);
        Route::get('/reward-budget-pools', [AdminRewardBudgetController::class, 'index'])->middleware('admin.permission:task.view');
        Route::get('/reward-coupon-templates', [AdminRewardBudgetController::class, 'couponTemplates'])->middleware('admin.permission:task.view');
        Route::post('/reward-budget-pools', [AdminRewardBudgetController::class, 'store'])->middleware(['admin.permission:finance.manage', 'admin.recent_verification']);
        Route::post('/reward-budget-pools/{budgetPool}/adjustments', [AdminRewardBudgetController::class, 'adjust'])->middleware(['admin.permission:finance.manage', 'admin.recent_verification']);
        Route::get('/task-publish-options', [AdminTaskPublishOptionController::class, 'index'])->middleware('admin.permission:task.view');
        Route::post('/task-publish-options/scenarios', [AdminTaskPublishOptionController::class, 'storeScenario'])->middleware(['admin.permission:task.manage', 'admin.recent_verification', 'admin.platform', 'throttle:30,1']);
        Route::put('/task-publish-options/scenarios/{scenario}', [AdminTaskPublishOptionController::class, 'updateScenario'])->middleware(['admin.permission:task.manage', 'admin.recent_verification', 'admin.platform', 'throttle:30,1']);
        Route::post('/task-publish-options/tags', [AdminTaskPublishOptionController::class, 'storeTag'])->middleware(['admin.permission:task.manage', 'admin.recent_verification', 'admin.platform', 'throttle:30,1']);
        Route::put('/task-publish-options/tags/{tag}', [AdminTaskPublishOptionController::class, 'updateTag'])->middleware(['admin.permission:task.manage', 'admin.recent_verification', 'admin.platform', 'throttle:30,1']);
        Route::prefix('suppliers')->middleware('admin.permission:supplier.manage')->group(function () {
            Route::get('statements', [StatementController::class, 'directory'])->middleware('admin.permission:finance.manage');
            Route::post('statements/{id}', [StatementController::class, 'manage'])->middleware(['admin.permission:finance.manage', 'admin.recent_verification']);
            Route::post('{code}/rating', [PurchaseController::class, 'rate'])->middleware('admin.recent_verification');
            Route::get('purchases', [PurchaseController::class, 'all']);
            Route::post('purchases', [PurchaseController::class, 'place'])->middleware('admin.recent_verification');
            Route::post('purchases/{id}', [PurchaseController::class, 'platform'])->middleware('admin.recent_verification');
            Route::get('projects', [SupplierTaskController::class, 'projects']);
            Route::post('projects/{id}/link', [SupplierTaskController::class, 'link'])->middleware(['admin.permission:task.manage', 'admin.recent_verification']);
            Route::post('projects/{id}/review', [SupplierTaskController::class, 'decide']);
            Route::get('/', [SupplierController::class, 'directory']);
            Route::post('/invite', [SupplierController::class, 'generate']);
            Route::post('/{code}/review', [SupplierController::class, 'review']);
        });
        Route::get('/tasks', [AdminTaskController::class, 'index'])->middleware('admin.permission:task.view');
        Route::get('/task-public-data-collector', [AdminTaskPublicDataCollectorController::class, 'show'])->middleware('admin.permission:task.view');
        Route::put('/task-public-data-collector', [AdminTaskPublicDataCollectorController::class, 'update'])->middleware(['admin.permission:task.manage', 'admin.recent_verification']);
        Route::get('/tasks/publish-approvals', [AdminTaskController::class, 'publishApprovals'])->middleware('admin.permission:finance.manage');
        Route::post('/tasks/{task}/replace-invite', [DispatchController::class, 'replace'])->middleware('admin.permission:task.manage');
        Route::post('/task-dispatch/preview', [DispatchController::class, 'preview'])->middleware(['admin.permission:task.manage', 'throttle:60,1']);
        Route::post('/tasks', [AdminTaskController::class, 'store'])->middleware('admin.permission:task.manage');
        Route::get('/tasks/{task}', [AdminTaskController::class, 'show'])->middleware('admin.permission:task.view');
        Route::post('/tasks/{task}/forward', [AdminTaskController::class, 'forward'])->middleware(['admin.permission:task.manage', 'throttle:20,1']);
        Route::put('/tasks/{task}', [AdminTaskController::class, 'update'])->middleware('admin.permission:task.manage');
        Route::get('/tasks/{task}/versions', [AdminTaskController::class, 'versions'])->middleware('admin.permission:task.view');
        Route::get('/tasks/{task}/orders/export-options', [AdminTaskSubmissionController::class, 'exportOptions'])->middleware('admin.permission:task.view');
        Route::get('/tasks/{task}/orders/export', [AdminTaskSubmissionController::class, 'exportOrders'])->middleware('admin.permission:task.view');
        Route::post('/tasks/{task}/versions/{versionNo}/rollback', [AdminTaskController::class, 'rollback'])->middleware('admin.permission:task.manage');
        Route::post('/tasks/{task}/status', [AdminTaskController::class, 'status'])->middleware(['admin.permission:task.manage', 'admin.recent_verification']);
        Route::post('/tasks/{task}/publish-approval', [AdminTaskController::class, 'reviewPublishApproval'])->middleware(['admin.permission:finance.manage', 'admin.recent_verification']);
        Route::get('/task-data-batches', [AdminTaskDataBatchController::class, 'index'])->middleware('admin.permission:task.view');
        Route::post('/task-data-batches', [AdminTaskDataBatchController::class, 'store'])->middleware('admin.permission:task.manage');
        Route::get('/task-data-batches/{taskDataBatch}', [AdminTaskDataBatchController::class, 'show'])->middleware('admin.permission:task.view');
        Route::get('/task-data-batches/{taskDataBatch}/export', [AdminTaskDataBatchController::class, 'export'])->middleware('admin.permission:task.view');
        Route::get('/task-material-batches', [AdminTaskMaterialBatchController::class, 'index'])->middleware('admin.permission:task.view');
        Route::post('/task-material-batches', [AdminTaskMaterialBatchController::class, 'store'])->middleware('admin.permission:task.manage');
        Route::get('/task-material-batches/{taskMaterialBatch}', [AdminTaskMaterialBatchController::class, 'show'])->middleware('admin.permission:task.view');
        Route::post('/task-material-batches/{taskMaterialBatch}/sets', [AdminTaskMaterialBatchController::class, 'appendSets'])->middleware(['admin.permission:task.manage', 'throttle:30,1']);
        Route::post('/task-material-batches/{taskMaterialBatch}/sets/{materialSet}/slots/{slotKey}', [AdminTaskMaterialBatchController::class, 'replaceAsset'])->middleware('admin.permission:task.manage');
        Route::put('/task-material-batches/{taskMaterialBatch}/sets/{materialSet}/order', [AdminTaskMaterialBatchController::class, 'reorderSet'])->middleware('admin.permission:task.manage');
        Route::delete('/task-material-batches/{taskMaterialBatch}/sets/{materialSet}', [AdminTaskMaterialBatchController::class, 'deleteSet'])->middleware('admin.permission:task.manage');
        Route::get('/task-material-batches/{taskMaterialBatch}/export', [AdminTaskMaterialBatchController::class, 'export'])->middleware('admin.permission:task.view');
        Route::get('/task-material-analysis', [AdminTaskMaterialAnalysisController::class, 'index'])->middleware('admin.permission:task.view');
        Route::post('/task-material-analysis', [AdminTaskMaterialAnalysisController::class, 'store'])->middleware(['admin.permission:task.manage', 'throttle:20,1']);
        Route::get('/task-material-analysis/usage', [AdminTaskMaterialAnalysisController::class, 'usage'])->middleware('admin.permission:task.view');
        Route::get('/task-material-analysis/{materialAnalysisJob}', [AdminTaskMaterialAnalysisController::class, 'show'])->middleware('admin.permission:task.view');
        Route::post('/task-material-analysis/{materialAnalysisJob}/classify', [AdminTaskMaterialAnalysisController::class, 'classify'])->middleware(['admin.permission:task.manage', 'throttle:120,1']);
        Route::patch('/task-material-analysis/{materialAnalysisJob}/images/{materialAnalysisImage}', [AdminTaskMaterialAnalysisController::class, 'updateImage'])->middleware('admin.permission:task.manage');
        Route::post('/task-material-analysis/{materialAnalysisJob}/apply', [AdminTaskMaterialAnalysisController::class, 'apply'])->middleware('admin.permission:task.manage');
        Route::get('/task-templates', [AdminTaskTemplateController::class, 'index'])->middleware('admin.permission:task.view');
        Route::post('/task-templates', [AdminTaskTemplateController::class, 'store'])->middleware('admin.permission:task.manage');
        Route::get('/task-templates/{taskTemplate}', [AdminTaskTemplateController::class, 'show'])->middleware('admin.permission:task.view');
        Route::put('/task-templates/{taskTemplate}', [AdminTaskTemplateController::class, 'update'])->middleware('admin.permission:task.manage');
        Route::post('/task-templates/{taskTemplate}/copy', [AdminTaskTemplateController::class, 'copy'])->middleware('admin.permission:task.manage');
        Route::post('/task-templates/{taskTemplate}/status', [AdminTaskTemplateController::class, 'status'])->middleware('admin.permission:task.manage');
        Route::get('/task-templates/{taskTemplate}/versions', [AdminTaskTemplateController::class, 'versions'])->middleware('admin.permission:task.view');
        Route::post('/task-templates/{taskTemplate}/create-task', [AdminTaskTemplateController::class, 'createTask'])->middleware('admin.permission:task.manage');
        Route::get('/task-accounts', [PlatformAccountController::class, 'pending'])->middleware('admin.permission:task.review');
        Route::post('/task-accounts/{account}/review', [PlatformAccountController::class, 'review'])->middleware('admin.permission:task.review');
        Route::get('/task-audit', [AdminTaskSubmissionController::class, 'auditQueue'])->middleware('admin.permission:task.review');
        Route::get('/task-audit/{submissionId}', [AdminTaskSubmissionController::class, 'auditDetail'])->middleware('admin.permission:task.review');
        Route::get('/task-submissions', [AdminTaskSubmissionController::class, 'index'])->middleware('admin.permission:task.review');
        Route::get('/talent-publisher-applications', [AdminTalentPublisherApplicationController::class, 'index'])->middleware('admin.permission:task.publisher_review');
        Route::post('/talent-publisher-applications/{application}/review', [AdminTalentPublisherApplicationController::class, 'review'])->middleware(['admin.permission:task.publisher_review', 'throttle:30,1']);
        Route::put('/talent-publisher-applications/{application}/deposit-exemption', [AdminTalentPublisherApplicationController::class, 'depositExemption'])->middleware(['admin.permission:task.publisher_review', 'admin.recent_verification', 'throttle:30,1']);
        Route::get('/task-review-reasons', [AdminTaskSubmissionController::class, 'reviewReasons'])->middleware('admin.permission:task.review');
        Route::get('/task-reward-monitor', [AdminTaskSubmissionController::class, 'rewardMonitor'])->middleware('admin.permission:task.review');
        Route::get('/task-reward-deliveries', [AdminTaskSubmissionController::class, 'rewardDeliveries'])->middleware('admin.permission:task.review');
        Route::get('/task-submissions/{taskSubmission}/files/{file}', [AdminTaskSubmissionController::class, 'file'])->middleware('admin.permission:task.review');
        Route::post('/task-submissions/{taskSubmission}/start-review', [AdminTaskSubmissionController::class, 'startReview'])->middleware('admin.permission:task.review');
        Route::post('/task-submissions/{taskSubmission}/release-review', [AdminTaskSubmissionController::class, 'releaseReview'])->middleware('admin.permission:task.review');
        Route::post('/task-submissions/{taskSubmission}/transfer-review', [AdminTaskSubmissionController::class, 'transferReview'])->middleware('admin.permission:task.review');
        Route::post('/task-submissions/{taskSubmission}/review', [AdminTaskSubmissionController::class, 'review'])->middleware('admin.permission:task.review');
        Route::post('/task-reward-deliveries/{taskRewardDelivery}/retry', [AdminTaskSubmissionController::class, 'retryReward'])->middleware('admin.permission:task.review');
        Route::get('/task-appeals', [AdminTaskAppealController::class, 'index'])->middleware('admin.permission:task.review');
        Route::post('/task-appeals/{taskAppeal}/review', [AdminTaskAppealController::class, 'review'])->middleware('admin.permission:task.review');
        Route::get('/task-risk-cases', [AdminTaskRiskController::class, 'index'])->middleware('admin.permission:task.review');
        Route::post('/task-risk-cases/{taskRiskCase}/review', [AdminTaskRiskController::class, 'review'])->middleware('admin.permission:task.review');
        // 后台任务领取记录：支持按任务/状态查询并由管理员取消用户任务（含已提交待审核）。
        Route::get('/task-claims', [AdminTaskClaimController::class, 'index'])->middleware('admin.permission:task.view');
        // 导出领取记录与素材组对照表，供后台核对发放素材与提交材料。
        Route::get('/task-claims/export', [AdminTaskClaimController::class, 'export'])->middleware('admin.permission:task.view');
        Route::post('/task-claims/{taskClaim}/cancel', [AdminTaskClaimController::class, 'cancel'])->middleware(['admin.permission:task.manage', 'throttle:30,1']);
        // 任务黑名单：限制用户接单，支持解除。
        Route::get('/task-blacklist', [AdminTaskBlacklistController::class, 'index'])->middleware('admin.permission:task.view');
        Route::get('/task-blacklist/users', [AdminTaskBlacklistController::class, 'users'])->middleware('admin.permission:task.manage');
        Route::post('/task-blacklist', [AdminTaskBlacklistController::class, 'store'])->middleware(['admin.permission:task.manage', 'throttle:30,1']);
        Route::post('/task-blacklist/{taskBlacklist}/revoke', [AdminTaskBlacklistController::class, 'revoke'])->middleware(['admin.permission:task.manage', 'throttle:30,1']);
        // 任务分类接单门槛：可选关联课程包与试题，关联后需学完课程并通过考试才能接单。
        Route::get('/task-categories/qualifications', [AdminTaskCategoryQualificationController::class, 'index'])->middleware('admin.permission:task.view');
        Route::get('/task-categories/qualification-options', [AdminTaskCategoryQualificationController::class, 'options'])->middleware('admin.permission:task.view');
        Route::put('/task-categories/{category}/qualification', [AdminTaskCategoryQualificationController::class, 'save'])->where('category', '[a-z_]+')->middleware(['admin.permission:task.manage', 'throttle:30,1']);
        Route::delete('/task-categories/{category}/qualification', [AdminTaskCategoryQualificationController::class, 'destroy'])->where('category', '[a-z_]+')->middleware(['admin.permission:task.manage', 'throttle:30,1']);
        Route::get('/coupon-templates', [AdminCouponTemplateController::class, 'index'])->middleware('admin.permission:product.manage');
        Route::get('/coupon-templates/{couponTemplate}', [AdminCouponTemplateController::class, 'show'])->middleware('admin.permission:product.manage');
        // 云商品库：平台统一维护的商品资料模板，门店可导入为门店商品快照
        Route::get('/cloud-products', [AdminCloudProductController::class, 'index'])->middleware('admin.permission:product.manage|store.manage');
        Route::get('/cloud-products/{cloudProduct}', [AdminCloudProductController::class, 'show'])->middleware('admin.permission:product.manage|store.manage');
        Route::post('/cloud-products', [AdminCloudProductController::class, 'store'])->middleware(['admin.permission:product.manage|store.manage', 'admin.platform']);
        Route::put('/cloud-products/{cloudProduct}', [AdminCloudProductController::class, 'update'])->middleware(['admin.permission:product.manage|store.manage', 'admin.platform']);
        Route::post('/cloud-products/{cloudProduct}/status', [AdminCloudProductController::class, 'status'])->middleware(['admin.permission:product.manage|store.manage', 'admin.platform']);
        // 多门店：门店审核、门店商品监督与门店结算
        Route::get('/store-analytics/overview', [AdminStoreAnalyticsController::class, 'overview'])->middleware('admin.permission:store.view|store.manage');
        Route::get('/store-options', [AdminStoreController::class, 'options'])->middleware('admin.permission:store.view|store.review|store.manage|store.settle');
        Route::get('/stores', [AdminStoreController::class, 'index'])->middleware('admin.permission:store.view|store.review|store.manage|store.settle');
        Route::put('/stores/settings', [AdminStoreController::class, 'updateSettings'])->middleware(['admin.permission:store.manage', 'admin.recent_verification', 'admin.platform']);
        Route::get('/store-members', [AdminStoreMemberController::class, 'index'])->middleware('admin.permission:store.view|store.manage');
        Route::post('/store-members', [AdminStoreMemberController::class, 'store'])->middleware(['admin.permission:store.manage', 'admin.recent_verification']);
        Route::post('/store-members/bind', [AdminStoreMemberController::class, 'bind'])->middleware(['admin.permission:store.manage', 'admin.recent_verification']);
        Route::delete('/store-members/bindings/{memberId}', [AdminStoreMemberController::class, 'unbind'])->middleware(['admin.permission:store.manage', 'admin.recent_verification']);
        Route::delete('/store-members/{userId}', [AdminStoreMemberController::class, 'destroy'])->middleware(['admin.permission:store.manage', 'admin.recent_verification']);
        // 批量建店：下载模板与表格导入（含店主/店长绑定）；校区/区域代理仅可在本校范围内建店
        Route::get('/stores/import-template', [AdminStoreImportController::class, 'template'])->middleware('admin.permission:store.view|store.manage');
        Route::post('/stores/import', [AdminStoreImportController::class, 'import'])->middleware(['admin.permission:store.manage', 'admin.recent_verification', 'throttle:10,1']);
        Route::get('/stores/{store}', [AdminStoreController::class, 'show'])->middleware('admin.permission:store.view|store.review|store.manage|store.settle');
        Route::post('/stores/{store}/review', [AdminStoreController::class, 'review'])->middleware(['admin.permission:store.review', 'admin.recent_verification', 'admin.platform']);
        Route::post('/stores/{store}/status', [AdminStoreController::class, 'status'])->middleware(['admin.permission:store.manage', 'admin.recent_verification', 'admin.platform']);
        Route::post('/stores/batch', [AdminStoreController::class, 'batch'])->middleware(['admin.permission:store.manage|store.review', 'admin.recent_verification', 'admin.platform']);
        Route::put('/stores/{store}', [AdminStoreController::class, 'update'])->middleware(['admin.permission:store.manage', 'admin.platform']);
        Route::post('/stores/{store}/campuses/{campus}', [AdminStoreController::class, 'campusStatus'])->middleware(['admin.permission:store.manage', 'admin.recent_verification', 'admin.platform']);
        Route::get('/store-products', [AdminStoreController::class, 'products'])->middleware('admin.permission:store.view|store.manage');
        Route::get('/store-orders', [AdminStoreController::class, 'orders'])->middleware('admin.permission:store.view|store.manage|store.settle');
        // 门店小票机：配置、测试、打印记录与后台补打
        Route::get('/store-printers', [AdminStorePrinterController::class, 'index'])->middleware('admin.permission:store.view|store.manage|store.printer_manage');
        Route::post('/store-printers/preview', [AdminStorePrinterController::class, 'preview'])->middleware('admin.permission:store.printer_manage');
        Route::post('/store-printers', [AdminStorePrinterController::class, 'store'])->middleware(['admin.permission:store.printer_manage', 'throttle:30,1']);
        Route::put('/store-printers/{storePrinter}', [AdminStorePrinterController::class, 'update'])->middleware(['admin.permission:store.printer_manage', 'throttle:30,1']);
        Route::delete('/store-printers/{storePrinter}', [AdminStorePrinterController::class, 'destroy'])->middleware(['admin.permission:store.printer_manage', 'throttle:30,1']);
        Route::post('/store-printers/{storePrinter}/test', [AdminStorePrinterController::class, 'test'])->middleware(['admin.permission:store.printer_manage', 'throttle:10,1']);
        Route::post('/store-printers/{storePrinter}/reveal', [AdminStorePrinterController::class, 'reveal'])->middleware(['admin.permission:store.printer_manage', 'throttle:20,1']);
        Route::get('/store-print-jobs', [AdminStorePrinterController::class, 'jobs'])->middleware('admin.permission:store.view|store.manage|store.printer_manage');
        Route::post('/store-printer-jobs/{job}/reprint', [AdminStorePrinterController::class, 'reprint'])->middleware(['admin.permission:store.printer_manage', 'throttle:30,1']);
        Route::post('/store-orders/{order}/print', [AdminStorePrinterController::class, 'printOrder'])->middleware(['admin.permission:store.printer_manage', 'throttle:30,1']);
        Route::post('/store-products/{storeProduct}/status', [AdminStoreController::class, 'productStatus'])->middleware(['admin.permission:store.manage', 'admin.recent_verification', 'admin.platform']);
        Route::post('/store-products/batch-status', [AdminStoreController::class, 'batchProductStatus'])->middleware(['admin.permission:store.manage', 'admin.recent_verification', 'admin.platform']);
        // 门店商品表格导入与批量编辑
        Route::get('/store-products/import-template', [AdminStoreProductImportController::class, 'template'])->middleware('admin.permission:store.view|store.manage');
        Route::post('/store-products/import', [AdminStoreProductImportController::class, 'import'])->middleware(['admin.permission:store.manage', 'admin.recent_verification', 'admin.platform', 'throttle:20,1']);
        Route::post('/store-products/batch', [AdminStoreProductImportController::class, 'batch'])->middleware(['admin.permission:store.manage', 'admin.recent_verification', 'admin.platform', 'throttle:30,1']);
        Route::get('/store-settlements', [AdminStoreSettlementController::class, 'index'])->middleware('admin.permission:store.settle|store.view');
        Route::get('/store-settlements/{settlement}', [AdminStoreSettlementController::class, 'show'])->middleware('admin.permission:store.settle|store.view');
        Route::get('/stores/{store}/settlement-preview', [AdminStoreSettlementController::class, 'preview'])->middleware(['admin.permission:store.settle', 'admin.platform']);
        Route::post('/stores/{store}/settlements', [AdminStoreSettlementController::class, 'store'])->middleware(['admin.permission:store.settle', 'admin.recent_verification', 'admin.platform']);
        Route::post('/store-settlements/{settlement}/confirm', [AdminStoreSettlementController::class, 'confirm'])->middleware(['admin.permission:store.settle', 'admin.recent_verification', 'admin.platform']);
        Route::post('/store-settlements/{settlement}/pay', [AdminStoreSettlementController::class, 'pay'])->middleware(['admin.permission:store.settle', 'admin.recent_verification', 'admin.platform']);
        // 连锁店：连锁品牌管理、跨校区复制、汇总结算
        Route::get('/chain-brands', [AdminChainBrandController::class, 'index'])->middleware('admin.permission:chain_brand.view|chain_brand.manage|chain_brand.settle');
        Route::post('/chain-brands', [AdminChainBrandController::class, 'store'])->middleware('admin.permission:chain_brand.manage');
        Route::get('/chain-brands/{brand}/settlements/export', [AdminChainBrandController::class, 'settlementsExport'])->middleware('admin.permission:chain_brand.settle|chain_brand.view');
        Route::get('/chain-brands/{brand}/settlements', [AdminChainBrandController::class, 'settlements'])->middleware('admin.permission:chain_brand.settle|chain_brand.view');
        Route::get('/chain-brands/{brand}/stores', [AdminChainBrandController::class, 'stores'])->middleware('admin.permission:chain_brand.view|chain_brand.manage|chain_brand.settle');
        Route::get('/chain-brands/{brand}/clone-logs', [AdminChainBrandController::class, 'cloneLogs'])->middleware('admin.permission:chain_brand.view|chain_brand.manage');
        Route::post('/chain-brands/{brand}/clone', [AdminChainBrandController::class, 'clone'])->middleware(['admin.permission:chain_brand.manage', 'throttle:30,1']);
        Route::get('/chain-brands/{brand}', [AdminChainBrandController::class, 'show'])->middleware('admin.permission:chain_brand.view|chain_brand.manage|chain_brand.settle');
        Route::put('/chain-brands/{brand}', [AdminChainBrandController::class, 'update'])->middleware('admin.permission:chain_brand.manage');
        // 餐饮公司：同校区档口归组与汇总结算
        Route::get('/catering-companies', [AdminCateringCompanyController::class, 'index'])->middleware('admin.permission:catering.view|catering.manage|catering.settle');
        Route::post('/catering-companies', [AdminCateringCompanyController::class, 'store'])->middleware('admin.permission:catering.manage');
        Route::get('/catering-companies/{company}/settlements/export', [AdminCateringCompanyController::class, 'settlementsExport'])->middleware('admin.permission:catering.settle|catering.view');
        Route::get('/catering-companies/{company}/settlements', [AdminCateringCompanyController::class, 'settlements'])->middleware('admin.permission:catering.settle|catering.view');
        Route::post('/catering-companies/{company}/stores', [AdminCateringCompanyController::class, 'assignStore'])->middleware('admin.permission:catering.manage');
        Route::delete('/catering-companies/{company}/stores/{store}', [AdminCateringCompanyController::class, 'removeStore'])->middleware('admin.permission:catering.manage');
        Route::get('/catering-companies/{company}', [AdminCateringCompanyController::class, 'show'])->middleware('admin.permission:catering.view|catering.manage|catering.settle');
        Route::put('/catering-companies/{company}', [AdminCateringCompanyController::class, 'update'])->middleware('admin.permission:catering.manage');
        // 多门店：经营统计、评价运营、营销活动、会员
        Route::get('/stores/{store}/stats', [AdminStoreOperationController::class, 'stats'])->middleware('admin.permission:store.view|store.manage|store.settle');
        Route::get('/stores/{store}/customers', [AdminStoreOperationController::class, 'customers'])->middleware('admin.permission:store.view|store.manage');
        Route::get('/stores/{store}/reviews', [AdminStoreOperationController::class, 'reviews'])->middleware('admin.permission:store.view|store.manage');
        Route::post('/store-reviews/{review}/reply', [AdminStoreOperationController::class, 'reply'])->middleware(['admin.permission:store.manage', 'admin.platform']);
        Route::post('/store-reviews/{review}/status', [AdminStoreOperationController::class, 'reviewStatus'])->middleware(['admin.permission:store.manage', 'admin.platform']);
        Route::get('/stores/{store}/activities', [AdminStoreOperationController::class, 'activities'])->middleware('admin.permission:store.view|store.manage');
        Route::post('/stores/{store}/activities', [AdminStoreOperationController::class, 'storeActivity'])->middleware(['admin.permission:store.manage', 'admin.platform']);
        Route::put('/store-activities/{activity}', [AdminStoreOperationController::class, 'updateActivity'])->middleware(['admin.permission:store.manage', 'admin.platform']);
        Route::delete('/store-activities/{activity}', [AdminStoreOperationController::class, 'destroyActivity'])->middleware(['admin.permission:store.manage', 'admin.platform']);
        Route::get('/community/content-security/settings', [AdminCommunityContentSecurityController::class, 'show'])->middleware('admin.permission:settings.manage');
        Route::put('/community/content-security/settings', [AdminCommunityContentSecurityController::class, 'update'])->middleware(['admin.permission:settings.manage', 'admin.recent_verification']);
        Route::post('/community/content-security/settings/test', [AdminCommunityContentSecurityController::class, 'test'])->middleware(['admin.permission:settings.manage', 'admin.recent_verification', 'throttle:10,1']);
        Route::get('/community/content-security/records', [AdminCommunityContentSecurityController::class, 'records'])->middleware('admin.permission:community.review');
        Route::get('/community/posts', [CommunityPostController::class, 'adminIndex'])->middleware('admin.permission:community.review');
        Route::get('/community/post-authors', [CommunityPostController::class, 'authors'])->middleware('admin.permission:community.review');
        Route::post('/community/posts', [CommunityPostController::class, 'adminStore'])->middleware('admin.permission:community.review');
        Route::post('/community/posts/batch-review', [CommunityPostController::class, 'batchReview'])->middleware('admin.permission:community.review');
        Route::post('/community/posts/{post}/review', [CommunityPostController::class, 'review'])->middleware('admin.permission:community.review');
        Route::post('/community/posts/{post}/forward', [CommunityPostController::class, 'forward'])->middleware(['admin.permission:community.review', 'throttle:20,1']);
        Route::get('/community/comments', [CommunityCommentController::class, 'adminIndex'])->middleware('admin.permission:community.review');
        Route::post('/community/comments/batch-review', [CommunityCommentController::class, 'batchReview'])->middleware('admin.permission:community.review');
        Route::post('/community/comments/{comment}/review', [CommunityCommentController::class, 'review'])->middleware('admin.permission:community.review');
        Route::get('/community/reports', [CommunityModerationController::class, 'reports'])->middleware('admin.permission:community.review');
        Route::post('/community/{contentType}/{contentId}/moderate', [CommunityModerationController::class, 'moderate'])->middleware('admin.permission:community.review');
        Route::get('/community/appeals', [CommunityModerationController::class, 'appeals'])->middleware('admin.permission:community.review');
        Route::post('/community/appeals/{appeal}/review', [CommunityModerationController::class, 'reviewAppeal'])->middleware('admin.permission:community.review');
        Route::get('/community/activities', [CommunityActivityController::class, 'adminIndex'])->middleware('admin.permission:community.review');
        Route::get('/community/activities/media/{file}', [CommunityActivityController::class, 'adminMedia'])->middleware('admin.permission:community.review');
        Route::post('/community/activities/{activity}/review', [CommunityActivityController::class, 'review'])->middleware('admin.permission:community.review');
        Route::post('/community/activities/{activity}/close', [CommunityActivityController::class, 'close'])->middleware('admin.permission:community.review');
        Route::post('/community/activities/{activity}/participants/{participant}/remove', [CommunityActivityController::class, 'removeParticipant'])->middleware('admin.permission:community.review');
        Route::get('/community/config', [CommunityHomepageController::class, 'adminShow'])->middleware('admin.permission:community.review');
        Route::get('/community/topics', [AdminCommunityTopicController::class, 'index'])->middleware('admin.permission:community.review');
        Route::post('/community/topics', [AdminCommunityTopicController::class, 'store'])->middleware('admin.permission:community.review');
        Route::put('/community/topics/{topic}', [AdminCommunityTopicController::class, 'update'])->middleware('admin.permission:community.review');
        Route::delete('/community/topics/{topic}', [AdminCommunityTopicController::class, 'destroy'])->middleware('admin.permission:community.review');
        // 社区推广：套餐配置与广告/置顶审核
        Route::get('/community/ad-packages', [AdminCommunityPromotionController::class, 'packages'])->middleware('admin.permission:community.review');
        Route::post('/community/ad-packages', [AdminCommunityPromotionController::class, 'storePackage'])->middleware('admin.permission:community.review');
        Route::put('/community/ad-packages/{package}', [AdminCommunityPromotionController::class, 'updatePackage'])->middleware('admin.permission:community.review');
        Route::delete('/community/ad-packages/{package}', [AdminCommunityPromotionController::class, 'destroyPackage'])->middleware('admin.permission:community.review');
        Route::get('/community/post-pins', [AdminCommunityPromotionController::class, 'pins'])->middleware('admin.permission:community.review');
        Route::post('/community/post-pins/{pin}/review', [AdminCommunityPromotionController::class, 'reviewPin'])->middleware(['admin.permission:community.review', 'admin.recent_verification']);
        Route::get('/community/ad-campaigns', [AdminCommunityPromotionController::class, 'campaigns'])->middleware('admin.permission:community.review');
        Route::post('/community/ad-campaigns/{campaign}/review', [AdminCommunityPromotionController::class, 'reviewCampaign'])->middleware(['admin.permission:community.review', 'admin.recent_verification']);
        Route::get('/review-workbench/summary', [ReviewWorkbenchController::class, 'summary'])->middleware('admin.permission:community.review|task.review|identity.review|after_sale.review|material.manage');
        Route::get('/second-hand/items', [SecondHandItemController::class, 'adminIndex'])->middleware('admin.permission:community.review');
        Route::get('/second-hand/items/{item}', [SecondHandItemController::class, 'adminShow'])->middleware('admin.permission:community.review');
        Route::post('/second-hand/items/{item}/review', [SecondHandItemController::class, 'adminReview'])->middleware('admin.permission:community.review');
        Route::get('/second-hand/refunds', [SecondHandRefundController::class, 'adminIndex'])->middleware('admin.permission:after_sale.review');
        Route::post('/second-hand/refunds/{refund}/arbitrate', [SecondHandRefundController::class, 'arbitrate'])->middleware('admin.permission:after_sale.review');
        Route::get('/support-tickets', [AdminSupportTicketController::class, 'index'])->middleware('admin.permission:after_sale.review|privacy.manage');
        Route::get('/support-tickets/{supportTicket}', [AdminSupportTicketController::class, 'show'])->middleware('admin.permission:after_sale.review|privacy.manage');
        Route::get('/support-tickets/{supportTicket}/screenshots/{fileId}', [AdminSupportTicketController::class, 'screenshot'])->middleware('admin.permission:after_sale.review|privacy.manage');
        Route::post('/support-tickets/{supportTicket}/messages', [AdminSupportTicketController::class, 'reply'])->middleware('admin.permission:after_sale.review|privacy.manage');
        Route::put('/support-tickets/{supportTicket}', [AdminSupportTicketController::class, 'update'])->middleware('admin.permission:after_sale.review|privacy.manage');
        Route::put('/community/config', [CommunityHomepageController::class, 'update'])->middleware('admin.permission:community.review');
        Route::post('/coupon-templates', [AdminCouponTemplateController::class, 'store'])->middleware(['admin.permission:product.manage', 'admin.recent_verification']);
        Route::post('/coupon-templates/{couponTemplate}/versions', [AdminCouponTemplateController::class, 'createVersion'])->middleware(['admin.permission:product.manage', 'admin.recent_verification']);
        Route::post('/coupon-templates/{couponTemplate}/status', [AdminCouponTemplateController::class, 'status'])->middleware(['admin.permission:product.manage', 'admin.recent_verification']);
        Route::get('/product-categories', [AdminProductController::class, 'categories'])->middleware('admin.permission:product.manage');
        Route::post('/product-categories', [AdminProductController::class, 'storeCategory'])->middleware('admin.permission:product.manage');
        Route::put('/product-categories/{category}', [AdminProductController::class, 'updateCategory'])->middleware('admin.permission:product.manage');
        Route::delete('/product-categories/{category}', [AdminProductController::class, 'destroyCategory'])->middleware('admin.permission:product.manage');
        Route::get('/distribution/commissions', [AdminDistributionController::class, 'index'])->middleware('admin.permission:distribution.view');
        Route::get('/distribution/commissions/{commission}', [AdminDistributionController::class, 'show'])->middleware('admin.permission:distribution.view');
        Route::get('/distribution/settings', [AdminDistributionSettingController::class, 'show'])
            ->middleware('admin.permission:distribution.settings_manage');
        Route::put('/distribution/settings', [AdminDistributionSettingController::class, 'update'])
            ->middleware(['admin.permission:distribution.settings_manage', 'admin.recent_verification', 'admin.platform', 'throttle:10,1']);
        Route::get('/distribution/distributors', [AdminDistributionController::class, 'distributors'])
            ->middleware('admin.permission:distribution.member_view');
        Route::get('/distribution/distributors/{distributor}', [AdminDistributionController::class, 'distributor'])
            ->middleware('admin.permission:distribution.member_view');
        Route::get('/distribution/distributors/{distributor}/downline', [AdminDistributionController::class, 'downline'])
            ->middleware('admin.permission:distribution.member_view');
        Route::patch('/distribution/distributors/{distributor}', [AdminDistributionController::class, 'updateDistributor'])
            ->middleware(['admin.permission:distribution.member_manage', 'admin.recent_verification', 'admin.platform']);
        Route::get('/distribution/applications', [AdminDistributionController::class, 'applications'])
            ->middleware('admin.permission:distribution.review');
        Route::post('/distribution/applications/{application}/review', [AdminDistributionController::class, 'reviewApplication'])
            ->middleware(['admin.permission:distribution.review', 'admin.recent_verification']);
        Route::get('/distribution/levels', [AdminDistributionLevelController::class, 'index'])
            ->middleware('admin.permission:distribution.member_view');
        Route::post('/distribution/levels', [AdminDistributionLevelController::class, 'store'])
            ->middleware(['admin.permission:distribution.rule_manage', 'admin.recent_verification', 'admin.platform']);
        Route::put('/distribution/levels/{level}', [AdminDistributionLevelController::class, 'update'])
            ->middleware(['admin.permission:distribution.rule_manage', 'admin.recent_verification', 'admin.platform']);
        Route::get('/products', [AdminProductController::class, 'index'])->middleware('admin.permission:product.manage');
        Route::post('/products', [AdminProductController::class, 'store'])->middleware('admin.permission:product.manage');
        Route::get('/products/{product}', [AdminProductController::class, 'show'])->middleware('admin.permission:product.manage');
        Route::put('/products/{product}', [AdminProductController::class, 'update'])->middleware('admin.permission:product.manage');
        Route::patch('/products/{product}/distribution', [AdminProductController::class, 'updateDistribution'])->middleware('admin.permission:product.manage');
        Route::post('/products/{product}/status', [AdminProductController::class, 'status'])->middleware('admin.permission:product.manage');
        Route::put('/products/{product}/skus/{sku}/purchase-options/{purchaseMode}', [AdminProductController::class, 'updateOption'])->middleware('admin.permission:product.manage');
        Route::get('/inventories', [AdminInventoryController::class, 'index'])->middleware('admin.permission:product.manage');
        Route::post('/inventories/{sku}/adjustments', [AdminInventoryController::class, 'adjust'])->middleware('admin.permission:product.manage');
        Route::get('/shipping-templates', [AdminShippingTemplateController::class, 'index'])->middleware('admin.permission:product.manage');
        Route::post('/shipping-templates', [AdminShippingTemplateController::class, 'store'])->middleware('admin.permission:product.manage');
        Route::put('/shipping-templates/{template}', [AdminShippingTemplateController::class, 'update'])->middleware('admin.permission:product.manage');
        Route::get('/users/{userId}/assets', [AdminAssetAdjustmentController::class, 'userAssets'])->middleware('admin.permission:user.view_masked');
        Route::get('/asset-adjustments', [AdminAssetAdjustmentController::class, 'index'])->middleware('admin.permission:finance.manage');
        Route::post('/users/{userId}/asset-adjustments', [AdminAssetAdjustmentController::class, 'store'])->middleware(['admin.permission:finance.manage', 'admin.recent_verification']);
        Route::post('/asset-adjustments/{assetAdjustment}/review', [AdminAssetAdjustmentController::class, 'review'])->middleware(['admin.permission:finance.manage', 'admin.recent_verification']);
        Route::post('/user-coupons/{userCoupon}/revoke', [AdminAssetAdjustmentController::class, 'revokeCoupon'])->middleware(['admin.permission:product.manage', 'admin.recent_verification']);
        Route::get('/wallet-withdrawals', [AdminAssetAdjustmentController::class, 'withdrawals'])->middleware('admin.permission:finance.manage');
        Route::post('/wallet-withdrawals/{walletWithdrawal}/review', [AdminAssetAdjustmentController::class, 'reviewWithdrawal'])->middleware(['admin.permission:finance.manage', 'admin.recent_verification']);
        Route::post('/wallet-withdrawals/{walletWithdrawal}/dispatch', [AdminAssetAdjustmentController::class, 'dispatchWithdrawal'])->middleware(['admin.permission:finance.manage', 'admin.recent_verification']);
        Route::post('/wallet-withdrawals/{walletWithdrawal}/sync', [AdminAssetAdjustmentController::class, 'syncWithdrawal'])->middleware(['admin.permission:finance.manage', 'admin.recent_verification']);
        Route::post('/wallet-withdrawals/{walletWithdrawal}/manual-result', [AdminAssetAdjustmentController::class, 'manualWithdrawalResult'])->middleware(['admin.permission:finance.manage', 'admin.recent_verification']);
        Route::get('/wallet-recharges', [AdminWalletRechargeController::class, 'index'])->middleware('admin.permission:finance.manage');
        Route::get('/wallet-recharges/{walletRecharge}/proofs/{file}', [AdminWalletRechargeController::class, 'proof'])->middleware('admin.permission:finance.manage');
        Route::post('/wallet-recharges/{walletRecharge}/review', [AdminWalletRechargeController::class, 'review'])->middleware(['admin.permission:finance.manage', 'admin.recent_verification']);
        Route::get('/wallet-recharge-cards', [AdminWalletRechargeController::class, 'cards'])->middleware('admin.permission:finance.manage');
        Route::post('/wallet-recharge-cards', [AdminWalletRechargeController::class, 'createCards'])->middleware(['admin.permission:finance.manage', 'admin.recent_verification']);
        Route::get('/settings/{settingKey}', [AdminSystemSettingController::class, 'show'])
            ->middleware('admin.permission:settings.manage');
        Route::put('/settings/{settingKey}/draft', [AdminSystemSettingController::class, 'saveDraft'])
            ->middleware('admin.permission:settings.manage');
        Route::post('/settings/{settingKey}/review', [AdminSystemSettingController::class, 'review'])
            ->middleware('admin.permission:settings.approve');
        Route::post('/settings/{settingKey}/publish', [AdminSystemSettingController::class, 'publish'])
            ->middleware('admin.permission:settings.manage');
        Route::get('/settings/{settingKey}/versions', [AdminSystemSettingController::class, 'versions'])
            ->middleware('admin.permission:settings.manage');
        Route::post('/settings/{settingKey}/rollback', [AdminSystemSettingController::class, 'rollback'])
            ->middleware('admin.permission:settings.manage');

        // 短剧运营：真实积分预扣、视频生成任务与成片审核
        Route::prefix('short-drama')->group(function (): void {
            Route::get('/dashboard', [AdminShortDramaController::class, 'dashboard'])
                ->middleware('admin.permission:short_drama.view');
            Route::get('/tenants', [AdminShortDramaController::class, 'tenants'])
                ->middleware('admin.permission:short_drama.view');
            Route::post('/tenants', [AdminShortDramaController::class, 'storeTenant'])
                ->middleware('admin.permission:short_drama.tenant_manage');
            Route::put('/tenants/{tenant}', [AdminShortDramaController::class, 'updateTenant'])
                ->middleware('admin.permission:short_drama.tenant_manage');
            Route::get('/projects', [AdminShortDramaController::class, 'projects'])
                ->middleware('admin.permission:short_drama.view');
            Route::post('/projects', [AdminShortDramaController::class, 'storeProject'])
                ->middleware('admin.permission:short_drama.manage');
            Route::get('/projects/{project}', [AdminShortDramaController::class, 'project'])
                ->middleware('admin.permission:short_drama.view');
            Route::post('/projects/{project}/cancel', [AdminShortDramaController::class, 'cancelProject'])
                ->middleware('admin.permission:short_drama.manage');
            Route::post('/projects/{project}/retry', [AdminShortDramaController::class, 'retryProject'])
                ->middleware('admin.permission:short_drama.manage');
            Route::post('/projects/{project}/review', [AdminShortDramaController::class, 'reviewProject'])
                ->middleware('admin.permission:short_drama.review');
            Route::get('/library', [AdminShortDramaController::class, 'library'])
                ->middleware('admin.permission:short_drama.view');
            Route::get('/ledger', [AdminShortDramaController::class, 'ledger'])
                ->middleware('admin.permission:short_drama.view');
            Route::get('/providers', [AdminShortDramaController::class, 'providers'])
                ->middleware('admin.permission:short_drama.view');
            Route::post('/providers', [AdminShortDramaController::class, 'storeProvider'])
                ->middleware('admin.permission:short_drama.provider_manage');
            Route::put('/providers/{provider}', [AdminShortDramaController::class, 'updateProvider'])
                ->middleware('admin.permission:short_drama.provider_manage');
            Route::get('/reviews', [AdminShortDramaController::class, 'reviews'])
                ->middleware('admin.permission:short_drama.view');
            Route::get('/jobs', [AdminShortDramaController::class, 'jobs'])
                ->middleware('admin.permission:short_drama.view');
            Route::post('/jobs/{job}/cancel', [AdminShortDramaController::class, 'cancelJob'])
                ->middleware('admin.permission:short_drama.manage');
            Route::post('/source-files', [AdminShortDramaController::class, 'storeSourceFile'])
                ->middleware('admin.permission:short_drama.manage');
        });

        // AI 实验室运营管理：任务、模板、额度成本、内容审核
        Route::prefix('ai-lab')->group(function () {
            Route::get('/capabilities', [AdminAiLabController::class, 'capabilities'])
                ->middleware('admin.permission:ai_lab.task_view');
            Route::get('/tasks', [AdminAiLabController::class, 'tasks'])
                ->middleware('admin.permission:ai_lab.task_view');
            Route::get('/tasks/{task}', [AdminAiLabController::class, 'task'])
                ->middleware('admin.permission:ai_lab.task_view');
            Route::post('/tasks/{task}/retry', [AdminAiLabController::class, 'retry'])
                ->middleware(['admin.permission:ai_lab.task_manage', 'admin.recent_verification']);
            Route::post('/tasks/{task}/cancel', [AdminAiLabController::class, 'cancel'])
                ->middleware(['admin.permission:ai_lab.task_manage', 'admin.recent_verification']);

            Route::get('/templates', [AdminAiLabController::class, 'templates'])
                ->middleware('admin.permission:ai_lab.template_manage');
            Route::post('/templates', [AdminAiLabController::class, 'storeTemplate'])
                ->middleware(['admin.permission:ai_lab.template_manage', 'admin.recent_verification']);
            Route::put('/templates/{template}', [AdminAiLabController::class, 'updateTemplate'])
                ->middleware(['admin.permission:ai_lab.template_manage', 'admin.recent_verification']);

            Route::get('/quotas', [AdminAiLabController::class, 'quotas'])
                ->middleware('admin.permission:ai_lab.quota_manage');
            Route::put('/quotas/{quota}', [AdminAiLabController::class, 'updateQuota'])
                ->middleware(['admin.permission:ai_lab.quota_manage', 'admin.recent_verification']);
            Route::get('/usage', [AdminAiLabController::class, 'usage'])
                ->middleware('admin.permission:ai_lab.task_view');
            Route::get('/reviews', [AdminAiLabController::class, 'reviews'])
                ->middleware('admin.permission:ai_lab.review');
            Route::post('/reviews/{review}/decision', [AdminAiLabController::class, 'decideReview'])
                ->middleware(['admin.permission:ai_lab.review', 'admin.recent_verification']);

            Route::prefix('credit')->group(function () {
                Route::get('/packages', [AdminAiLabCreditController::class, 'packages'])
                    ->middleware('admin.permission:ai_lab.credit_view');
                Route::post('/packages', [AdminAiLabCreditController::class, 'storePackage'])
                    ->middleware(['admin.permission:ai_lab.credit_package_manage', 'admin.recent_verification', 'admin.platform']);
                Route::put('/packages/{package}', [AdminAiLabCreditController::class, 'updatePackage'])
                    ->middleware(['admin.permission:ai_lab.credit_package_manage', 'admin.recent_verification', 'admin.platform']);

                Route::get('/orders', [AdminAiLabCreditController::class, 'orders'])
                    ->middleware('admin.permission:ai_lab.credit_view');
                Route::post('/orders', [AdminAiLabCreditController::class, 'createOrder'])
                    ->middleware(['admin.permission:ai_lab.credit_purchase', 'throttle:20,1']);
                Route::post('/orders/{order}/cancel', [AdminAiLabCreditController::class, 'cancelOrder'])
                    ->middleware(['admin.permission:ai_lab.credit_purchase']);
                Route::post('/orders/{order}/mark-paid', [AdminAiLabCreditController::class, 'markPaid'])
                    ->middleware(['admin.permission:ai_lab.credit_order_manage', 'admin.recent_verification', 'admin.platform']);
                Route::post('/orders/{order}/refund', [AdminAiLabCreditController::class, 'refundOrder'])
                    ->middleware(['admin.permission:ai_lab.credit_manage', 'admin.recent_verification', 'admin.platform']);

                Route::get('/accounts', [AdminAiLabCreditController::class, 'accounts'])
                    ->middleware('admin.permission:ai_lab.credit_view');
                Route::post('/accounts/{account}/adjust', [AdminAiLabCreditController::class, 'adjust'])
                    ->middleware(['admin.permission:ai_lab.credit_manage', 'admin.recent_verification', 'admin.platform']);
                Route::post('/allocations', [AdminAiLabCreditController::class, 'allocate'])
                    ->middleware(['admin.permission:ai_lab.credit_purchase', 'admin.recent_verification', 'throttle:20,1']);
                Route::get('/ledger', [AdminAiLabCreditController::class, 'ledger'])
                    ->middleware('admin.permission:ai_lab.credit_view');
                Route::get('/stores', [AdminAiLabCreditController::class, 'stores'])
                    ->middleware('admin.permission:ai_lab.credit_purchase');
            });
        });
    });
});
