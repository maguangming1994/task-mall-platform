<?php

use App\Modules\Assets\Services\WalletWithdrawalService;
use App\Modules\Calendar\Services\CalendarReminderService;
use App\Modules\CardKey\Console\ExpireStockoutCardKeyOrders;
use App\Modules\Circle\Services\CircleAutoPinService;
use App\Modules\Course\Services\CoursePackageEnrollmentService;
use App\Modules\Cps\Services\CpsService;
use App\Modules\Cps\Services\CpsSettingsService;
use App\Modules\Exam\Services\ExamTakingService;
use App\Modules\Fulfillment\Services\FulfillmentService;
use App\Modules\Growth\Services\MealDrawService;
use App\Modules\Notification\Services\NotificationBusinessEventService;
use App\Modules\Notification\Services\NotificationService;
use App\Modules\Operations\Models\DeploymentRelease;
use App\Modules\Operations\Services\ProductionReadinessService;
use App\Modules\Operations\Services\ReleaseControlService;
use App\Modules\Operations\Services\ResilienceService;
use App\Modules\Operations\Services\UatService;
use App\Modules\Privacy\Services\AccountCancellationService;
use App\Modules\Privacy\Services\DataDeletionService;
use App\Modules\Refund\Console\RetrySystemRefunds;
use App\Modules\Refund\Services\ExchangeService;
use App\Modules\Refund\Services\RefundService;
use App\Modules\Robot\Services\RobotForwardDispatchService;
use App\Modules\Robot\Services\RobotMessageService;
use App\Modules\Robot\Services\RobotMomentDispatchService;
use App\Modules\Robot\Services\RobotOrderBotService;
use App\Modules\Robot\Services\RobotPostBotService;
use App\Modules\Saobei\Services\SaobeiPaymentSettingsService;
use App\Modules\Saobei\Services\SaobeiSplitPlanService;
use App\Modules\SecondHand\Http\Controllers\SecondHandRefundController;
use App\Modules\Supplier\PurchaseWebhook;
use App\Modules\Supplier\SupplierReconciliation;
use App\Modules\Talent\Services\TalentLevelService;
use App\Modules\Task\Models\TaskSubmission;
use App\Modules\Task\Services\BatchDeadlineReminder;
use App\Modules\Task\Services\TaskAppealService;
use App\Modules\Task\Services\TaskClaimService;
use App\Modules\Task\Services\TaskDefinitionService;
use App\Modules\Task\Services\TaskRewardDeliveryService;
use App\Modules\Yunlaba\Services\YunlabaPushService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('calendar:send-reminders', function (CalendarReminderService $service) {
    $service->dispatchDue();
});
Schedule::call(fn () => app(MealDrawService::class)->drawDue())->name('meal-draws')->everyMinute()->withoutOverlapping(5);

Schedule::command('calendar:send-reminders')->everyMinute()->withoutOverlapping(5);

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('privacy:process-cancellations', function (AccountCancellationService $service) {
    $this->info('Processed cancellations: '.$service->processDue());
})->purpose('Recheck and execute account cancellations whose cooling-off period ended');

Artisan::command('privacy:replay-deletions', function (DataDeletionService $service) {
    $this->info('Replayed deletion manifests: '.$service->replayManifests());
})->purpose('Reapply effective deletion manifests after restore or recovery');

Artisan::command('production:readiness {--json} {--strict}', function (ProductionReadinessService $service) {
    $result = $service->evaluate();
    if ($this->option('json')) {
        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    } else {
        $this->table(['检查项', '状态', '待办'], array_map(fn (array $item) => [
            $item['label'], $item['ready'] ? '通过' : '未通过', $item['action'] ?? '-',
        ], $result['checks']));
        $this->info("通过 {$result['summary']['passed']}/{$result['summary']['total']}");
    }
    if ($this->option('strict') && ! $result['ready']) {
        return self::FAILURE;
    }

    return self::SUCCESS;
})->purpose('Evaluate production credentials, providers, security and compliance readiness without exposing secrets');

Artisan::command('tasks:activate-scheduled', function (TaskDefinitionService $service) {
    $this->info('Activated scheduled tasks: '.$service->activateScheduled());
})->purpose('Publish task versions whose configured start time has arrived');

