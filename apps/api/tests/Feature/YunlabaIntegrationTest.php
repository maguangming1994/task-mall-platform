<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Campus\Models\Campus;
use App\Modules\ExpressPickup\Models\ExpressPickupOrder;
use App\Modules\ExpressPickup\Services\ExpressPickupOrderService;
use App\Modules\Fulfillment\Models\Fulfillment;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Refund\Models\Refund;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreMember;
use App\Modules\Yunlaba\Jobs\PushYunlabaRecordJob;
use App\Modules\Yunlaba\Jobs\RefundYunlabaReverseDeliveryJob;
use App\Modules\Yunlaba\Jobs\SyncYunlabaStoreInfoJob;
use App\Modules\Yunlaba\Models\YunlabaCallbackLog;
use App\Modules\Yunlaba\Models\YunlabaDelivery;
use App\Modules\Yunlaba\Models\YunlabaPushRecord;
use App\Modules\Yunlaba\Models\YunlabaStoreMapping;
use App\Modules\Yunlaba\Services\YunlabaDeliveryService;
use App\Modules\Yunlaba\Services\YunlabaPayloadFactory;
use App\Modules\Yunlaba\Services\YunlabaPushService;
use Carbon\Carbon;
use Database\Seeders\AfterSaleReasonSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class YunlabaIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seed(DatabaseSeeder::class);
        $this->campus = Campus::query()->firstOrFail();
        $this->user = User::factory()->create(['campus_id' => $this->campus->id]);
        config()->set('services.yunlaba', [
            'enabled' => true,
            'source' => 'source-test',
            'app_id' => 'app-test',
            'app_secret' => 'secret-test',
            'base_url' => 'https://pao.ylb.io',
            'timeout_seconds' => 5,
            'retry_limit' => 2,
        ]);
        // 门店订单支付后会自动入队创建推送，统一拦截队列避免测试触发真实 HTTP。
        Queue::fake();
    }

    public function test_express_payment_queues_create_once(): void
    {
        $this->campusMapping();
        $order = $this->expressOrder('EP-YUN-PAY-001', ExpressPickupOrder::STATUS_PENDING_PAYMENT);
        Queue::fake();

        $paid = app(ExpressPickupOrderService::class)->markPaidInTransaction($order, 'wallet', 600);

        $this->assertSame(ExpressPickupOrder::STATUS_PENDING_ACCEPT, $paid->status);
        $this->assertSame(1, YunlabaDelivery::query()->count());
        $this->assertSame(1, YunlabaPushRecord::query()->where('action', 'create')->count());
        Queue::assertPushed(PushYunlabaRecordJob::class, 1);

        app(ExpressPickupOrderService::class)->markPaidInTransaction($paid, 'wallet', 600);
        $this->assertSame(1, YunlabaPushRecord::query()->count());
        Queue::assertPushed(PushYunlabaRecordJob::class, 1);
    }

    public function test_transaction_rollback_dispatches_no_job_or_http(): void
    {
        $this->campusMapping();
        $order = $this->expressOrder('EP-YUN-ROLLBACK-001', ExpressPickupOrder::STATUS_PENDING_ACCEPT);
        Queue::fake();
        Http::fake();

        try {
            DB::transaction(function () use ($order): void {
                app(YunlabaPushService::class)->queueExpressCreate($order);
                throw new RuntimeException('force rollback');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('force rollback', $exception->getMessage());
        }

        $this->assertSame(0, YunlabaPushRecord::query()->count());
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_store_deliveries_split_by_store_and_auto_push_on_payment(): void
    {
        Queue::fake();
        [$order, $firstStore] = $this->storeOrder('O-YUN-STORE-001', '门店一');
        $secondStore = $this->store('门店二');
        $this->storeItem($order, $secondStore, 1);
        $order->load('items');
        $this->storeMapping($firstStore, 'shop-one');
        $this->storeMapping($secondStore, 'shop-two');

        $deliveries = app(YunlabaPushService::class)->prepareStoreDeliveries($order);

        $this->assertCount(2, $deliveries);
        $this->assertSame(2, YunlabaDelivery::query()->where('status', 'pending')->count());
        $this->assertSame(2, YunlabaPushRecord::query()->where('action', 'create')->count());
        Queue::assertPushed(PushYunlabaRecordJob::class, 2);

        // 支付后已自动推送，门店再次确认保持幂等，不产生重复推送
        app(YunlabaPushService::class)->confirmStoreDelivery($deliveries->first());
        $this->assertSame(2, YunlabaPushRecord::query()->count());
        Queue::assertPushed(PushYunlabaRecordJob::class, 2);
    }

    public function test_preorder_store_delivery_is_pushed_after_payment_like_normal_order(): void
    {
        Queue::fake();
        [$order, $store] = $this->storeOrder('O-YUN-PREORDER-001', '预定门店');
        $order->update(['is_preorder' => true, 'preorder_ready_at' => now()->addHours(3)]);
        $this->storeMapping($store, 'shop-preorder');

        $deliveries = app(YunlabaPushService::class)->prepareStoreDeliveries($order->fresh('items'));

        $this->assertCount(1, $deliveries);
        $this->assertTrue((bool) $deliveries->first()->order->is_preorder);
        $this->assertSame(1, YunlabaDelivery::query()->where('status', 'pending')->count());
        $this->assertSame(1, YunlabaPushRecord::query()->where('action', 'create')->count());
        Queue::assertPushed(PushYunlabaRecordJob::class, 1);
    }

    public function test_pending_delivery_resumes_after_mapping_authorized(): void
    {
        $order = $this->expressOrder('EP-YUN-LATE-MAPPING-001', ExpressPickupOrder::STATUS_PENDING_ACCEPT);
        Queue::fake();
        Http::fake(['https://pao.ylb.io/shop/message/open' => Http::response(['body' => ['code' => 0, 'order_id' => $order->order_no]])]);
        $service = app(YunlabaPushService::class);

        // 授权前仅保留待推送配送单，不产生推送任务，避免无谓重试。
        $this->assertNull($service->queueExpressCreate($order));
        $this->assertSame(1, YunlabaDelivery::query()->where('status', YunlabaDelivery::STATUS_PENDING)->count());
        $this->assertSame(0, YunlabaPushRecord::query()->count());
        Queue::assertNothingPushed();

        $mapping = $this->campusMapping();
        $this->assertSame(1, $service->pushPendingDeliveriesForMapping($mapping));

        $record = YunlabaPushRecord::query()->where('action', YunlabaPushRecord::ACTION_CREATE)->firstOrFail();
        $service->dispatch($record->id);
        $this->assertSame(YunlabaPushRecord::STATUS_SUCCEEDED, $record->fresh()->status);
        $this->assertSame($mapping->id, $record->delivery->fresh()->mapping_id);
        Http::assertSentCount(1);
    }

    public function test_store_delivery_waits_for_mapping_then_resumes_push(): void
    {
        Queue::fake();
        [$order, $store] = $this->storeOrder('O-YUN-STORE-UNAUTH-001', '未授权门店');

        // 门店未授权时不入队，仅保留待推送配送单并绑定空映射。
        app(YunlabaPushService::class)->prepareStoreDeliveries($order);
        $delivery = YunlabaDelivery::query()->where('store_id', $store->id)->firstOrFail();
        $this->assertSame(YunlabaDelivery::STATUS_PENDING, $delivery->status);
        $this->assertNull($delivery->mapping_id);
        $this->assertSame(0, YunlabaPushRecord::query()->count());
        Queue::assertNothingPushed();

        // 授权完成后自动恢复推送。
        $mapping = $this->storeMapping($store, 'shop-resume');
        app(YunlabaPushService::class)->pushPendingDeliveriesForMapping($mapping);

        $this->assertSame($mapping->id, $delivery->fresh()->mapping_id);
        $this->assertSame(1, YunlabaPushRecord::query()->where('delivery_id', $delivery->id)->where('action', YunlabaPushRecord::ACTION_CREATE)->count());
        Queue::assertPushed(PushYunlabaRecordJob::class, 1);
    }

    public function test_real_unbound_error_message_auto_revokes_mapping(): void
    {
        $mapping = $this->campusMapping();
        $order = $this->expressOrder('EP-YUN-UNBIND-001', ExpressPickupOrder::STATUS_PENDING_ACCEPT);
        Queue::fake();
        // 云喇叭真实解绑后的错误文案
        Http::fake(['https://pao.ylb.io/shop/message/open' => Http::response([
            'body' => ['code' => 1001, 'errMsg' => '未查询到该shopId，请确认是否已经授权'],
        ])]);
        $service = app(YunlabaPushService::class);
        $record = $service->queueExpressCreate($order);
        $service->dispatch($record->id);

        $record->refresh();
        $this->assertSame(YunlabaPushRecord::STATUS_FAILED, $record->status);
        $this->assertSame(YunlabaStoreMapping::STATUS_REVOKED, $mapping->fresh()->status);
    }

    public function test_retry_keeps_idempotency_key_and_manual_retry_resets_limit(): void
    {
        $this->campusMapping();
        $order = $this->expressOrder('EP-YUN-RETRY-001', ExpressPickupOrder::STATUS_PENDING_ACCEPT);
        Queue::fake();
        $service = app(YunlabaPushService::class);
        $record = $service->queueExpressCreate($order);
        $key = $record->idempotency_key;
        Http::fakeSequence('https://pao.ylb.io/shop/message/open')
            ->push(['body' => ['code' => 500, 'errMsg' => 'busy']], 500)
            ->push(['body' => ['code' => 500, 'errMsg' => 'busy']], 500)
            ->push(['body' => ['code' => 0, 'order_id' => $order->order_no]]);

        $service->dispatch($record->id);
        $record->refresh();
        $this->assertSame(YunlabaPushRecord::STATUS_RETRYING, $record->status);
        $this->assertSame(1, $record->attempts);

        $this->travel(61)->seconds();
        $this->assertSame(1, $service->retryDue());
        $service->dispatch($record->id);
        $record->refresh();
        $this->assertSame(YunlabaPushRecord::STATUS_FAILED, $record->status);
        $this->assertSame(2, $record->attempts);
        $this->assertSame($key, $record->idempotency_key);

        $service->retryNow($record);
        $service->dispatch($record->id);
        $record->refresh();
        $this->assertSame(YunlabaPushRecord::STATUS_SUCCEEDED, $record->status);
        $this->assertSame(1, $record->attempts);
        $this->assertSame($key, $record->idempotency_key);
    }

    public function test_express_callback_verifies_signature_deduplicates_and_rejects_stale_events(): void
    {
        $order = $this->expressOrder('EP-YUN-CALLBACK-001', ExpressPickupOrder::STATUS_PENDING_ACCEPT);
        $delivery = YunlabaDelivery::query()->create([
            'express_pickup_order_id' => $order->id,
            'external_order_no' => $order->order_no,
            'status' => YunlabaDelivery::STATUS_PENDING,
        ]);
        $receivedAt = now()->subMinutes(10)->startOfSecond();
        $deliveringAt = $receivedAt->copy()->addMinutes(2);
        $invalid = $this->signedCallback($order->order_no, 'received', $receivedAt->toIso8601String());
        $invalid['sign'] = 'invalid';
        $this->postJson('/api/v1/yunlaba/callback', $invalid)->assertUnauthorized();
        $rejectedLog = YunlabaCallbackLog::query()->latest('id')->firstOrFail();
        $this->assertSame($delivery->id, $rejectedLog->delivery_id);
        $this->assertFalse($rejectedLog->signature_valid);

        $received = $this->signedCallback($order->order_no, 'received', $receivedAt->toIso8601String());
        $this->postJson('/api/v1/yunlaba/callback', $received)
            ->assertOk()->assertJsonPath('data.result', 'processed');
        $this->assertSame(ExpressPickupOrder::STATUS_ACCEPTED, $order->fresh()->status);
        $this->assertSame('骑手张三', $delivery->fresh()->rider_name);

        $delivering = $this->signedCallback($order->order_no, 'delivering', $deliveringAt->toIso8601String());
        $this->postJson('/api/v1/yunlaba/callback', $delivering)
            ->assertOk()->assertJsonPath('data.result', 'processed');
        $this->assertSame(ExpressPickupOrder::STATUS_PICKED_UP, $order->fresh()->status);

        $this->postJson('/api/v1/yunlaba/callback', $delivering)
            ->assertOk()->assertJsonPath('data.result', 'duplicate');
        $stale = $this->signedCallback($order->order_no, 'received', $receivedAt->copy()->addMinute()->toIso8601String());
        $this->postJson('/api/v1/yunlaba/callback', $stale)
            ->assertOk()->assertJsonPath('data.result', 'stale');
        $this->assertSame(ExpressPickupOrder::STATUS_PICKED_UP, $order->fresh()->status);
        $this->assertSame(4, YunlabaCallbackLog::query()->count());
    }

    public function test_store_callback_creates_and_delivers_fulfillment(): void
    {
        AdminUser::query()->create([
            'account' => 'yunlaba-system',
            'display_name' => '云喇叭系统操作人',
            'password' => 'test-password',
            'status' => 'active',
        ]);
        [$order, $store] = $this->storeOrder('O-YUN-CALLBACK-001', '回调门店');
        $this->storeMapping($store, 'shop-callback');
        $delivery = app(YunlabaPushService::class)->prepareStoreDeliveries($order)->firstOrFail();
        $receivedAt = now()->subMinutes(5)->startOfSecond();

        $this->postJson('/api/v1/yunlaba/callback', $this->signedCallback(
            $delivery->external_order_no,
            'received',
            $receivedAt->toIso8601String(),
        ))->assertOk()->assertJsonPath('data.result', 'processed');

        $fulfillment = Fulfillment::query()->firstOrFail();
        $this->assertSame('shipped', $fulfillment->status);
        $this->assertSame('云喇叭', $fulfillment->carrier_name);
        $this->assertSame('fulfilled', $order->fresh()->status);

        $this->postJson('/api/v1/yunlaba/callback', $this->signedCallback(
            $delivery->external_order_no,
            'delivering',
            $receivedAt->copy()->addMinute()->toIso8601String(),
        ))->assertOk();
        $this->assertSame(1, Fulfillment::query()->count());

        $this->postJson('/api/v1/yunlaba/callback', $this->signedCallback(
            $delivery->external_order_no,
            'delivered',
            $receivedAt->copy()->addMinutes(2)->toIso8601String(),
        ))->assertOk()->assertJsonPath('data.result', 'processed');
        $this->assertSame('delivered', $fulfillment->fresh()->status);
        $this->assertSame(YunlabaDelivery::STATUS_DELIVERED, $delivery->fresh()->status);
        // 送达后订单自动完成，便于用户端/后台看到状态推进。
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertTrue(DB::table('order_status_changes')
            ->where('order_id', $order->id)
            ->where('event', 'delivery_delivered')
            ->exists());
    }

    public function test_store_authorization_checks_identity_and_is_idempotent(): void
    {
        $store = $this->store('授权门店');
        $ownerToken = $this->userToken($this->user);
        $other = User::factory()->create(['campus_id' => $this->campus->id]);
        StoreMember::query()->create([
            'store_id' => $store->id,
            'user_id' => $other->id,
            'role' => StoreMember::ROLE_STAFF,
            'status' => 'active',
        ]);
        $staffToken = $this->userToken($other);
        $query = http_build_query(['source' => 'source-test', 'uuid' => 'uuid-test']);
        Http::fake(['https://pao.ylb.io/shop/message/open' => Http::response(['body' => ['code' => 0, 'shop_id' => 'cloud-shop-001']])]);

        $this->withToken($ownerToken)->getJson('/api/v1/yunlaba/authorize/context?'.http_build_query(['source' => 'wrong', 'uuid' => 'uuid-test']))
            ->assertUnprocessable();
        $this->withToken($ownerToken)->getJson('/api/v1/yunlaba/authorize/context?'.$query)
            ->assertOk()->assertJsonCount(1, 'data.stores')->assertJsonPath('data.stores.0.id', $store->public_id);
        $this->withToken($staffToken)->getJson('/api/v1/yunlaba/authorize/context?'.$query)
            ->assertOk()->assertJsonCount(0, 'data.stores');
        $payload = ['source' => 'source-test', 'uuid' => 'uuid-test', 'store_id' => $store->public_id];
        $this->withToken($staffToken)->postJson('/api/v1/yunlaba/authorize', $payload)->assertUnprocessable();

        $this->withToken($ownerToken)->postJson('/api/v1/yunlaba/authorize', $payload)
            ->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.already_authorized', false);
        $mapping = YunlabaStoreMapping::query()->where('store_id', $store->id)->firstOrFail();
        $this->assertSame('cloud-shop-001', $mapping->external_shop_id);
        $this->assertSame($this->user->id, $mapping->authorized_by_user_id);
        $this->assertSame(1, YunlabaStoreMapping::query()->count());

        $this->withToken($ownerToken)->postJson('/api/v1/yunlaba/authorize', $payload)
            ->assertOk()->assertJsonPath('data.already_authorized', true);
        Http::assertSentCount(1);
    }

    public function test_store_authorization_failure_can_retry_and_processing_returns_202(): void
    {
        $store = $this->store('重试授权门店');
        $token = $this->userToken($this->user);
        $payload = ['source' => 'source-test', 'uuid' => 'uuid-retry', 'store_id' => $store->public_id];
        Http::fakeSequence('https://pao.ylb.io/shop/message/open')
            ->push(['body' => ['code' => 500, 'errMsg' => 'busy']], 500)
            ->push(['body' => ['code' => 0, 'shop_id' => 'cloud-shop-retry']]);

        $this->withToken($token)->postJson('/api/v1/yunlaba/authorize', $payload)->assertUnprocessable();
        $mapping = YunlabaStoreMapping::query()->where('store_id', $store->id)->firstOrFail();
        $this->assertSame(YunlabaStoreMapping::STATUS_PENDING, $mapping->status);
        $this->assertSame('failed', $mapping->payload['authorization']['status']);

        $this->withToken($token)->postJson('/api/v1/yunlaba/authorize', $payload)
            ->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertSame('cloud-shop-retry', $mapping->fresh()->external_shop_id);

        $second = $this->store('处理中门店');
        $processing = YunlabaStoreMapping::query()->create([
            'kind' => YunlabaStoreMapping::KIND_STORE,
            'store_id' => $second->id,
            'campus_id' => $this->campus->id,
            'source' => 'source-test',
            'uuid' => 'uuid-processing',
            'status' => YunlabaStoreMapping::STATUS_PENDING,
            'payload' => ['authorization' => ['status' => 'processing', 'attempt' => 'existing-attempt', 'started_at' => now()->toIso8601String()]],
        ]);
        $this->withToken($token)->postJson('/api/v1/yunlaba/authorize', [
            'source' => 'source-test', 'uuid' => 'uuid-processing', 'store_id' => $second->public_id,
        ])->assertStatus(202)->assertJsonPath('data.id', $processing->public_id);
        Http::assertSentCount(2);
    }

    public function test_store_manager_can_confirm_once_but_staff_is_read_only(): void
    {
        Queue::fake();
        [$order, $store] = $this->storeOrder('O-YUN-MANAGER-001', '店长配送门店');
        $this->storeMapping($store, 'manager-shop');
        $delivery = app(YunlabaPushService::class)->prepareStoreDeliveries($order)->firstOrFail();
        $managerToken = $this->managerToken($this->user, $store);

        $this->withToken($managerToken)->getJson('/api/v1/store-manager/yunlaba/deliveries?status=pending')
            ->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $delivery->public_id);
        $this->withToken($managerToken)->postJson("/api/v1/store-manager/yunlaba/deliveries/{$delivery->public_id}/confirm")
            ->assertOk()->assertJsonPath('data.delivery.status', 'pending')->assertJsonPath('data.already_confirmed', true);
        $this->withToken($managerToken)->postJson("/api/v1/store-manager/yunlaba/deliveries/{$delivery->public_id}/confirm")
            ->assertOk()->assertJsonPath('data.already_confirmed', true);
        $this->assertSame(1, YunlabaPushRecord::query()->count());
        Queue::assertPushed(PushYunlabaRecordJob::class, 1);
        $this->assertSame($this->user->id, $delivery->fresh()->payload['confirmation']['confirmed_by_user_id']);

        $staff = User::factory()->create(['campus_id' => $this->campus->id]);
        StoreMember::query()->create([
            'store_id' => $store->id,
            'user_id' => $staff->id,
            'role' => StoreMember::ROLE_STAFF,
            'status' => 'active',
        ]);
        $staffToken = $this->managerToken($staff, $store);
        $this->withToken($staffToken)->getJson('/api/v1/store-manager/yunlaba/deliveries')
            ->assertOk()->assertJsonCount(1, 'data.items');
        $this->withToken($staffToken)->postJson("/api/v1/store-manager/yunlaba/deliveries/{$delivery->public_id}/confirm")
            ->assertUnprocessable();
        $this->assertSame(1, YunlabaPushRecord::query()->count());
    }

    public function test_admin_can_view_push_retry_and_audit_yunlaba_deliveries(): void
    {
        Queue::fake();
        [$order, $store] = $this->storeOrder('O-YUN-ADMIN-001', '后台配送门店');
        $this->storeMapping($store, 'admin-shop');
        $delivery = app(YunlabaPushService::class)->prepareStoreDeliveries($order)->firstOrFail();
        $token = $this->adminToken('operations_admin', 'yunlaba-admin');
        $recent = ['X-Admin-Recent-Verification' => base64_encode('yunlaba-admin:AdminPassword12345!:'.time())];

        $this->withToken($token)->getJson('/api/v1/admin/yunlaba/mappings')
            ->assertOk()->assertJsonCount(1, 'data.items');
        $this->withToken($token)->getJson('/api/v1/admin/yunlaba/deliveries?business_type=store_order')
            ->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $delivery->public_id);
        $this->withToken($token)->withHeaders($recent)->postJson("/api/v1/admin/yunlaba/deliveries/{$delivery->public_id}/push", [
            'reason' => '测试人工确认推送',
        ])->assertOk()->assertJsonPath('data.push_record.status', 'pending');
        $record = YunlabaPushRecord::query()->firstOrFail();
        $key = $record->idempotency_key;
        $record->update(['status' => 'failed', 'attempts' => 2, 'last_error' => '测试失败']);

        $this->withToken($token)->withHeaders($recent)->postJson("/api/v1/admin/yunlaba/push-records/{$record->id}/retry", [
            'reason' => '测试失败人工重试',
        ])->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.attempts', 0);
        $this->assertSame($key, $record->fresh()->idempotency_key);
        $this->assertDatabaseHas('operation_logs', ['action' => 'yunlaba.delivery.manual_push', 'subject_id' => $delivery->public_id]);
        $this->assertDatabaseHas('operation_logs', ['action' => 'yunlaba.push.retry', 'subject_id' => (string) $record->id]);

        $forbidden = $this->adminToken('customer_service', 'yunlaba-viewer');
        $this->withToken($forbidden)->getJson('/api/v1/admin/yunlaba/deliveries')->assertForbidden();
    }

    public function test_admin_can_override_mapping_external_shop_id(): void
    {
        [$order, $store] = $this->storeOrder('O-YUN-ADMIN-SHOPID-001', '后台校正门店');
        $mapping = $this->storeMapping($store, '69634');
        $token = $this->adminToken('operations_admin', 'yunlaba-shopid');
        $recent = ['X-Admin-Recent-Verification' => base64_encode('yunlaba-shopid:AdminPassword12345!:'.time())];

        $this->withToken($token)->withHeaders($recent)->postJson(
            "/api/v1/admin/yunlaba/mappings/{$mapping->public_id}/external-shop-id",
            ['external_shop_id' => '633768', 'reason' => '校正为云喇叭商家端显示的店铺编号'],
        )->assertOk()->assertJsonPath('data.external_shop_id', '633768');

        $mapping->refresh();
        $this->assertSame('633768', $mapping->external_shop_id);
        $this->assertSame('69634', $mapping->payload['external_shop_id_override']['from']);
        $this->assertDatabaseHas('operation_logs', [
            'action' => 'yunlaba.mapping.external_shop_id',
            'subject_id' => $mapping->public_id,
        ]);

        $this->withToken($token)->withHeaders($recent)->postJson(
            "/api/v1/admin/yunlaba/mappings/{$mapping->public_id}/external-shop-id",
            ['external_shop_id' => 'abc def', 'reason' => '非法值校验'],
        )->assertUnprocessable();

        $forbidden = $this->adminToken('customer_service', 'yunlaba-shopid-viewer');
        $this->withToken($forbidden)->withHeaders(['X-Admin-Recent-Verification' => base64_encode('yunlaba-shopid-viewer:AdminPassword12345!:'.time())])
            ->postJson("/api/v1/admin/yunlaba/mappings/{$mapping->public_id}/external-shop-id", [
                'external_shop_id' => '1',
                'reason' => '权限校验',
            ])->assertForbidden();
    }

    public function test_admin_can_manually_complete_delivery(): void
    {
        [$order, $store] = $this->storeOrder('O-YUN-ADMIN-COMPLETE-001', '后台送达门店');
        $this->storeMapping($store, 'admin-complete-shop');
        $delivery = app(YunlabaPushService::class)->prepareStoreDeliveries($order)->firstOrFail();
        $delivery->update(['status' => YunlabaDelivery::STATUS_ACCEPTED]);
        $token = $this->adminToken('operations_admin', 'yunlaba-complete');
        $recent = ['X-Admin-Recent-Verification' => base64_encode('yunlaba-complete:AdminPassword12345!:'.time())];

        $this->withToken($token)->withHeaders($recent)->postJson(
            "/api/v1/admin/yunlaba/deliveries/{$delivery->public_id}/complete",
            ['reason' => '骑手未回传送达，人工标记送达'],
        )->assertOk()->assertJsonPath('data.status', YunlabaDelivery::STATUS_DELIVERED);

        $this->assertSame(YunlabaDelivery::STATUS_DELIVERED, $delivery->fresh()->status);
        $this->assertSame('delivered', Fulfillment::query()->firstOrFail()->status);
        $this->assertDatabaseHas('operation_logs', [
            'action' => 'yunlaba.delivery.manual_complete',
            'subject_id' => $delivery->public_id,
        ]);
    }

    public function test_admin_can_recreate_push_for_completed_delivery(): void
    {
        Queue::fake();
        [$order, $store] = $this->storeOrder('O-YUN-ADMIN-RECREATE-001', '后台重建推送门店');
        $this->storeMapping($store, 'admin-recreate-shop');
        $delivery = app(YunlabaPushService::class)->prepareStoreDeliveries($order)->firstOrFail();
        $delivery->update([
            'status' => YunlabaDelivery::STATUS_DELIVERED,
            'external_order_id' => '26120812000000000123',
            'external_order_no' => '01M9A64KE279AYQ1B42QGD7DGR',
        ]);
        $token = $this->adminToken('operations_admin', 'yunlaba-recreate');
        $recent = ['X-Admin-Recent-Verification' => base64_encode('yunlaba-recreate:AdminPassword12345!:'.time())];

        $this->withToken($token)->withHeaders($recent)->postJson(
            "/api/v1/admin/yunlaba/deliveries/{$delivery->public_id}/recreate-push",
            ['reason' => '已完成订单重新联调云喇叭回调'],
        )->assertOk()
            ->assertJsonPath('data.push_record.action', 'create')
            ->assertJsonPath('data.delivery.status', YunlabaDelivery::STATUS_PENDING);

        $delivery->refresh();
        $newOrderId = (string) $delivery->external_order_id;
        $this->assertSame(YunlabaDelivery::STATUS_PENDING, $delivery->status);
        $this->assertNotSame('26120812000000000123', $newOrderId);
        $this->assertSame(10, strlen($newOrderId));
        $this->assertTrue(ctype_digit($newOrderId));
        $this->assertSame('26120812000000000123', $delivery->payload['recreate_history'][0]['external_order_id']);
        $this->assertSame('01M9A64KE279AYQ1B42QGD7DGR', $delivery->external_order_no);
        $this->assertSame(2, $delivery->pushRecords()->where('action', 'create')->count());
        $this->assertDatabaseHas('operation_logs', [
            'action' => 'yunlaba.delivery.recreate_push',
            'subject_id' => $delivery->public_id,
        ]);
    }

    public function test_admin_can_replay_last_callback(): void
    {
        [$order, $store] = $this->storeOrder('O-YUN-ADMIN-REPLAY-001', '后台重放门店');
        $this->storeMapping($store, 'admin-replay-shop');
        $delivery = app(YunlabaPushService::class)->prepareStoreDeliveries($order)->firstOrFail();
        $delivery->update(['status' => YunlabaDelivery::STATUS_ACCEPTED]);
        $payload = $this->signedCallback($delivery->external_order_no, 'delivered', now()->toIso8601String());
        YunlabaCallbackLog::query()->create([
            'delivery_id' => $delivery->id,
            'event_hash' => hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            'signature_valid' => true,
            'payload' => $payload,
            'result' => 'failed',
            'message' => '模拟回调处理失败',
        ]);
        $token = $this->adminToken('operations_admin', 'yunlaba-replay');
        $recent = ['X-Admin-Recent-Verification' => base64_encode('yunlaba-replay:AdminPassword12345!:'.time())];

        $this->withToken($token)->withHeaders($recent)->postJson(
            "/api/v1/admin/yunlaba/deliveries/{$delivery->public_id}/replay-callback",
            ['reason' => '回调处理失败，管理员重放'],
        )->assertOk()
            ->assertJsonPath('data.callback.result', 'processed')
            ->assertJsonPath('data.delivery.status', YunlabaDelivery::STATUS_DELIVERED);

        $this->assertSame(YunlabaDelivery::STATUS_DELIVERED, $delivery->fresh()->status);
        $this->assertDatabaseHas('operation_logs', [
            'action' => 'yunlaba.callback.replay',
            'subject_id' => $delivery->public_id,
        ]);
    }

    public function test_failed_create_push_resumes_after_mapping_authorized(): void
    {
        Queue::fake();
        [$order, $store] = $this->storeOrder('O-YUN-RESUME-FAILED-001', '恢复失败推送门店');
        $this->storeMapping($store, 'resume-failed-shop');
        $delivery = app(YunlabaPushService::class)->prepareStoreDeliveries($order)->firstOrFail();
        $record = $delivery->pushRecords()->where('action', YunlabaPushRecord::ACTION_CREATE)->firstOrFail();
        $record->update(['status' => YunlabaPushRecord::STATUS_FAILED, 'attempts' => 5, 'next_retry_at' => null]);

        $mapping = YunlabaStoreMapping::query()
            ->where('kind', YunlabaStoreMapping::KIND_STORE)
            ->where('store_id', $store->id)
            ->firstOrFail();
        $count = app(YunlabaPushService::class)->pushPendingDeliveriesForMapping($mapping);

        $this->assertSame(1, $count);
        $this->assertSame(YunlabaPushRecord::STATUS_PENDING, $record->fresh()->status);
        $this->assertSame(0, $record->fresh()->attempts);
        Queue::assertPushed(PushYunlabaRecordJob::class);
    }

    public function test_admin_can_batch_push_selected_deliveries(): void
    {
        Queue::fake();
        [$orderA, $storeA] = $this->storeOrder('O-YUN-BATCH-001', '批量推送门店一');
        $this->storeMapping($storeA, 'batch-shop-1');
        $deliveryA = app(YunlabaPushService::class)->prepareStoreDeliveries($orderA)->firstOrFail();

        [$orderB, $storeB] = $this->storeOrder('O-YUN-BATCH-002', '批量推送门店二');
        $this->storeMapping($storeB, 'batch-shop-2');
        $deliveryB = app(YunlabaPushService::class)->prepareStoreDeliveries($orderB)->firstOrFail();

        $token = $this->adminToken('operations_admin', 'yunlaba-batch-admin');
        $recent = ['X-Admin-Recent-Verification' => base64_encode('yunlaba-batch-admin:AdminPassword12345!:'.time())];

        $this->withToken($token)->withHeaders($recent)->postJson('/api/v1/admin/yunlaba/deliveries/batch-push', [
            'delivery_ids' => [$deliveryA->public_id, $deliveryB->public_id],
            'reason' => '后台批量人工推送测试',
        ])->assertOk()
            ->assertJsonPath('data.succeeded', 2)
            ->assertJsonPath('data.failed', 0)
            ->assertJsonCount(2, 'data.items');

        $this->assertSame(2, YunlabaPushRecord::query()->count());
        $this->assertSame(2, DB::table('operation_logs')->where('action', 'yunlaba.delivery.manual_push')->count());

        $this->withToken($token)->withHeaders($recent)->postJson('/api/v1/admin/yunlaba/deliveries/batch-push', [
            'delivery_ids' => [$deliveryA->public_id, 'not-exists-delivery'],
            'reason' => '后台批量人工推送部分失败测试',
        ])->assertOk()
            ->assertJsonPath('data.succeeded', 1)
            ->assertJsonPath('data.failed', 1)
            ->assertJsonCount(2, 'data.items');
    }

    public function test_campus_agent_can_authorize_campus_virtual_store(): void
    {
        Http::fake(['https://pao.ylb.io/shop/message/open' => Http::response(['body' => ['code' => 0, 'shop_id' => 'campus-cloud-001']])]);

        $admin = AdminUser::query()->create([
            'account' => 'campus-agent-01',
            'display_name' => '校区代理',
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'campus_agent')->value('id'));
        $admin->campuses()->attach($this->campus->id);

        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'campus-agent-01',
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');
        $recent = ['X-Admin-Recent-Verification' => base64_encode('campus-agent-01:AdminPassword12345!:'.time())];

        $this->withToken($token)->withHeaders($recent)
            ->postJson('/api/v1/admin/yunlaba/mappings/campus-authorize', [
                'campus_id' => $this->campus->public_id,
                'uuid' => 'campus-cloud-001',
                'reason' => '开通校区快递代取云喇叭配送',
            ])
            ->assertOk()
            ->assertJsonPath('data.kind', 'campus')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.external_shop_id', 'campus-cloud-001')
            ->assertJsonPath('data.campus_id', $this->campus->public_id);

        $this->assertDatabaseHas('yunlaba_store_mappings', [
            'kind' => 'campus',
            'campus_id' => $this->campus->id,
            'status' => 'active',
            'external_shop_id' => 'campus-cloud-001',
        ]);
        $this->assertDatabaseHas('operation_logs', ['action' => 'yunlaba.campus.authorize']);

        // 重复授权幂等，不重复调用外部接口
        $this->withToken($token)->withHeaders($recent)
            ->postJson('/api/v1/admin/yunlaba/mappings/campus-authorize', [
                'campus_id' => $this->campus->public_id,
                'uuid' => 'campus-cloud-001',
                'reason' => '重复授权验证',
            ])->assertOk()->assertJsonPath('data.already_authorized', true);
        Http::assertSentCount(1);
    }

    public function test_campus_agent_cannot_authorize_other_campus(): void
    {
        $other = Campus::query()->create([
            'code' => 'C-OTHER', 'name' => '其他校区', 'province' => '江西', 'city' => '赣州',
            'district' => '章贡', 'address' => '其他校区地址', 'status' => 'active',
        ]);
        $admin = AdminUser::query()->create([
            'account' => 'campus-agent-02',
            'display_name' => '校区代理B',
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'campus_agent')->value('id'));
        $admin->campuses()->attach($this->campus->id);

        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'campus-agent-02',
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');
        $recent = ['X-Admin-Recent-Verification' => base64_encode('campus-agent-02:AdminPassword12345!:'.time())];

        $this->withToken($token)->withHeaders($recent)
            ->postJson('/api/v1/admin/yunlaba/mappings/campus-authorize', [
                'campus_id' => $other->public_id,
                'uuid' => 'should-fail',
                'reason' => '越权授权测试',
            ])->assertStatus(422);
    }

    public function test_unknown_callback_status_is_acknowledged_and_ignored(): void
    {
        $order = $this->expressOrder('EP-YUN-UNKNOWN-001', ExpressPickupOrder::STATUS_PENDING_ACCEPT);
        $delivery = YunlabaDelivery::query()->create([
            'express_pickup_order_id' => $order->id,
            'external_order_no' => $order->order_no,
            'status' => YunlabaDelivery::STATUS_PENDING,
        ]);

        $this->postJson('/api/v1/yunlaba/callback', $this->signedCallback($order->order_no, 'mystery_status_xyz', now()->toIso8601String()))
            ->assertOk()
            ->assertJsonPath('data.result', 'ignored_unknown');

        $this->assertSame(YunlabaDelivery::STATUS_PENDING, $delivery->fresh()->status);
        $this->assertSame(ExpressPickupOrder::STATUS_PENDING_ACCEPT, $order->fresh()->status);
        $this->assertSame(1, YunlabaCallbackLog::query()->where('result', 'ignored_unknown')->count());
    }

    public function test_express_callback_full_lifecycle_with_variants_and_rejects_regression(): void
    {
        $order = $this->expressOrder('EP-YUN-LIFE-001', ExpressPickupOrder::STATUS_PENDING_ACCEPT);
        $delivery = YunlabaDelivery::query()->create([
            'express_pickup_order_id' => $order->id,
            'external_order_no' => $order->order_no,
            'status' => YunlabaDelivery::STATUS_PENDING,
        ]);
        $base = now()->subMinutes(20)->startOfSecond();
        // 覆盖英文 / 中文 / 数字三种变体
        $sequence = [
            ['accepted', YunlabaDelivery::STATUS_ACCEPTED, ExpressPickupOrder::STATUS_ACCEPTED],
            ['骑手到店', YunlabaDelivery::STATUS_ARRIVED, ExpressPickupOrder::STATUS_ACCEPTED],
            ['202', YunlabaDelivery::STATUS_PICKED_UP, ExpressPickupOrder::STATUS_PICKED_UP],
            ['配送中', YunlabaDelivery::STATUS_DELIVERING, ExpressPickupOrder::STATUS_PICKED_UP],
            ['302', YunlabaDelivery::STATUS_DELIVERED, ExpressPickupOrder::STATUS_DELIVERED],
        ];
        foreach ($sequence as $i => [$raw, $deliveryStatus, $expressStatus]) {
            $this->postJson('/api/v1/yunlaba/callback', $this->signedCallback($order->order_no, $raw, $base->copy()->addMinutes($i)->toIso8601String()))
                ->assertOk()->assertJsonPath('data.result', 'processed');
            $this->assertSame($deliveryStatus, $delivery->fresh()->status);
            $this->assertSame($expressStatus, $order->fresh()->status);
        }
        $this->assertSame(3, $order->events()->count());
        $this->assertTrue($order->events()->where('event', 'yunlaba_delivered')->exists());

        // 状态倒退被拒
        $this->postJson('/api/v1/yunlaba/callback', $this->signedCallback($order->order_no, 'accepted', $base->copy()->addMinute()->toIso8601String()))
            ->assertOk()->assertJsonPath('data.result', 'stale');
        $this->assertSame(YunlabaDelivery::STATUS_DELIVERED, $delivery->fresh()->status);
    }

    public function test_store_callback_full_lifecycle_does_not_duplicate_fulfillment(): void
    {
        AdminUser::query()->create([
            'account' => 'yunlaba-system-life',
            'display_name' => '云喇叭系统操作人',
            'password' => 'test-password',
            'status' => 'active',
        ]);
        [$order, $store] = $this->storeOrder('O-YUN-LIFE-001', '全生命周期门店');
        $this->storeMapping($store, 'shop-life');
        $delivery = app(YunlabaPushService::class)->prepareStoreDeliveries($order)->firstOrFail();
        $base = now()->subMinutes(20)->startOfSecond();

        $this->postJson('/api/v1/yunlaba/callback', $this->signedCallback($delivery->external_order_no, 'received', $base->toIso8601String()))
            ->assertOk()->assertJsonPath('data.result', 'processed');
        $this->assertSame(YunlabaDelivery::STATUS_ACCEPTED, $delivery->fresh()->status);
        $fulfillment = Fulfillment::query()->firstOrFail();
        $this->assertSame('shipped', $fulfillment->status);

        foreach (['arrived', 'picked_up', 'delivering'] as $i => $raw) {
            $this->postJson('/api/v1/yunlaba/callback', $this->signedCallback($delivery->external_order_no, $raw, $base->copy()->addMinutes($i + 1)->toIso8601String()))
                ->assertOk()->assertJsonPath('data.result', 'processed');
        }
        $this->assertSame(YunlabaDelivery::STATUS_DELIVERING, $delivery->fresh()->status);
        $this->assertSame(1, Fulfillment::query()->count());
        $this->assertSame('shipped', $fulfillment->fresh()->status);

        $this->postJson('/api/v1/yunlaba/callback', $this->signedCallback($delivery->external_order_no, 'delivered', $base->copy()->addMinutes(5)->toIso8601String()))
            ->assertOk()->assertJsonPath('data.result', 'processed');
        $this->assertSame(YunlabaDelivery::STATUS_DELIVERED, $delivery->fresh()->status);
        $this->assertSame('delivered', $fulfillment->fresh()->status);

        // 回归：存在有效回调日志时，present() 时间线不能因引用未定义属性抛错
        $presented = app(YunlabaDeliveryService::class)->present($delivery->fresh(), true);
        $timeline = collect($presented['timeline'])->keyBy('status');
        foreach (['accepted', 'arrived', 'picked_up', 'delivering', 'delivered'] as $status) {
            $this->assertTrue($timeline[$status]['done'], $status.' 应标记为已完成');
        }
        $this->assertTrue($timeline['delivered']['current']);

        // 状态倒退被拒（使用未出现过的时间戳，避免被去重判定为 duplicate）
        $this->postJson('/api/v1/yunlaba/callback', $this->signedCallback($delivery->external_order_no, 'arrived', $base->copy()->addMinutes(4)->toIso8601String()))
            ->assertOk()->assertJsonPath('data.result', 'stale');
    }

    public function test_store_callback_accepts_official_numeric_status_and_creates_fulfillment_on_first_event(): void
    {
        AdminUser::query()->create([
            'account' => 'yunlaba-system-num',
            'display_name' => '云喇叭系统操作人',
            'password' => 'test-password',
            'status' => 'active',
        ]);
        [$order, $store] = $this->storeOrder('O-YUN-NUM-001', '数字状态门店');
        $this->storeMapping($store, 'shop-num');
        $delivery = app(YunlabaPushService::class)->prepareStoreDeliveries($order)->firstOrFail();
        $base = now()->subMinutes(10)->startOfSecond();

        // 官方沙箱状态：1=骑手已收餐 2=骑手配送中 3=骑手已送达。
        // 首个回调可能是「已收餐」，也必须创建履约，避免送达时缺失履约记录。
        $this->postJson('/api/v1/yunlaba/callback', $this->signedCallback($delivery->external_order_no, '1', $base->toIso8601String()))
            ->assertOk()->assertJsonPath('data.result', 'processed');
        $this->assertSame(YunlabaDelivery::STATUS_PICKED_UP, $delivery->fresh()->status);
        $this->assertSame(1, Fulfillment::query()->count());

        $this->postJson('/api/v1/yunlaba/callback', $this->signedCallback($delivery->external_order_no, '2', $base->copy()->addMinute()->toIso8601String()))
            ->assertOk()->assertJsonPath('data.result', 'processed');
        $this->assertSame(YunlabaDelivery::STATUS_DELIVERING, $delivery->fresh()->status);

        $this->postJson('/api/v1/yunlaba/callback', $this->signedCallback($delivery->external_order_no, '3', $base->copy()->addMinutes(2)->toIso8601String()))
            ->assertOk()->assertJsonPath('data.result', 'processed');
        $this->assertSame(YunlabaDelivery::STATUS_DELIVERED, $delivery->fresh()->status);
        $this->assertSame('delivered', Fulfillment::query()->firstOrFail()->status);
    }

    public function test_callback_body_as_url_encoded_string_is_parsed(): void
    {
        AdminUser::query()->create([
            'account' => 'yunlaba-system-form',
            'display_name' => '云喇叭系统操作人',
            'password' => 'test-password',
            'status' => 'active',
        ]);
        [$order, $store] = $this->storeOrder('O-YUN-FORM-001', '表单回调门店');
        $this->storeMapping($store, 'shop-form');
        $delivery = app(YunlabaPushService::class)->prepareStoreDeliveries($order)->firstOrFail();

        $body = http_build_query([
            'order_id' => $delivery->external_order_no,
            'status' => '2',
            'rider_name' => '表单骑手',
            'rider_phone' => '13700001111',
            'rider_lat' => '30.5648',
            'rider_lng' => '104.07892',
        ]);
        $this->postJson('/api/v1/yunlaba/callback', $this->signedEnvelope($body))
            ->assertOk()->assertJsonPath('data.result', 'processed');

        $fresh = $delivery->fresh();
        $this->assertSame(YunlabaDelivery::STATUS_DELIVERING, $fresh->status);
        $this->assertSame('表单骑手', $fresh->rider_name);
        $this->assertEquals('30.5648', $fresh->rider_latitude);
    }

    public function test_callback_accepts_official_camel_case_fields(): void
    {
        AdminUser::query()->create([
            'account' => 'yunlaba-system-camel',
            'display_name' => '云喇叭系统操作人',
            'password' => 'test-password',
            'status' => 'active',
        ]);
        [$order, $store] = $this->storeOrder('O-YUN-CAMEL-001', '官方字段门店');
        $this->storeMapping($store, 'shop-camel');
        $delivery = app(YunlabaPushService::class)->prepareStoreDeliveries($order)->firstOrFail();

        // 官方真实回调 body：orderId / logisticsStatus / courierName / courierPhone / latitude / longitude
        $body = json_encode([
            'orderId' => $delivery->external_order_no,
            'logisticsStatus' => 1,
            'courierName' => '官方骑手',
            'courierPhone' => '13900002222',
            'latitude' => 30.5648,
            'longitude' => 104.07892,
        ], JSON_UNESCAPED_UNICODE);
        $this->postJson('/api/v1/yunlaba/callback', $this->signedEnvelope($body))
            ->assertOk()->assertJsonPath('data.result', 'processed');

        $fresh = $delivery->fresh();
        $this->assertSame(YunlabaDelivery::STATUS_PICKED_UP, $fresh->status);
        $this->assertSame('官方骑手', $fresh->rider_name);
        $this->assertSame('13900002222', $fresh->rider_phone);
        $this->assertEquals(30.5648, $fresh->rider_latitude);
        $this->assertEquals(104.07892, $fresh->rider_longitude);
        $this->assertSame(1, Fulfillment::query()->count());
    }

    public function test_official_urge_and_cancel_payload_fields(): void
    {
        $factory = app(YunlabaPayloadFactory::class);

        $this->assertSame(
            ['source' => 'source-test', 'shop_id' => 'SHOP-1', 'order_id' => 'ORDER-1'],
            $factory->urge('ORDER-1', 'SHOP-1'),
        );
        $this->assertSame(
            ['source' => 'source-test', 'shop_id' => 'SHOP-1', 'order_id' => 'ORDER-1', 'cancel_reason' => '不要了'],
            $factory->cancel('ORDER-1', '不要了', 'SHOP-1'),
        );
    }

    public function test_official_numeric_status_4_and_5_map_to_forward_states(): void
    {
        $factory = app(YunlabaPayloadFactory::class);

        $this->assertSame('accepted', $factory->callback(['body' => json_encode(['orderId' => 'O-4', 'logisticsStatus' => 4])])->status);
        $this->assertSame('arrived', $factory->callback(['body' => json_encode(['orderId' => 'O-5', 'logisticsStatus' => 5])])->status);
    }

    public function test_store_order_status_follows_yunlaba_delivery_progress(): void
    {
        AdminUser::query()->create([
            'account' => 'yunlaba-system-stage',
            'display_name' => '云喇叭系统操作人',
            'password' => 'test-password',
            'status' => 'active',
        ]);
        [$order, $store] = $this->storeOrder('O-YUN-STAGE-001', '配送状态门店');
        $managerToken = $this->managerToken($this->user, $store);

        // 支付即出餐：尚未产生配送回调时，门店端看到的是「已出餐」。
        $this->withToken($managerToken)->getJson("/api/v1/store-manager/orders/{$order->public_id}")
            ->assertOk()->assertJsonPath('data.status_label', '已出餐');

        $this->storeMapping($store, 'shop-stage');
        $delivery = app(YunlabaPushService::class)->prepareStoreDeliveries($order)->firstOrFail();
        $base = now()->subMinutes(5)->startOfSecond();

        $this->postJson('/api/v1/yunlaba/callback', $this->signedCallback($delivery->external_order_no, '2', $base->toIso8601String()))
            ->assertOk()->assertJsonPath('data.result', 'processed');

        $this->withToken($managerToken)->getJson("/api/v1/store-manager/orders/{$order->public_id}")
            ->assertOk()
            ->assertJsonPath('data.status_label', '配送中')
            ->assertJsonPath('data.fulfillment_stage.code', 'delivering')
            ->assertJsonPath('data.delivery.status', YunlabaDelivery::STATUS_DELIVERING);
    }

    public function test_full_refund_queues_store_cancel_for_active_delivery(): void
    {
        [$order, $store] = $this->storeOrder('O-YUN-REFUND-CANCEL-001', '退款撤单门店');
        $this->storeMapping($store, 'shop-refund-cancel');
        $delivery = app(YunlabaPushService::class)->prepareStoreDeliveries($order)->firstOrFail();
        $delivery->pushRecords()->create([
            'idempotency_key' => 'yunlaba:create:'.$delivery->public_id.':test',
            'action' => YunlabaPushRecord::ACTION_CREATE,
            'status' => YunlabaPushRecord::STATUS_SUCCEEDED,
        ]);
        Queue::fake();

        $record = app(YunlabaPushService::class)->queueStoreCancel($order, '订单全额退款撤单');
        $this->assertNotNull($record);
        $this->assertSame(YunlabaPushRecord::ACTION_CANCEL, $record->action);
        $this->assertSame($delivery->id, $record->delivery_id);

        // 已送达等终态不再撤单
        $delivery->update(['status' => YunlabaDelivery::STATUS_DELIVERED]);
        $this->assertNull(app(YunlabaPushService::class)->queueStoreCancel($order, '重复撤单'));
    }

    public function test_store_info_change_pushes_shop_change(): void
    {
        [, $store] = $this->storeOrder('O-YUN-STORE-SYNC-001', '资料同步门店');
        $this->storeMapping($store, 'shop-sync');
        Http::fake(['https://pao.ylb.io/shop/message/open' => Http::response(['body' => ['code' => 0, 'errMsg' => 'success']])]);

        app(YunlabaPushService::class)->syncStoreInfo($store->fresh());

        Http::assertSent(fn ($request): bool => (string) ($request['cmd'] ?? '') === 'shop.change.push');
    }

    public function test_error_callback_marks_matched_push_record_failed(): void
    {
        $order = $this->expressOrder('EP-YUN-ERR-001', ExpressPickupOrder::STATUS_PENDING_ACCEPT);
        $delivery = YunlabaDelivery::query()->create([
            'express_pickup_order_id' => $order->id,
            'external_order_no' => $order->order_no,
            'status' => YunlabaDelivery::STATUS_PENDING,
        ]);
        $record = $delivery->pushRecords()->create([
            'idempotency_key' => 'trace-key-1',
            'action' => YunlabaPushRecord::ACTION_CREATE,
            'status' => YunlabaPushRecord::STATUS_SUCCEEDED,
        ]);

        $body = json_encode(['traceId' => 'trace-key-1', 'pushType' => 'order.push', 'errorMsg' => '店铺未授权']);
        $this->postJson('/api/v1/yunlaba/callback', $this->signedEnvelope($body, 'push.ErrorCallback'))
            ->assertOk()->assertJsonPath('data.result', 'error_notified');

        $this->assertSame(YunlabaPushRecord::STATUS_FAILED, $record->fresh()->status);
        $this->assertStringContainsString('店铺未授权', (string) $record->fresh()->last_error);
    }

    public function test_callback_terminal_states_advance_delivery_and_business(): void
    {
        // 快递代取：accepted -> exception => 配送单异常、订单取消
        $express = $this->expressOrder('EP-YUN-TERM-001', ExpressPickupOrder::STATUS_PENDING_ACCEPT);
        $expressDelivery = YunlabaDelivery::query()->create([
            'express_pickup_order_id' => $express->id,
            'external_order_no' => $express->order_no,
            'status' => YunlabaDelivery::STATUS_PENDING,
        ]);
        $base = now()->subMinutes(10)->startOfSecond();
        $this->postJson('/api/v1/yunlaba/callback', $this->signedCallback($express->order_no, 'accepted', $base->toIso8601String()))
            ->assertOk();
        $this->postJson('/api/v1/yunlaba/callback', $this->signedCallback($express->order_no, 'exception', $base->copy()->addMinute()->toIso8601String()))
            ->assertOk()->assertJsonPath('data.result', 'processed');
        $this->assertSame(YunlabaDelivery::STATUS_EXCEPTION, $expressDelivery->fresh()->status);
        $this->assertSame(ExpressPickupOrder::STATUS_CANCELLED, $express->fresh()->status);
        $this->assertNotNull($express->fresh()->cancelled_at);

        // 商城门店：received -> cancelled => 履约标记异常而非已送达
        AdminUser::query()->create([
            'account' => 'yunlaba-system-term',
            'display_name' => '云喇叭系统操作人',
            'password' => 'test-password',
            'status' => 'active',
        ]);
        [$storeOrder, $store] = $this->storeOrder('O-YUN-TERM-001', '终态门店');
        $this->storeMapping($store, 'shop-term');
        $storeDelivery = app(YunlabaPushService::class)->prepareStoreDeliveries($storeOrder)->firstOrFail();
        $this->postJson('/api/v1/yunlaba/callback', $this->signedCallback($storeDelivery->external_order_no, 'received', $base->toIso8601String()))
            ->assertOk();
        $this->postJson('/api/v1/yunlaba/callback', $this->signedCallback($storeDelivery->external_order_no, 'cancelled', $base->copy()->addMinute()->toIso8601String()))
            ->assertOk()->assertJsonPath('data.result', 'processed');
        $this->assertSame(YunlabaDelivery::STATUS_CANCELLED, $storeDelivery->fresh()->status);
        $this->assertSame('exception', Fulfillment::query()->firstOrFail()->status);
    }

    public function test_terminal_delivery_ignores_later_reverse_callback(): void
    {
        AdminUser::query()->create([
            'account' => 'yunlaba-terminal-guard',
            'display_name' => '云喇叭终态保护',
            'password' => 'test-password',
            'status' => 'active',
        ]);
        [$order, $store] = $this->storeOrder('O-YUN-TERMINAL-GUARD-001', '终态保护门店');
        $this->storeMapping($store, 'shop-terminal-guard');
        $delivery = app(YunlabaPushService::class)->prepareStoreDeliveries($order)->firstOrFail();
        $base = now();

        $this->postJson('/api/v1/yunlaba/callback', $this->signedCallback($delivery->external_order_no, 'delivered', $base->toIso8601String()))
            ->assertOk()->assertJsonPath('data.result', 'processed');
        $this->assertSame(YunlabaDelivery::STATUS_DELIVERED, $delivery->fresh()->status);
        $this->assertSame('delivered', Fulfillment::query()->firstOrFail()->status);

        // 已送达后补发的取消回调必须被忽略，不能回退配送与履约状态。
        $this->postJson('/api/v1/yunlaba/callback', $this->signedCallback($delivery->external_order_no, 'cancelled', $base->copy()->addMinutes(5)->toIso8601String()))
            ->assertOk()->assertJsonPath('data.result', 'stale');

        $this->assertSame(YunlabaDelivery::STATUS_DELIVERED, $delivery->fresh()->status);
        $this->assertSame('delivered', Fulfillment::query()->firstOrFail()->status);
        $this->assertSame(0, Refund::query()->count());
        Queue::assertNotPushed(RefundYunlabaReverseDeliveryJob::class);
    }

    public function test_store_cancelled_callback_refunds_store_items_after_commit(): void
    {
        $this->seed(AfterSaleReasonSeeder::class);
        AdminUser::query()->create([
            'account' => 'yunlaba-auto-refund',
            'display_name' => '云喇叭自动退款',
            'password' => 'test-password',
            'status' => 'active',
        ]);
        [$order, $store] = $this->storeOrder('O-YUN-AUTO-REFUND-001', '自动退款门店');
        $this->storeMapping($store, 'shop-auto-refund');
        $delivery = app(YunlabaPushService::class)->prepareStoreDeliveries($order)->firstOrFail();
        $base = now();

        $this->postJson('/api/v1/yunlaba/callback', $this->signedCallback($delivery->external_order_no, 'received', $base->toIso8601String()))
            ->assertOk()->assertJsonPath('data.result', 'processed');
        $this->postJson('/api/v1/yunlaba/callback', $this->signedCallback($delivery->external_order_no, 'cancelled', $base->copy()->addMinutes(1)->toIso8601String()))
            ->assertOk()->assertJsonPath('data.result', 'processed');

        $this->assertSame(YunlabaDelivery::STATUS_CANCELLED, $delivery->fresh()->status);
        $this->assertSame('exception', Fulfillment::query()->firstOrFail()->status);
        Queue::assertPushed(RefundYunlabaReverseDeliveryJob::class);

        (new RefundYunlabaReverseDeliveryJob($delivery->id))->handle();

        $this->assertDatabaseHas('refunds', ['order_id' => $order->id, 'status' => 'succeeded']);
        $this->assertSame('refunded', $order->fresh()->status);
    }

    #[TestWith(['cancelled'])]
    #[TestWith(['exception'])]
    #[TestWith(['timeout'])]
    public function test_express_cancelled_callback_refunds_buyer_after_commit(string $event): void
    {
        $express = $this->expressOrder('EP-YUN-AUTO-REFUND-001', ExpressPickupOrder::STATUS_PENDING_ACCEPT);
        $express->update(['payment_method' => 'wallet']);
        $this->campusMapping();
        $record = app(YunlabaPushService::class)->queueExpressCreate($express);
        $this->assertNotNull($record);

        $this->postJson('/api/v1/yunlaba/callback', $this->signedCallback($express->order_no, $event, now()->toIso8601String()))
            ->assertOk()->assertJsonPath('data.result', 'processed');

        $this->assertSame(ExpressPickupOrder::STATUS_CANCELLED, $express->fresh()->status);
        Queue::assertPushed(RefundYunlabaReverseDeliveryJob::class);

        (new RefundYunlabaReverseDeliveryJob($record->delivery_id))->handle();

        (new RefundYunlabaReverseDeliveryJob($record->delivery_id))->handle();
        $this->assertSame(1, DB::table('wallet_transactions')
            ->where('business_id', $express->public_id)->where('transaction_type', 'express_pickup_refund')->count());
        $this->assertNotNull($express->fresh()->refunded_at);
        $this->assertDatabaseHas('wallet_transactions', [
            'user_id' => $express->user_id,
            'transaction_type' => 'express_pickup_refund',
            'change_available_cents' => 600,
        ]);
    }

    public function test_buyer_can_view_own_delivery_progress_but_not_others(): void
    {
        // 归属用户 A（$this->user）的快递代取配送单
        $order = $this->expressOrder('EP-YUN-BUYER-001', ExpressPickupOrder::STATUS_PENDING_ACCEPT);
        YunlabaDelivery::query()->create([
            'express_pickup_order_id' => $order->id,
            'external_order_no' => $order->order_no,
            'status' => YunlabaDelivery::STATUS_DELIVERING,
            'rider_name' => '李骑手',
            'rider_phone' => '13900000000',
        ]);
        $tokenA = $this->userToken($this->user);
        $userB = User::factory()->create(['campus_id' => $this->campus->id]);
        $tokenB = $this->userToken($userB);

        // TR-2.3 未登录返回 401（放在任何 withToken 之前，避免测试默认头持久化携带 token）
        $this->getJson('/api/v1/yunlaba/deliveries/by-order?business_type=express_pickup&order_no='.$order->order_no)
            ->assertStatus(401);

        // TR-2.1 买家查询自己的配送进度
        $this->withToken($tokenA)
            ->getJson('/api/v1/yunlaba/deliveries/by-order?business_type=express_pickup&order_no='.$order->order_no)
            ->assertOk()
            ->assertJsonPath('data.business_type', 'express_pickup')
            ->assertJsonPath('data.status', YunlabaDelivery::STATUS_DELIVERING)
            ->assertJsonPath('data.rider.name', '李骑手')
            ->assertJsonPath('data.rider.phone', '13900000000')
            ->assertJsonCount(5, 'data.timeline')
            ->assertJsonPath('data.timeline.0.status', 'accepted')
            ->assertJsonPath('data.timeline.0.done', true);

        // TR-2.2 越权：买家 B 查询 A 的订单返回 404
        $this->withToken($tokenB)
            ->getJson('/api/v1/yunlaba/deliveries/by-order?business_type=express_pickup&order_no='.$order->order_no)
            ->assertNotFound();

        // 商城订单归属校验
        [$storeOrder, $store] = $this->storeOrder('O-YUN-BUYER-001', '买家进度门店');
        $this->storeMapping($store, 'shop-buyer');
        app(YunlabaPushService::class)->prepareStoreDeliveries($storeOrder);
        $this->withToken($tokenA)
            ->getJson('/api/v1/yunlaba/deliveries/by-order?business_type=store_order&order_no='.$storeOrder->order_no)
            ->assertOk()
            ->assertJsonPath('data.business_type', 'store_order');
        $this->withToken($tokenB)
            ->getJson('/api/v1/yunlaba/deliveries/by-order?business_type=store_order&order_no='.$storeOrder->order_no)
            ->assertNotFound();
    }

    public function test_store_manager_urge_is_rate_limited_and_state_gated(): void
    {
        Queue::fake();
        config()->set('services.yunlaba.urge_cooldown_seconds', 60);

        [$order, $store] = $this->storeOrder('O-YUN-URGE-001', '催单门店');
        $this->storeMapping($store, 'shop-urge');
        $delivery = app(YunlabaPushService::class)->prepareStoreDeliveries($order)->firstOrFail();
        $managerToken = $this->managerToken($this->user, $store);
        $url = "/api/v1/store-manager/yunlaba/deliveries/{$delivery->public_id}/urge";

        // 未推送成功 / 状态未推进前不可催
        $this->withToken($managerToken)->postJson($url)->assertUnprocessable();

        // 推进到可催状态：确认创建推送并标记成功
        $this->withToken($managerToken)
            ->postJson("/api/v1/store-manager/yunlaba/deliveries/{$delivery->public_id}/confirm")
            ->assertOk();
        $createRecord = $delivery->pushRecords()->where('action', YunlabaPushRecord::ACTION_CREATE)->firstOrFail();
        $createRecord->update([
            'status' => YunlabaPushRecord::STATUS_SUCCEEDED,
            'succeeded_at' => now(),
            'response' => ['order_id' => 'YL-URGE-001'],
        ]);
        $delivery->update(['status' => YunlabaDelivery::STATUS_ACCEPTED]);

        try {
            // TR-3.1 首次催单成功
            $this->withToken($managerToken)->postJson($url)
                ->assertOk()
                ->assertJsonPath('data.push_record.action', YunlabaPushRecord::ACTION_URGE);
            $this->assertSame(1, $delivery->pushRecords()->where('action', YunlabaPushRecord::ACTION_URGE)->count());

            // TR-3.2 冷却窗口内重复催单被拒绝，且不新增记录
            $countBefore = YunlabaPushRecord::query()->count();
            $this->withToken($managerToken)->postJson($url)->assertUnprocessable();
            $this->assertSame($countBefore, YunlabaPushRecord::query()->count());

            // 窗口过后可再次催单
            Carbon::setTestNow(now()->addSeconds(61));
            $this->withToken($managerToken)->postJson($url)
                ->assertOk()
                ->assertJsonPath('data.push_record.action', YunlabaPushRecord::ACTION_URGE);
            $this->assertSame(2, $delivery->pushRecords()->where('action', YunlabaPushRecord::ACTION_URGE)->count());
        } finally {
            Carbon::setTestNow();
        }

        // TR-3.3 终态不可催
        $delivery->update(['status' => YunlabaDelivery::STATUS_DELIVERED]);
        $this->withToken($managerToken)->postJson($url)->assertUnprocessable();

        // TR-3.4 越权门店：B 门店店长会话无法操作 A 门店配送单
        [, $otherStore] = $this->storeOrder('O-YUN-URGE-002', '催单门店B');
        $otherManager = User::factory()->create(['campus_id' => $this->campus->id]);
        StoreMember::query()->create([
            'store_id' => $otherStore->id,
            'user_id' => $otherManager->id,
            'role' => StoreMember::ROLE_OWNER,
            'status' => 'active',
        ]);
        $otherToken = $this->managerToken($otherManager, $otherStore);
        $this->withToken($otherToken)->postJson($url)->assertUnprocessable();
    }

    public function test_express_cancel_only_queues_after_succeeded_create_push(): void
    {
        $this->campusMapping();
        $order = $this->expressOrder('EP-YUN-CANCEL-GUARD-001', ExpressPickupOrder::STATUS_PENDING_ACCEPT);
        $delivery = YunlabaDelivery::query()->create([
            'express_pickup_order_id' => $order->id,
            'external_order_no' => $order->order_no,
            'status' => YunlabaDelivery::STATUS_PENDING,
        ]);
        Queue::fake();

        // 创建推送尚未成功时，不得向云喇叭下发撤单
        $this->assertNull(app(YunlabaPushService::class)->queueExpressCancel($order, '用户取消'));
        $this->assertSame(0, YunlabaPushRecord::query()->count());
        Queue::assertNothingPushed();

        $delivery->pushRecords()->create([
            'idempotency_key' => 'yunlaba:create:'.$delivery->public_id.':guard-test',
            'action' => YunlabaPushRecord::ACTION_CREATE,
            'status' => YunlabaPushRecord::STATUS_SUCCEEDED,
        ]);
        $record = app(YunlabaPushService::class)->queueExpressCancel($order, '用户取消');
        $this->assertNotNull($record);
        $this->assertSame(YunlabaPushRecord::ACTION_CANCEL, $record->action);
        Queue::assertPushed(PushYunlabaRecordJob::class, 1);
    }

    public function test_admin_can_manually_cancel_and_urge_delivery(): void
    {
        Queue::fake();
        config()->set('services.yunlaba.urge_cooldown_seconds', 60);
        [$order, $store] = $this->storeOrder('O-YUN-ADMIN-ACT-001', '后台操作门店');
        $this->storeMapping($store, 'admin-act-shop');
        $delivery = app(YunlabaPushService::class)->prepareStoreDeliveries($order)->firstOrFail();
        $delivery->pushRecords()->create([
            'idempotency_key' => 'yunlaba:create:'.$delivery->public_id.':admin-act',
            'action' => YunlabaPushRecord::ACTION_CREATE,
            'status' => YunlabaPushRecord::STATUS_SUCCEEDED,
        ]);
        $token = $this->adminToken('operations_admin', 'yunlaba-operator');
        $recent = ['X-Admin-Recent-Verification' => base64_encode('yunlaba-operator:AdminPassword12345!:'.time())];
        $urgeUrl = "/api/v1/admin/yunlaba/deliveries/{$delivery->public_id}/urge";

        // 待确认状态不可催单
        $this->withToken($token)->withHeaders($recent)->postJson($urgeUrl, ['reason' => '人工催单测试'])
            ->assertStatus(422);

        $delivery->update(['status' => YunlabaDelivery::STATUS_ACCEPTED]);
        $this->withToken($token)->withHeaders($recent)->postJson($urgeUrl, ['reason' => '人工催单测试'])
            ->assertOk()->assertJsonPath('data.push_record.action', YunlabaPushRecord::ACTION_URGE);

        // 冷却窗口内重复催单复用同一推送记录
        $this->withToken($token)->withHeaders($recent)->postJson($urgeUrl, ['reason' => '人工重复催单测试'])
            ->assertOk();
        $this->assertSame(1, $delivery->pushRecords()->where('action', YunlabaPushRecord::ACTION_URGE)->count());

        $this->withToken($token)->withHeaders($recent)->postJson("/api/v1/admin/yunlaba/deliveries/{$delivery->public_id}/cancel", [
            'reason' => '人工撤单测试',
        ])->assertOk()->assertJsonPath('data.push_record.action', YunlabaPushRecord::ACTION_CANCEL);

        $this->assertDatabaseHas('operation_logs', ['action' => 'yunlaba.delivery.manual_urge', 'subject_id' => $delivery->public_id]);
        $this->assertDatabaseHas('operation_logs', ['action' => 'yunlaba.delivery.manual_cancel', 'subject_id' => $delivery->public_id]);
    }

    public function test_reconcile_command_marks_only_stale_active_deliveries_timeout(): void
    {
        $mapping = $this->campusMapping();
        $staleOrder = $this->expressOrder('EP-YUN-STALE-001', ExpressPickupOrder::STATUS_PICKED_UP);
        $stale = YunlabaDelivery::query()->create([
            'mapping_id' => $mapping->id,
            'express_pickup_order_id' => $staleOrder->id,
            'external_order_no' => $staleOrder->order_no,
            'status' => YunlabaDelivery::STATUS_DELIVERING,
            'last_event_at' => now()->subHours(10),
        ]);
        $freshOrder = $this->expressOrder('EP-YUN-FRESH-001', ExpressPickupOrder::STATUS_PICKED_UP);
        $fresh = YunlabaDelivery::query()->create([
            'mapping_id' => $mapping->id,
            'express_pickup_order_id' => $freshOrder->id,
            'external_order_no' => $freshOrder->order_no,
            'status' => YunlabaDelivery::STATUS_DELIVERING,
            'last_event_at' => now()->subMinutes(5),
        ]);
        $pendingOrder = $this->expressOrder('EP-YUN-PENDING-001', ExpressPickupOrder::STATUS_PENDING_ACCEPT);
        $pending = YunlabaDelivery::query()->create([
            'mapping_id' => $mapping->id,
            'express_pickup_order_id' => $pendingOrder->id,
            'external_order_no' => $pendingOrder->order_no,
            'status' => YunlabaDelivery::STATUS_PENDING,
        ]);
        // 已成功推送但长期无接单回调的待推送单应兜底超时。
        $pushedOrder = $this->expressOrder('EP-YUN-PENDING-PUSHED-001', ExpressPickupOrder::STATUS_PENDING_ACCEPT);
        $pushedPending = YunlabaDelivery::query()->create([
            'mapping_id' => $mapping->id,
            'express_pickup_order_id' => $pushedOrder->id,
            'external_order_no' => $pushedOrder->order_no,
            'status' => YunlabaDelivery::STATUS_PENDING,
        ]);
        $pushedPending->pushRecords()->create([
            'idempotency_key' => 'yunlaba:create:'.$pushedPending->public_id.':reconcile-test',
            'action' => YunlabaPushRecord::ACTION_CREATE,
            'status' => YunlabaPushRecord::STATUS_SUCCEEDED,
        ]);
        DB::table('yunlaba_deliveries')->where('id', $pushedPending->id)->update(['updated_at' => now()->subHours(10)]);

        $this->artisan('yunlaba:reconcile-deliveries', ['--hours' => 6])->assertSuccessful();

        $this->assertSame(YunlabaDelivery::STATUS_TIMEOUT, $stale->fresh()->status);
        $this->assertSame(YunlabaDelivery::STATUS_DELIVERING, $fresh->fresh()->status);
        $this->assertSame(YunlabaDelivery::STATUS_PENDING, $pending->fresh()->status);
        $this->assertSame(YunlabaDelivery::STATUS_TIMEOUT, $pushedPending->fresh()->status);
    }

    public function test_store_update_dispatches_async_yunlaba_sync_job(): void
    {
        [, $store] = $this->storeOrder('O-YUN-SYNC-JOB-001', '异步同步门店');
        $managerToken = $this->managerToken($this->user, $store);
        Queue::fake();

        $this->withToken($managerToken)->putJson('/api/v1/store-manager/store', [
            'description' => '异步同步门店资料测试',
        ])->assertOk();

        Queue::assertPushed(
            SyncYunlabaStoreInfoJob::class,
            fn (SyncYunlabaStoreInfoJob $job): bool => $job->storeId === $store->id,
        );
    }

    public function test_create_payload_uses_daily_sequence_per_mapping(): void
    {
        $this->campusMapping();
        $first = $this->expressOrder('EP-YUN-SEQ-001', ExpressPickupOrder::STATUS_PENDING_ACCEPT);
        $second = $this->expressOrder('EP-YUN-SEQ-002', ExpressPickupOrder::STATUS_PENDING_ACCEPT);
        Queue::fake();
        Http::fake(['https://pao.ylb.io/shop/message/open' => Http::response(['body' => ['code' => 0]])]);
        $service = app(YunlabaPushService::class);
        $firstRecord = $service->queueExpressCreate($first);
        $secondRecord = $service->queueExpressCreate($second);

        $service->dispatch($firstRecord->id);
        $service->dispatch($secondRecord->id);

        $sequences = [];
        Http::assertSent(function ($request) use (&$sequences): bool {
            $body = json_decode((string) ($request['body'] ?? ''), true);
            if (is_array($body)) {
                $sequences[] = $body['day_seq'] ?? null;
            }

            return true;
        });
        $this->assertSame([1, 2], $sequences);
    }

    public function test_create_payload_uses_recipient_coordinates_and_platform_order_id(): void
    {
        [, $store] = $this->storeOrder('O-YUN-PAYLOAD-001', '载荷门店');
        $order = Order::query()->where('order_no', 'O-YUN-PAYLOAD-001')->firstOrFail();
        $order->update(['address_snapshot' => [
            'recipient_name' => '张同学',
            'phone' => '13800000000',
            'province' => '江西省',
            'city' => '赣州市',
            'detail' => '学生公寓 3 号楼',
            'latitude' => '30.123456',
            'longitude' => '120.654321',
        ]]);
        $this->storeMapping($store, 'payload-shop');
        Http::fake(['https://pao.ylb.io/shop/message/open' => Http::response(['body' => ['code' => 0]])]);
        $service = app(YunlabaPushService::class);
        $delivery = $service->prepareStoreDeliveries($order->fresh('items'))->firstOrFail();
        $record = $delivery->pushRecords()->where('action', YunlabaPushRecord::ACTION_CREATE)->firstOrFail();
        $service->dispatch($record->id);

        Http::assertSent(function ($request) use ($order, $delivery): bool {
            $body = json_decode((string) ($request['body'] ?? ''), true);

            return is_array($body)
                && ($body['shop_id'] ?? null) === 'payload-shop'
                && ctype_digit((string) ($body['order_id'] ?? ''))
                && strlen((string) ($body['order_id'] ?? '')) === 10
                && ($body['order_id'] ?? null) !== (string) $delivery->id
                && is_string($body['created_time'] ?? null)
                && ($body['extra_platform_order_id'] ?? null) === $order->order_no
                && ($body['recipient_latitude'] ?? null) === '30.123456'
                && ($body['recipient_longitude'] ?? null) === '120.654321';
        });
    }

    private function userToken(User $user): string
    {
        $device = UserDevice::query()->create([
            'user_id' => $user->id,
            'device_fingerprint_hash' => hash('sha256', 'yunlaba-device-'.$user->id),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'yunlaba-refresh-'.$user->id),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        return app(AccessTokenService::class)->issue($user, $session)['token'];
    }

    private function managerToken(User $user, Store $store): string
    {
        return $this->withToken($this->userToken($user))
            ->postJson("/api/v1/me/stores/{$store->public_id}/manager-session")
            ->assertCreated()->json('data.access_token');
    }

    private function adminToken(string $role, string $account): string
    {
        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => $account,
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', $role)->value('id'));

        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account,
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');
    }

    private function campusMapping(): YunlabaStoreMapping
    {
        return YunlabaStoreMapping::query()->create([
            'kind' => YunlabaStoreMapping::KIND_CAMPUS,
            'campus_id' => $this->campus->id,
            'source' => 'source-test',
            'uuid' => 'campus-uuid',
            'external_shop_id' => 'campus-shop',
            'status' => YunlabaStoreMapping::STATUS_ACTIVE,
        ]);
    }

    private function storeMapping(Store $store, string $externalId): YunlabaStoreMapping
    {
        return YunlabaStoreMapping::query()->create([
            'kind' => YunlabaStoreMapping::KIND_STORE,
            'store_id' => $store->id,
            'campus_id' => $this->campus->id,
            'source' => 'source-test',
            'uuid' => $externalId.'-uuid',
            'external_shop_id' => $externalId,
            'status' => YunlabaStoreMapping::STATUS_ACTIVE,
        ]);
    }

    private function expressOrder(string $orderNo, string $status): ExpressPickupOrder
    {
        return ExpressPickupOrder::query()->create([
            'order_no' => $orderNo,
            'campus_id' => $this->campus->id,
            'user_id' => $this->user->id,
            'status' => $status,
            'pickup_site' => '菜鸟驿站',
            'pickup_code' => '8-2-3021',
            'package_info' => '纸箱小件',
            'package_count' => 1,
            'deliver_building' => '学生公寓 3 号楼',
            'deliver_address' => '3-412',
            'contact_name' => '张同学',
            'contact_phone' => '13800000000',
            'reward_cents' => 600,
            'total_cents' => 600,
            'paid_at' => $status === ExpressPickupOrder::STATUS_PENDING_PAYMENT ? null : now(),
            'paid_amount_cents' => $status === ExpressPickupOrder::STATUS_PENDING_PAYMENT ? null : 600,
        ]);
    }

    /** @return array{Order, Store} */
    private function storeOrder(string $orderNo, string $storeName): array
    {
        $previewId = DB::table('checkout_previews')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'user_id' => $this->user->id,
            'token_hash' => hash('sha256', $orderNo.'-token'),
            'request_hash' => hash('sha256', $orderNo.'-request'),
            'request_snapshot' => '{}',
            'pricing_snapshot' => '{}',
            'expires_at' => now()->addMinutes(5),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $batchId = DB::table('order_batches')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'batch_no' => 'B-'.$orderNo,
            'user_id' => $this->user->id,
            'client_platform' => 'h5',
            'capability_version' => 1,
            'status' => 'active',
            'idempotency_key_hash' => hash('sha256', $orderNo.'-batch'),
            'checkout_preview_id' => $previewId,
            'items_cash_amount' => 1000,
            'items_points' => 0,
            'cash_discount_amount' => 0,
            'points_discount' => 0,
            'shipping_amount' => 0,
            'payable_cash_amount' => 1000,
            'payable_points' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $order = Order::query()->create([
            'campus_id' => $this->campus->id,
            'order_no' => $orderNo,
            'order_batch_id' => $batchId,
            'user_id' => $this->user->id,
            'fulfillment_type' => 'logistics',
            'status' => 'pending_fulfillment',
            'cash_payment_method' => 'wallet',
            'store_fulfillment_mode' => 'delivery',
            'address_snapshot' => [
                'recipient_name' => '张同学',
                'phone' => '13800000000',
                'province' => '江西省',
                'city' => '赣州市',
                'detail' => '学生公寓 3 号楼',
            ],
            'items_cash_amount' => 1000,
            'items_points' => 0,
            'cash_discount_amount' => 0,
            'points_discount' => 0,
            'shipping_amount' => 0,
            'payable_cash_amount' => 1000,
            'payable_points' => 0,
            'paid_wallet_amount' => 1000,
            'paid_external_amount' => 0,
            'paid_points' => 0,
            'paid_at' => now(),
        ]);
        $store = $this->store($storeName);
        $this->storeItem($order, $store, 1);

        return [$order->fresh('items'), $store];
    }

    private function store(string $name): Store
    {
        $store = Store::query()->create([
            'owner_user_id' => $this->user->id,
            'campus_id' => $this->campus->id,
            'name' => $name,
            'contact_phone' => '13800000000',
            'address' => '东区生活广场',
            'status' => Store::STATUS_ACTIVE,
            'support_delivery' => true,
        ]);
        StoreMember::query()->create([
            'store_id' => $store->id,
            'user_id' => $this->user->id,
            'role' => StoreMember::ROLE_OWNER,
            'status' => 'active',
        ]);

        return $store;
    }

    private function storeItem(Order $order, Store $store, int $quantity): OrderItem
    {
        return OrderItem::query()->create([
            'order_id' => $order->id,
            'store_id' => $store->id,
            'store_name' => $store->name,
            'product_public_id' => (string) Str::ulid(),
            'sku_public_id' => (string) Str::ulid(),
            'product_name' => $store->name.'商品',
            'sku_name' => '标准款',
            'specs_snapshot' => [],
            'purchase_mode' => 'cash',
            'fulfillment_type' => 'logistics',
            'quantity' => $quantity,
            'unit_cash_amount' => 1000,
            'unit_points' => 0,
            'cash_subtotal' => 1000 * $quantity,
            'points_subtotal' => 0,
            'paid_cash_amount' => 1000 * $quantity,
            'paid_points' => 0,
            'purchase_limit_snapshot' => [],
        ]);
    }

    /** @return array<string, mixed> */
    private function signedCallback(string $orderNo, string $status, string $eventTime): array
    {
        $body = json_encode([
            'order_id' => $orderNo,
            'delivery_status' => $status,
            'event_time' => $eventTime,
            'rider_name' => '骑手张三',
            'rider_phone' => '13811112222',
            'latitude' => '25.1234567',
            'longitude' => '114.1234567',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $this->signedEnvelope($body);
    }

    private function signedEnvelope(string $body, string $cmd = 'order.DeliveryStateSync'): array
    {
        $envelope = [
            'source' => 'source-test',
            'cmd' => $cmd,
            'version' => 'v1.0',
            'timestamp' => (string) time(),
            'body' => $body,
        ];
        ksort($envelope);
        $canonical = implode('&', array_map(
            static fn (string $key, mixed $value): string => $key.'='.(string) $value,
            array_keys($envelope),
            array_values($envelope),
        ));
        $envelope['sign'] = strtoupper(md5($canonical.'secret-test'));

        return $envelope;
    }
}
