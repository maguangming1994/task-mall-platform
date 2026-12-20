<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Admin\Services\AdminNavigationService;
use App\Modules\AiLab\Exceptions\AiLabException;
use App\Modules\AiLab\Jobs\SubmitAiLabTaskJob;
use App\Modules\AiLab\Models\AiLabCreditAccount;
use App\Modules\AiLab\Models\AiLabCreditLedger;
use App\Modules\AiLab\Models\AiLabCreditOrder;
use App\Modules\AiLab\Models\AiLabQuota;
use App\Modules\AiLab\Models\AiLabUsageLedger;
use App\Modules\AiLab\Services\AiLabCreditOrderService;
use App\Modules\AiLab\Services\AiLabCreditService;
use App\Modules\AiLab\Services\AiLabPresenter;
use App\Modules\AiLab\Services\AiLabTaskService;
use App\Modules\AiLab\Services\Providers\ProviderFactory;
use App\Modules\AiLab\Support\AiLabErrorCode;
use App\Modules\Assets\Services\AssetLedgerService;
use App\Modules\Store\Models\Store;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AiLabFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_unconfigured_capability_is_rejected_without_task_or_quota(): void
    {
        config([
            'services.ai.providers.primary' => ['base_url' => '', 'api_key' => '', 'model' => ''],
            'services.ai.providers.fallback' => ['base_url' => '', 'api_key' => '', 'model' => ''],
        ]);

        $user = User::factory()->create();

        try {
            app(AiLabTaskService::class)->create('user', $user->id, $user->id, null, null, 'copy', [
                'template_code' => 'store_product',
                'topic' => '招牌鸡腿煎蛋饭',
            ]);
            $this->fail('未配置时不应创建任务。');
        } catch (AiLabException $exception) {
            $this->assertSame(AiLabErrorCode::NOT_CONFIGURED, $exception->errorCode);
            $this->assertSame(503, $exception->status);
        }

        $this->assertDatabaseCount('ai_lab_tasks', 0);
        $this->assertDatabaseCount('ai_lab_quotas', 0);
    }

    public function test_copy_task_succeeds_and_records_quota_and_review(): void
    {
        config([
            'services.ai.providers.primary' => [
                'base_url' => 'https://ai.test',
                'api_key' => 'sk-test',
                'model' => 'test-chat',
            ],
            'services.ai.providers.fallback' => ['base_url' => '', 'api_key' => '', 'model' => ''],
            'services.ai.scenes.ai_lab_copy.daily_calls' => 1000,
        ]);
        Http::fake([
            'https://ai.test/*' => Http::response([
                'choices' => [['message' => ['content' => "刚出锅的鸡腿饭，酱香入味。\n煎蛋流心，一口满足。"]]],
                'usage' => ['prompt_tokens' => 30, 'completion_tokens' => 20],
            ], 200),
        ]);

        $user = User::factory()->create();
        $task = app(AiLabTaskService::class)->create('user', $user->id, $user->id, null, null, 'copy', [
            'template_code' => 'store_product',
            'topic' => '招牌鸡腿煎蛋饭',
        ]);

        $this->assertSame('succeeded', $task->status);
        $this->assertSame('approved', $task->review_status);
        $this->assertStringContainsString('鸡腿饭', (string) $task->result_payload['content']);
        $this->assertTrue($task->ai_generated);

        $quota = AiLabQuota::query()->where('scope_type', 'user')->where('scope_id', $user->id)->firstOrFail();
        $this->assertSame(1, $quota->used_units);
        $this->assertSame(0, $quota->reserved_units);

        $types = AiLabUsageLedger::query()->where('scope_id', $user->id)->pluck('type')->all();
        $this->assertContains('reserve', $types);
        $this->assertContains('consume', $types);
        $this->assertDatabaseHas('ai_call_logs', ['call_id' => $task->result_payload['call_id']]);
    }

    public function test_video_failure_returns_reserved_credits_once_after_free_quota_is_exhausted(): void
    {
        Queue::fake();
        config([
            'services.ai_lab.providers.video.base_url' => 'https://video.test',
            'services.ai_lab.providers.video.api_key' => 'fixture',
            'services.ai_lab.providers.video.model' => 'wan2.5-i2v-preview',
        ]);
        $user = User::factory()->create();
        AiLabQuota::create([
            'scope_type' => 'user', 'scope_id' => $user->id, 'capability' => 'video',
            'period' => now()->format('Y-m'), 'monthly_limit' => 1, 'used_units' => 1,
        ]);
        $tasks = app(AiLabTaskService::class);
        $create = fn () => $tasks->create('user', $user->id, $user->id, null, null, 'video', [
            'template_code' => 'dish_preview', 'topic' => '午餐',
            'image_url' => 'https://img.test/dish.jpg', 'resolution' => '480P', 'duration' => 10,
        ]);
        try {
            $create();
            $this->fail('创作点不足不应进入队列');
        } catch (AiLabException $error) {
            $this->assertSame(AiLabErrorCode::CREDITS_EXHAUSTED, $error->errorCode);
        }
        $credits = app(AiLabCreditService::class);
        $account = $credits->account('user', $user->id);
        $credits->adjust($account, 10000, 1, '测试额度');
        $task = $create();
        $presenter = app(AiLabPresenter::class);
        $this->assertFalse($presenter->task($task, true)['billing_refunded']);
        $this->assertGreaterThan(0, $task->credit_units);
        $this->assertSame($task->credit_units, $account->fresh()->reserved_units);
        $tasks->markFailed($task, 'TEST', '测试失败');
        $tasks->markFailed($task->fresh(), 'TEST', '重复通知');
        $this->assertTrue($presenter->task($task->fresh(), true)['billing_refunded']);
        $this->assertSame(0, $account->fresh()->reserved_units);
        $this->assertSame(10000, $account->fresh()->balance);
        $this->assertSame(1, AiLabCreditLedger::where('task_id', $task->id)->where('type', 'refund')->count());
    }

    public function test_video_payload_matches_dashscope_contract(): void
    {
        config([
            'services.ai_lab.providers.video.base_url' => 'https://video.test',
            'services.ai_lab.providers.video.api_key' => 'sk-video',
            'services.ai_lab.providers.video.model' => 'wan2.5-i2v-preview',
        ]);
        Queue::fake();

        $user = User::factory()->create();
        $task = app(AiLabTaskService::class)->create('user', $user->id, $user->id, null, null, 'video', [
            'template_code' => 'dish_preview',
            'topic' => '招牌鸡腿煎蛋饭',
            'image_url' => 'https://img.test/dish.jpg',
            'resolution' => '480P',
            'duration' => 10,
        ]);

        $this->assertSame('queued', $task->status);
        $this->assertSame(1, (int) AiLabQuota::query()->where('scope_id', $user->id)->value('reserved_units'));

        Http::fake([
            'https://video.test/*' => Http::response([
                'request_id' => 'req-video-1',
                'output' => ['task_id' => 'vid-1', 'task_status' => 'PENDING'],
            ], 200),
        ]);

        (new SubmitAiLabTaskJob($task->id))->handle(app(AiLabTaskService::class), app(ProviderFactory::class));

        Http::assertSent(function ($request) {
            return $request->url() === 'https://video.test/api/v1/services/aigc/video-generation/video-synthesis'
                && $request->hasHeader('X-DashScope-Async', 'enable')
                && $request['model'] === 'wan2.5-i2v-preview'
                && $request['input']['img_url'] === 'https://img.test/dish.jpg'
                && $request['parameters']['resolution'] === '480P'
                && $request['parameters']['duration'] === 10
                && ! isset($request['parameters']['aspect_ratio']);
        });

        $this->assertSame('vid-1', $task->fresh()->provider_task_id);
    }

    public function test_store_uses_credits_after_free_quota_and_consumes_on_success(): void
    {
        config([
            'services.ai.providers.primary' => [
                'base_url' => 'https://ai.test',
                'api_key' => 'sk-test',
                'model' => 'test-chat',
            ],
            'services.ai.providers.fallback' => ['base_url' => '', 'api_key' => '', 'model' => ''],
            'services.ai.scenes.ai_lab_copy.daily_calls' => 1000,
        ]);
        Http::fake([
            'https://ai.test/*' => Http::response([
                'choices' => [['message' => ['content' => '门店优惠文案，欢迎到店。']]],
                'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 10],
            ], 200),
        ]);

        $storeId = 9001;
        AiLabQuota::query()->create([
            'scope_type' => 'store',
            'scope_id' => $storeId,
            'capability' => 'copy',
            'period' => now()->format('Y-m'),
            'monthly_limit' => 1,
            'used_units' => 1,
        ]);

        $credits = app(AiLabCreditService::class);
        $account = $credits->account('store', $storeId);
        $credits->adjust($account, 100, 1, '测试充值');

        $task = app(AiLabTaskService::class)->create('store', $storeId, null, $storeId, null, 'copy', [
            'template_code' => 'store_product',
            'topic' => '门店招牌套餐',
        ]);

        $this->assertSame('credit', $task->billing_mode);
        $this->assertSame(1, $task->credit_units);
        $this->assertSame('succeeded', $task->status);

        $account->refresh();
        $this->assertSame(99, $account->balance);
        $this->assertSame(0, $account->reserved_units);
        $this->assertSame(1, $account->total_consumed);
        $this->assertDatabaseHas('ai_lab_credit_ledger', [
            'account_id' => $account->id,
            'type' => 'consume',
            'task_id' => $task->id,
        ]);
    }

    public function test_store_without_free_quota_or_credits_is_rejected(): void
    {
        config([
            'services.ai.providers.primary' => [
                'base_url' => 'https://ai.test',
                'api_key' => 'sk-test',
                'model' => 'test-chat',
            ],
            'services.ai.providers.fallback' => ['base_url' => '', 'api_key' => '', 'model' => ''],
        ]);

        $storeId = 9002;
        AiLabQuota::query()->create([
            'scope_type' => 'store',
            'scope_id' => $storeId,
            'capability' => 'copy',
            'period' => now()->format('Y-m'),
            'monthly_limit' => 0,
        ]);

        try {
            app(AiLabTaskService::class)->create('store', $storeId, null, $storeId, null, 'copy', [
                'template_code' => 'store_product',
                'topic' => '门店招牌套餐',
            ]);
            $this->fail('免费额度和创作点都不足时不应创建任务。');
        } catch (AiLabException $exception) {
            $this->assertSame(AiLabErrorCode::CREDITS_EXHAUSTED, $exception->errorCode);
            $this->assertSame(402, $exception->status);
        }

        $this->assertDatabaseCount('ai_lab_tasks', 0);
    }

    public function test_credit_order_is_credited_once(): void
    {
        $admin = AdminUser::query()->create([
            'account' => 'credit-agent',
            'display_name' => 'Credit Agent',
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);

        $orders = app(AiLabCreditOrderService::class);
        $order = $orders->createOrder('agent', (int) $admin->id, 'starter', 'agent-order-1');

        $this->assertSame(AiLabCreditOrder::STATUS_PENDING, $order->status);

        $credited = app(AiLabCreditService::class)->creditPurchase($order, (int) $admin->id);
        $this->assertSame(AiLabCreditOrder::STATUS_CREDITED, $credited->status);

        $account = AiLabCreditAccount::query()
            ->where('scope_type', 'agent')
            ->where('scope_id', $admin->id)
            ->firstOrFail();
        $this->assertSame(1000, $account->balance);
        $this->assertSame(1000, $account->total_purchased);
        $this->assertSame(1, AiLabCreditLedger::query()->where('type', 'purchase')->count());

        app(AiLabCreditService::class)->creditPurchase($order->fresh(), (int) $admin->id);

        $this->assertSame(1000, $account->fresh()->balance);
        $this->assertSame(1, AiLabCreditLedger::query()->where('type', 'purchase')->count());
    }

    public function test_agent_allocates_credits_to_store(): void
    {
        $owner = User::query()->create([
            'phone' => '13800009999',
            'nickname' => 'Store Owner',
            'status' => 'active',
        ]);
        $store = Store::query()->create([
            'owner_user_id' => $owner->id,
            'name' => '测试门店',
            'contact_phone' => '13800009999',
            'status' => Store::STATUS_ACTIVE,
        ]);
        $agent = AdminUser::query()->create([
            'account' => 'allocate-agent',
            'display_name' => 'Allocate Agent',
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);

        $credits = app(AiLabCreditService::class);
        $credits->adjust($credits->account('agent', (int) $agent->id), 100, (int) $agent->id, '测试充值');

        $allocation = $credits->allocate((int) $agent->id, (int) $store->id, 40, (int) $agent->id, 'allocate-test-1');

        $this->assertSame(40, $allocation->units);
        $this->assertSame(60, $credits->account('agent', (int) $agent->id)->balance);
        $this->assertSame(40, $credits->account('store', (int) $store->id)->balance);
        $this->assertDatabaseHas('ai_lab_credit_ledger', ['allocation_id' => $allocation->id, 'type' => 'allocate_out', 'units' => -40]);
        $this->assertDatabaseHas('ai_lab_credit_ledger', ['allocation_id' => $allocation->id, 'type' => 'allocate_in', 'units' => 40]);
    }

    public function test_user_uses_credits_after_free_quota(): void
    {
        config([
            'services.ai.providers.primary' => [
                'base_url' => 'https://ai.test',
                'api_key' => 'sk-test',
                'model' => 'test-chat',
            ],
            'services.ai.providers.fallback' => ['base_url' => '', 'api_key' => '', 'model' => ''],
            'services.ai.scenes.ai_lab_copy.daily_calls' => 1000,
        ]);
        Http::fake([
            'https://ai.test/*' => Http::response([
                'choices' => [['message' => ['content' => '校园活动文案。']]],
                'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 10],
            ], 200),
        ]);

        $user = User::query()->create([
            'phone' => '13800006666',
            'nickname' => 'Student User',
            'status' => 'active',
        ]);

        AiLabQuota::query()->create([
            'scope_type' => 'user',
            'scope_id' => $user->id,
            'capability' => 'copy',
            'period' => now()->format('Y-m'),
            'monthly_limit' => 1,
            'used_units' => 1,
        ]);

        $credits = app(AiLabCreditService::class);
        $account = $credits->account('user', (int) $user->id);
        $credits->adjust($account, 100, 1, '测试充值');

        $task = app(AiLabTaskService::class)->create('user', (int) $user->id, null, null, null, 'copy', [
            'template_code' => 'campus_note',
            'topic' => '校园社团招新',
        ]);

        $this->assertSame('credit', $task->billing_mode);
        $this->assertSame(1, $task->credit_units);
        $this->assertSame('succeeded', $task->status);
        $this->assertSame(99, $account->fresh()->balance);
    }

    public function test_user_purchases_credits_with_wallet_once(): void
    {
        $user = User::query()->create([
            'phone' => '13800008888',
            'nickname' => 'Credit User',
            'status' => 'active',
        ]);

        $assets = app(AssetLedgerService::class);
        $assets->changeWallet($user, 15000, '测试充值', 'user-wallet-fund-1');

        $orders = app(AiLabCreditOrderService::class);
        $order = $orders->purchaseWithWallet($user, 'starter', 'user-order-1');

        $this->assertSame(AiLabCreditOrder::STATUS_CREDITED, $order->status);
        $this->assertSame('user', $order->buyer_scope_type);
        $this->assertSame('wallet', $order->payment_method);
        $this->assertSame(5000, $assets->account($user)->wallet_available_cents);

        $account = app(AiLabCreditService::class)->account('user', (int) $user->id);
        $this->assertSame(1000, $account->balance);

        $orders->purchaseWithWallet($user, 'starter', 'user-order-1');

        $this->assertSame(5000, $assets->account($user)->wallet_available_cents);
        $this->assertSame(1000, $account->fresh()->balance);
        $this->assertSame(1, AiLabCreditLedger::query()->where('type', 'purchase')->where('scope_type', 'user')->count());
    }

    public function test_user_purchase_rejects_insufficient_wallet(): void
    {
        $user = User::query()->create([
            'phone' => '13800007777',
            'nickname' => 'No Wallet User',
            'status' => 'active',
        ]);

        try {
            app(AiLabCreditOrderService::class)->purchaseWithWallet($user, 'starter', 'user-order-no-wallet');
            $this->fail('钱包余额不足时不应创建已入账订单。');
        } catch (AiLabException $exception) {
            $this->assertSame(AiLabErrorCode::WALLET_INSUFFICIENT, $exception->errorCode);
            $this->assertSame(402, $exception->status);
        }

        $this->assertSame(0, AiLabCreditOrder::query()->where('buyer_scope_type', 'user')->count());
    }

    public function test_user_credit_refund_returns_wallet_balance(): void
    {
        $user = User::query()->create([
            'phone' => '13800006666',
            'nickname' => 'Refund User',
            'status' => 'active',
        ]);
        $admin = AdminUser::query()->create([
            'account' => 'credit-refund-admin',
            'display_name' => 'Credit Refund Admin',
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);

        $assets = app(AssetLedgerService::class);
        $assets->changeWallet($user, 15000, '测试充值', 'user-wallet-fund-refund');
        $order = app(AiLabCreditOrderService::class)->purchaseWithWallet($user, 'starter', 'user-order-refund');
        $this->assertSame(5000, $assets->account($user)->wallet_available_cents);

        $refunded = app(AiLabCreditService::class)->refundOrder($order, (int) $admin->id, '用户申请退款');

        $this->assertSame(AiLabCreditOrder::STATUS_REFUNDED, $refunded->status);
        $this->assertSame(15000, $assets->account($user)->wallet_available_cents);
        $this->assertSame(0, app(AiLabCreditService::class)->account('user', (int) $user->id)->balance);
    }

    public function test_credit_order_idempotency_key_is_scoped_to_buyer(): void
    {
        $first = AdminUser::query()->create([
            'account' => 'credit-scope-1',
            'display_name' => 'Credit Scope 1',
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
        $second = AdminUser::query()->create([
            'account' => 'credit-scope-2',
            'display_name' => 'Credit Scope 2',
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);

        $orders = app(AiLabCreditOrderService::class);
        $firstOrder = $orders->createOrder('agent', (int) $first->id, 'starter', 'shared-key');
        $secondOrder = $orders->createOrder('agent', (int) $second->id, 'starter', 'shared-key');

        $this->assertNotSame($firstOrder->id, $secondOrder->id);
        $this->assertSame(2, AiLabCreditOrder::query()->count());
        $this->assertSame($firstOrder->id, $orders->createOrder('agent', (int) $first->id, 'starter', 'shared-key')->id);
    }

    public function test_admin_navigation_contains_ai_lab_entries(): void
    {
        $admin = AdminUser::query()->create([
            'account' => 'ai-lab-admin',
            'display_name' => 'AI Lab Admin',
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'operations_admin')->value('id'));

        $navigation = app(AdminNavigationService::class)->for($admin);
        $codes = collect($navigation)->pluck('code')->all();

        $this->assertContains('ai_lab_tasks', $codes);
        $this->assertContains('ai_lab_templates', $codes);
        $this->assertContains('ai_lab_quotas', $codes);
        $this->assertContains('ai_lab_credits', $codes);
        $this->assertContains('ai_lab_reviews', $codes);
    }
}