Artisan::command('tasks:remind-batch-deadlines', function (BatchDeadlineReminder $reminders, NotificationBusinessEventService $events) {
    $reminders->run($events);
})->purpose('Remind users about batch claims due within the next hour');

Artisan::command('tasks:expire-claims', function (TaskClaimService $service) {
    $this->info('Expired task claims: '.$service->expireDue());
})->purpose('Expire unfinished task claims and release their reward reservations');

Artisan::command('tasks:remind-overdue-reviews', function () {
    $count = TaskSubmission::query()->whereIn('status', ['submitted', 'reviewing'])
        ->where('review_due_at', '<=', now())->whereNull('review_reminded_at')
        ->update(['review_reminded_at' => now(), 'updated_at' => now()]);
    $this->info('Marked overdue task review reminders: '.$count);
})->purpose('Mark overdue task reviews for reminder without automatically approving them');

Artisan::command('tasks:retry-reward-deliveries {--limit=100}', function (TaskRewardDeliveryService $service) {
    $this->info('Retried task reward deliveries: '.$service->retryDue((int) $this->option('limit')));
})->purpose('Retry independently failed task reward components');

Artisan::command('tasks:reconcile-growth-credit {--limit=100}', function (TalentLevelService $service) {
    $this->info('Reconciled task growth credits: '.$service->reconcileDue((int) $this->option('limit')));
})->purpose('Re-apply idempotent growth credit to approved claims whose credit was missed');

Artisan::command('exam:expire-attempts {--limit=500}', function (ExamTakingService $service) {
    $this->info('Expired exam attempts: '.$service->expireStaleAttempts((int) $this->option('limit')));
})->purpose('Settle in-progress exam attempts whose time limit has passed');

Artisan::command('courses:expire-pending-enrollments {--ttl=30}', function (CoursePackageEnrollmentService $service) {
    $this->info('Expired pending package enrollments: '.$service->expireStalePending((int) $this->option('ttl')));
})->purpose('Cancel stale pending package enrollments with no in-flight payment');

Artisan::command('tasks:expire-appeal-windows', function (TaskAppealService $service) {
    $this->info('Finalized rejected claims after appeal window: '.$service->expireWindows());
})->purpose('Release task slots and reward reservations after the appeal deadline');

Artisan::command('talent:settle-levels', function (TalentLevelService $service) {
    $this->info('Reconciled talent profiles: '.$service->reconcileAll());
})->purpose('Recalculate talent growth scores and upgrade levels without downgrading');

Artisan::command('after-sales:close-expired {--limit=100}', function (RefundService $refunds, ExchangeService $exchanges) {
    $limit = (int) $this->option('limit');
    $this->info('Closed expired refunds: '.$refunds->closeExpiredReturns($limit));
    $this->info('Closed expired exchanges: '.$exchanges->closeExpired($limit));
})->purpose('Close return and exchange requests whose user logistics deadline expired');

Artisan::command('orders:auto-complete {--limit=100}', function (FulfillmentService $service) {
    $this->info('Auto completed orders: '.$service->completeDueAuto((int) $this->option('limit')));
})->purpose('Complete delivered orders whose auto confirmation deadline has passed');

Artisan::command('refunds:sync-provider {--limit=100}', function (RefundService $service) {
    $this->info('Synced provider refunds: '.$service->syncPendingProviderRefunds((int) $this->option('limit')));
})->purpose('Query processing WeChat refunds and apply authoritative provider states');

Artisan::command('refunds:retry-system {--limit=50}', function (RetrySystemRefunds $retrySystemRefunds) {
    $this->info('Retried system refunds: '.$retrySystemRefunds->handle((int) $this->option('limit')));
})->purpose('Retry non-order system refunds whose external provider submission is still pending');

Artisan::command('second-hand:auto-approve-refunds {--limit=100}', function (SecondHandRefundController $controller) {
    $this->info('Auto-approved second-hand refunds: '.$controller->autoApproveExpired((int) $this->option('limit')));
})->purpose('Auto approve second-hand refunds whose seller response deadline expired');

Artisan::command('withdrawals:sync-payouts {--limit=100}', function (WalletWithdrawalService $service) {
    $this->info('Synced wallet payouts: '.$service->syncPending((int) $this->option('limit')));
})->purpose('Query processing wallet payouts and apply authoritative provider states');

Artisan::command('card-key:expire-stockout-orders {--limit=50} {--hours=2}', function (ExpireStockoutCardKeyOrders $stockout) {
    $this->info('Refunded stockout card key orders: '.$stockout->handle((int) $this->option('limit'), (int) $this->option('hours')));
})->purpose('Refund pending card key orders that stayed out of stock beyond the deadline');

Artisan::command('notifications:deliver {--limit=100}', function (NotificationService $service) {
    $this->info('Delivered notifications: '.$service->deliverPending((int) $this->option('limit')));
})->purpose('Deliver due external notification channel jobs with retry policy');

Artisan::command('notifications:dispatch-business-events {--limit=100}', function (NotificationBusinessEventService $service) {
    $this->info('Dispatched business notification events: '.$service->processPending((int) $this->option('limit')));
})->purpose('Turn committed task, order and post state events into configured notifications');

Artisan::command('notifications:run-campaigns {--limit=10}', function (NotificationService $service) {
    $this->info('Processed campaigns: '.$service->runCampaigns((int) $this->option('limit')));
})->purpose('Generate subscribed marketing notifications for due campaigns');

Artisan::command('system:consistency-audit {--json} {--strict}', function (ResilienceService $service) {
    $result = $service->consistencyAudit();
    $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

    return $this->option('strict') && ! $result['healthy'] ? self::FAILURE : self::SUCCESS;
})->purpose('Audit inventory, asset, refund and notification invariants without mutating business data');

Artisan::command('system:recovery-drill {--strict}', function (ResilienceService $service) {
    $result = $service->recoveryDrill();
    $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

    return $this->option('strict') && ! $result['successful'] ? self::FAILURE : self::SUCCESS;
})->purpose('Run reversible database, cache and storage recovery probes');

Artisan::command('uat:run {--release=local} {--automated-suite=passed} {--external-channels} {--real-device} {--json} {--strict}', function (UatService $service) {
    $run = $service->run((string) $this->option('release'), (string) $this->option('automated-suite'), (bool) $this->option('external-channels'), (bool) $this->option('real-device'));
    $result = ['id' => $run->public_id, 'release_version' => $run->release_version, 'status' => $run->status, 'summary' => $run->summary, 'report_hash' => $run->report_hash, 'cases' => $run->cases->map->only(['case_code', 'scope', 'status', 'evidence'])->all()];
    $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

    return $this->option('strict') && $run->status === 'failed' ? self::FAILURE : self::SUCCESS;
})->purpose('Record an immutable local or real-channel UAT evidence report');

Artisan::command('release:register {version} {commit_sha} {artifact_hash} {configuration_hash}', function (ReleaseControlService $service) {
    $release = $service->registerRelease((string) $this->argument('version'), (string) $this->argument('commit_sha'), (string) $this->argument('artifact_hash'), (string) $this->argument('configuration_hash'));
    $this->line(json_encode(['id' => $release->public_id, 'version' => $release->release_version, 'status' => $release->status], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
})->purpose('Register immutable release, artifact and configuration digests before deployment');

Artisan::command('release:transition {release} {action} {--percentage=0} {--reason=} {--evidence-hash=}', function (ReleaseControlService $service) {
    $release = DeploymentRelease::query()->where('public_id', $this->argument('release'))->orWhere('release_version', $this->argument('release'))->firstOrFail();
    $updated = $service->transition($release, (string) $this->argument('action'), (int) $this->option('percentage'), (string) $this->option('reason'), (string) $this->option('evidence-hash'));
    $this->line(json_encode(['id' => $updated->public_id, 'status' => $updated->status, 'rollout_percentage' => $updated->rollout_percentage], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
})->purpose('Record canary, completion or rollback after an authorized external deployment action');

Artisan::command('robot:forward-posts {--limit=20} {--config=}', function (RobotForwardDispatchService $service) {
    $result = $service->dispatchDue($this->option('config'), (int) $this->option('limit'));
    $this->info('Scanned forward configs: '.$result['configs'].', dispatched messages: '.$result['dispatched']);
})->purpose('Aggregate new community posts and forward them to XP robot groups');

Artisan::command('robot:forward-moments {--limit=20} {--config=}', function (RobotMomentDispatchService $service) {
    $result = $service->dispatchDue($this->option('config'), (int) $this->option('limit'));
    $this->info('Scanned moment configs: '.$result['configs'].', dispatched moments: '.$result['dispatched']);
})->purpose('Aggregate new community posts and forward them to personal WeChat moments');

Artisan::command('robot:post-bots {--limit=20} {--bot=}', function (RobotPostBotService $service) {
    $result = $service->dispatchDue($this->option('bot'), (int) $this->option('limit'));
    $this->info('Checked post bots: '.$result['checked'].', published: '.$result['posted']);
})->purpose('Publish scheduled community posts from robot post bots');

Artisan::command('robot:dispatch-scheduled {--limit=50}', function (RobotMessageService $messages) {
    $count = $messages->dispatchDue((int) $this->option('limit'));
    $this->info('Dispatched scheduled XP robot messages: '.$count);
})->purpose('Dispatch due scheduled XP robot group messages to the XP provider');

Artisan::command('robot:order-bots {--limit=20} {--bot=}', function (RobotOrderBotService $service) {
    $result = $service->dispatchExternal($this->option('bot'), (int) $this->option('limit'));
    $this->info('Checked order bots: '.$result['bots'].', dispatched messages: '.$result['dispatched']);
})->purpose('Poll external order databases and forward new orders to XP robot groups');

Artisan::command('yunlaba:retry-pushes {--limit=50}', function (YunlabaPushService $service) {
    $count = $service->retryDue((int) $this->option('limit'));
    $this->info('Dispatched due Yunlaba pushes: '.$count);
})->purpose('Retry due Yunlaba pushes with their original idempotency keys');

Artisan::command('payments:saobei-split-retry {--limit=50}', function (SaobeiSplitPlanService $splits) {
    $count = $splits->retryDue();
    $this->info('Retried Saobei split plans: '.$count);
})->purpose('Retry frozen or pending Saobei CBK split plans');

Artisan::command('payments:saobei-split-scan {--limit=50}', function (SaobeiSplitPlanService $splits) {
    $count = $splits->scanCompletedBusinesses();
    $this->info('Settled Saobei split plans whose business completed: '.$count);
})->purpose('Settle Saobei split plans after business completion');

Artisan::command('saobei:test-connection', function (SaobeiPaymentSettingsService $settings) {
    $settings->testSignature();
    $this->info('Saobei connection OK.');
})->purpose('Test Saobei configuration connectivity');

Artisan::command('cps:sync-orders {--days=1}', function (CpsService $service, CpsSettingsService $settings) {
    $effective = $settings->effective();
    $params = array_filter([
        'promotion_id' => $effective['promotion_id'],
        'start_time' => now()->subDays((int) $this->option('days'))->toDateTimeString(),
        'end_time' => now()->toDateTimeString(),
    ], static fn ($value) => $value !== null && $value !== '');
    $this->info('Synced CPS orders: '.$service->syncOrders($params));
})->purpose('Incrementally sync CPS orders from Yunzhan with rate limiting');

Artisan::command('cps:sync-settlements {--days=30}', function (CpsService $service, CpsSettingsService $settings) {
    $effective = $settings->effective();
    $params = array_filter([
        'promotion_id' => $effective['promotion_id'],
        'start_time' => now()->subDays((int) $this->option('days'))->toDateTimeString(),
        'end_time' => now()->toDateTimeString(),
    ], static fn ($value) => $value !== null && $value !== '');
    $this->info('Synced CPS settlements: '.$service->syncSettlements($params));
})->purpose('Sync CPS settlement bills from Yunzhan');

Schedule::command('cps:sync-orders --days=1')->everyTenMinutes()->withoutOverlapping();
Schedule::command('cps:sync-settlements --days=30')->hourly()->withoutOverlapping();

Schedule::command('privacy:process-cancellations')->hourly()->withoutOverlapping();
Schedule::command('privacy:replay-deletions')->dailyAt('03:30')->withoutOverlapping();
Schedule::command('tasks:activate-scheduled')->everyMinute()->withoutOverlapping();
Schedule::command('assets:expire')->dailyAt('00:10')->withoutOverlapping();
Schedule::command('tasks:expire-claims')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('tasks:remind-batch-deadlines')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('tasks:remind-overdue-reviews')->everyTenMinutes()->withoutOverlapping();
Schedule::command('tasks:retry-reward-deliveries')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('tasks:reconcile-growth-credit --limit=100')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('courses:expire-pending-enrollments --ttl=30')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('tasks:expire-appeal-windows')->hourly()->withoutOverlapping();
Schedule::command('exam:expire-attempts --limit=500')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('talent:settle-levels')->dailyAt('00:20')->withoutOverlapping();
Schedule::command('payments:sync-pending --limit=100')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('payments:saobei-split-retry --limit=50')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('payments:saobei-split-scan --limit=50')->everyTenMinutes()->withoutOverlapping();
Schedule::command('orders:close-expired-payments --limit=100')->everyMinute()->withoutOverlapping();
Schedule::command('orders:auto-complete --limit=100')->everyTenMinutes()->withoutOverlapping();
Schedule::command('express-pickup:expire-orders --limit=100')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('express-pickup:retry-prints --limit=50')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('store:retry-prints --limit=50')->everyTenMinutes()->withoutOverlapping();
Schedule::command('dealer:retry-prints --limit=50')->everyTenMinutes()->withoutOverlapping();
Schedule::command('growth:scan-first-cash-orders --limit=500')->everyTenMinutes()->withoutOverlapping();
Schedule::command('after-sales:close-expired --limit=500')->hourly()->withoutOverlapping();
Schedule::command('refunds:sync-provider --limit=100')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('refunds:retry-system --limit=50')->everyTenMinutes()->withoutOverlapping();
Schedule::command('second-hand:auto-approve-refunds --limit=100')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('community:expire-promotions')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('withdrawals:sync-payouts --limit=100')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('notifications:dispatch-business-events --limit=500')->everyMinute()->withoutOverlapping();
Schedule::command('notifications:deliver --limit=500')->everyMinute()->withoutOverlapping();
Schedule::command('card-key:expire-stockout-orders --limit=50')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('notifications:run-campaigns --limit=20')->everyMinute()->withoutOverlapping();
Schedule::command('robot:dispatch-scheduled --limit=50')->everyMinute()->withoutOverlapping();
Schedule::command('robot:forward-posts --limit=20')->everyMinute()->withoutOverlapping();
Schedule::command('robot:forward-moments --limit=20')->everyMinute()->withoutOverlapping();
Schedule::command('robot:post-bots --limit=20')->everyMinute()->withoutOverlapping();
Schedule::command('robot:order-bots --limit=20')->everyTenSeconds()->withoutOverlapping();
Schedule::command('yunlaba:retry-pushes --limit=50')->everyMinute()->withoutOverlapping();
Schedule::command('yunlaba:reconcile-deliveries --hours=6 --limit=200')->everyTenMinutes()->withoutOverlapping();
Schedule::command('system:consistency-audit --strict')->dailyAt('04:10')->withoutOverlapping();

Artisan::command('community:auto-pin-circle-posts', function (CircleAutoPinService $service) {
    $result = $service->run();
    $this->info('Scanned circles: '.$result['scanned'].', auto pinned posts: '.$result['pinned']);
})->purpose('Auto pin the top-liked post in circles without an active pinned post');

Schedule::command('community:auto-pin-circle-posts')->dailyAt('04:20')->withoutOverlapping();

Artisan::command('supplier:push {--retry=}', function (PurchaseWebhook $hooks) {
    $retry = $this->option('retry');
    $this->info('Delivered '.$hooks->dispatch($retry === null ? null : (int) $retry));
});
Schedule::command('supplier:push')->everyMinute()->withoutOverlapping();

Artisan::command('supplier:reconcile', function (SupplierReconciliation $service) {
    $issues = $service->check();
    $this->line(json_encode($issues, JSON_THROW_ON_ERROR));

    return array_sum($issues) > 0 ? 1 : 0;
})->purpose('Read-only supplier ledger, deposit and delivery checks');
