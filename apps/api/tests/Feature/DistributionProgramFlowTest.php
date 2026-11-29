<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Distribution\Models\DistributionApplication;
use App\Modules\Distribution\Models\DistributionCommission;
use App\Modules\Distribution\Models\DistributionDistributor;
use App\Modules\Distribution\Services\DistributionAttributionService;
use App\Modules\Distribution\Services\DistributionCommissionService;
use App\Modules\Legal\Http\Middleware\RequireLegalConsent;
use App\Modules\Operations\Models\FeatureFlag;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Product\Models\Product;
use App\Modules\Product\Models\ProductCategory;
use App\Modules\Product\Models\ProductSku;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DistributionProgramFlowTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->campus = Campus::query()->firstOrFail();
        $this->admin = AdminUser::query()->create([
            'account' => 'distribution-program-admin',
            'display_name' => '分销项目测试管理员',
            'password' => 'AdminPassword12345!',
        ]);
        FeatureFlag::query()->where('code', 'module_distribution')->update([
            'mode' => 'enabled', 'rollout_percentage' => 100,
        ]);
    }

    public function test_application_review_creates_active_distributor_with_invite_binding(): void
    {
        $parent = $this->user('parent-agent');
        $parentDistributor = $this->distributor($parent);
        $applicant = $this->user('applicant');

        $this->withToken($this->token($applicant))->postJson('/api/v1/me/distribution/applications', [
            'real_name' => '张三',
            'contact_phone' => '13800000001',
            'invite_code' => $parentDistributor->invite_code,
        ])->assertCreated()->assertJsonPath('data.application.status', 'pending');

        $application = DistributionApplication::query()->where('user_id', $applicant->id)->firstOrFail();
        $this->assertSame($parent->id, (int) $application->parent_user_id);

        $this->withToken($this->adminToken('operations_admin', 'dist-review-approve'))
            ->postJson('/api/v1/admin/distribution/applications/'.$application->public_id.'/review', [
                'decision' => 'approve',
                'reason' => '审核通过分销员申请',
            ])->assertOk();

        $distributor = DistributionDistributor::query()->where('user_id', $applicant->id)->firstOrFail();
        $this->assertSame(DistributionDistributor::STATUS_ACTIVE, $distributor->status);
        $this->assertSame($parent->id, (int) $distributor->parent_user_id);
        $this->assertNotEmpty($distributor->invite_code);
        $this->assertSame(DistributionApplication::STATUS_APPROVED, $application->refresh()->status);
    }

    public function test_rejected_application_requires_remark(): void
    {
        $parentDistributor = $this->distributor($this->user('reject-parent'));
        $applicant = $this->user('reject-applicant');
        $this->withToken($this->token($applicant))->postJson('/api/v1/me/distribution/applications', [
            'real_name' => '李四',
            'contact_phone' => '13800000002',
            'invite_code' => $parentDistributor->invite_code,
        ])->assertCreated();

        $application = DistributionApplication::query()->where('user_id', $applicant->id)->firstOrFail();
        $adminToken = $this->adminToken('operations_admin', 'dist-review-reject');

        $this->withToken($adminToken)
            ->postJson('/api/v1/admin/distribution/applications/'.$application->public_id.'/review', [
                'decision' => 'reject',
                'reason' => '驳回分销员申请',
            ])->assertUnprocessable();

        $this->withToken($adminToken)
            ->postJson('/api/v1/admin/distribution/applications/'.$application->public_id.'/review', [
                'decision' => 'reject',
                'remark' => '资料不完整，请补充后重新申请。',
                'reason' => '驳回分销员申请',
            ])->assertOk();

        $this->assertSame(DistributionApplication::STATUS_REJECTED, $application->refresh()->status);
        $this->assertNull(DistributionDistributor::query()->where('user_id', $applicant->id)->first());
    }

    public function test_parent_chain_only_pays_two_levels(): void
    {
        $top = $this->user('top-agent');
        $middle = $this->user('middle-agent');
        $sharer = $this->user('sharer-agent');
        $topDistributor = $this->distributor($top);
        $middleDistributor = $this->distributor($middle, $topDistributor);
        $this->distributor($sharer, $middleDistributor);

        [$product, $sku] = $this->product(1000, 500);
        $buyer = $this->user('chain-buyer');
        [$snapshot] = $this->attribute($sharer, $buyer, $product);

        $this->assertSame($sharer->id, $snapshot['l1_user_id']);
        $this->assertSame($middle->id, $snapshot['l2_user_id']);

        [$order] = $this->order($buyer, $sku, 10000, 0, $snapshot);
        app(DistributionCommissionService::class)->settle($order);

        $this->assertSame(1, DistributionCommission::query()->where('beneficiary_user_id', $sharer->id)->count());
        $this->assertSame(1, DistributionCommission::query()->where('beneficiary_user_id', $middle->id)->count());
        $this->assertSame(0, DistributionCommission::query()->where('beneficiary_user_id', $top->id)->count());
    }

    public function test_level_coefficient_applies_to_effective_bps_and_is_snapshotted(): void
    {
        $sharer = $this->user('level-agent');
        $this->distributor($sharer, null, 'D2');
        [$product, $sku] = $this->product(1000, 0);
        $buyer = $this->user('level-buyer');
        [$snapshot] = $this->attribute($sharer, $buyer, $product);

        $this->assertSame(1000, $snapshot['l1_bps']);
        $this->assertSame(1100, $snapshot['l1_rate_bps']);
        $this->assertSame(1100, $snapshot['l1_coefficient_milli']);
        $this->assertSame('D2', $snapshot['l1_level_code']);

        [$order, $item] = $this->order($buyer, $sku, 10000, 0, $snapshot);
        app(DistributionCommissionService::class)->settle($order);

        $commission = DistributionCommission::query()->where('order_item_id', $item->id)->where('level', 1)->firstOrFail();
        $this->assertSame(1100, (int) $commission->rate_bps);
        $this->assertSame(1000, (int) $commission->base_rate_bps);
        $this->assertSame(1100, (int) $commission->coefficient_milli);
        $this->assertSame('D2', $commission->beneficiary_level_code);
        $this->assertSame(1100, (int) $commission->commission_amount);

        // 升级后既有佣金不回溯
        DistributionDistributor::query()->where('user_id', $sharer->id)->update(['level_code' => 'D3']);
        $this->assertSame(1100, (int) $commission->refresh()->rate_bps);
    }

    public function test_disabled_distributor_stops_new_commissions(): void
    {
        $sharer = $this->user('disabled-agent');
        $this->distributor($sharer, null, 'D1', DistributionDistributor::STATUS_DISABLED);
        [$product, $sku] = $this->product(1000, 0);
        $buyer = $this->user('disabled-buyer');

        $attribution = app(DistributionAttributionService::class);
        $share = $attribution->issue($sharer, 'platform', $product->public_id, $this->campus->id);
        $attribution->claim($buyer, $share['share_token'], $product->public_id, $this->campus->id);
        $this->assertNull($attribution->snapshot($buyer, 'platform', $product, $this->campus->id));

        // 手写历史快照也不应为已停用分销员产生新佣金
        [$order] = $this->order($buyer, $sku, 10000, 0, [
            'l1_user_id' => $sharer->id, 'l1_bps' => 1000,
            'l2_user_id' => null, 'l2_bps' => 0,
        ]);
        app(DistributionCommissionService::class)->settle($order);
        $this->assertSame(0, DistributionCommission::query()->where('beneficiary_user_id', $sharer->id)->count());
    }

    public function test_master_switch_off_returns_null_snapshot_and_blocks_share(): void
    {
        $sharer = $this->user('switch-agent');
        $this->distributor($sharer);
        [$product] = $this->product(1000, 0);
        $buyer = $this->user('switch-buyer');
        $attribution = app(DistributionAttributionService::class);
        $share = $attribution->issue($sharer, 'platform', $product->public_id, $this->campus->id);
        $attribution->claim($buyer, $share['share_token'], $product->public_id, $this->campus->id);

        $this->withToken($this->adminToken('operations_admin', 'dist-settings-switch'))
            ->putJson('/api/v1/admin/distribution/settings', [
                'enabled' => false,
                'reason' => '暂停分销业务总开关',
            ])->assertOk();

        $this->assertNull(app(DistributionAttributionService::class)->snapshot($buyer, 'platform', $product, $this->campus->id));
        // 分享接口另有法务同意门槛，这里只验证分销总开关本身的拦截
        $this->withoutMiddleware(RequireLegalConsent::class);
        $this->withToken($this->token($sharer))
            ->postJson('/api/v1/me/distribution/share-tokens', [
                'product_type' => 'platform',
                'product_id' => $product->public_id,
            ])->assertStatus(422)
            ->assertJsonPath('code', 'DISTRIBUTION_DISABLED');
    }

    public function test_campus_agent_cannot_manage_distributors(): void
    {
        $distributor = $this->distributor($this->user('campus-agent-target'));
        $agentToken = $this->adminToken('campus_agent', 'dist-campus-agent');

        $this->withToken($agentToken)
            ->patchJson('/api/v1/admin/distribution/distributors/'.$distributor->public_id, [
                'status' => 'disabled',
                'reason' => '校区代理尝试停用分销员',
            ])->assertForbidden();
    }

    /**
     * 通过分享与领取生成归因快照。
     *
     * @return array{0: array<string, mixed>}
     */
    private function attribute(User $sharer, User $buyer, Product $product): array
    {
        $attribution = app(DistributionAttributionService::class);
        $share = $attribution->issue($sharer, 'platform', $product->public_id, $this->campus->id);
        $attribution->claim($buyer, $share['share_token'], $product->public_id, $this->campus->id);
        $snapshot = $attribution->snapshot($buyer, 'platform', $product, $this->campus->id);
        $this->assertIsArray($snapshot);

        return [$snapshot];
    }

    private function user(string $nickname): User
    {
        return User::factory()->create([
            'campus_id' => $this->campus->id,
            'nickname' => $nickname,
            'grade_year' => 2025,
            'major' => '计算机科学',
        ]);
    }

    private function token(User $user): string
    {
        $device = UserDevice::query()->create([
            'user_id' => $user->id,
            'device_fingerprint_hash' => hash('sha256', 'dist-program-device-'.$user->id),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'dist-program-refresh-'.$user->id),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        return app(AccessTokenService::class)->issue($user, $session)['token'];
    }

    private function distributor(
        User $user,
        ?DistributionDistributor $parent = null,
        string $levelCode = 'D1',
        string $status = DistributionDistributor::STATUS_ACTIVE,
    ): DistributionDistributor {
        return DistributionDistributor::query()->create([
            'user_id' => $user->id,
            'campus_id' => $this->campus->id,
            'parent_user_id' => $parent?->user_id,
            'invite_code' => strtoupper(Str::random(8)),
            'level_code' => $levelCode,
            'status' => $status,
            'approved_at' => now(),
        ]);
    }

    /** @return array{0:Product,1:ProductSku} */
    private function product(int $level1Bps, int $level2Bps): array
    {
        $category = ProductCategory::query()->firstOrCreate(
            ['slug' => 'distribution-program-tests'],
            ['name' => '分销项目测试分类', 'status' => 'active', 'sort_order' => 1],
        );
        $product = Product::query()->create([
            'product_category_id' => $category->id, 'name' => '分销项目测试商品 '.Str::random(6),
            'description' => '用于验证分销项目能力。', 'status' => 'on_sale', 'published_at' => now(),
            'idempotency_key_hash' => hash('sha256', (string) Str::ulid()), 'created_by_admin_id' => $this->admin->id,
            'distribution_l1_bps' => $level1Bps, 'distribution_l2_bps' => $level2Bps,
        ]);
        $sku = ProductSku::query()->create([
            'product_id' => $product->id, 'sku_code' => 'DISTP-'.strtoupper(Str::random(10)),
            'name' => '标准款', 'specs' => ['规格' => '标准'], 'fulfillment_type' => 'no_logistics',
        ]);

        return [$product, $sku];
    }

    /** @return array{0:Order,1:OrderItem} */
    private function order(User $buyer, ProductSku $sku, int $paidCash, int $paidPoints, ?array $snapshot): array
    {
        $key = (string) Str::ulid();
        $previewId = DB::table('checkout_previews')->insertGetId([
            'public_id' => $key, 'user_id' => $buyer->id,
            'token_hash' => hash('sha256', 'token-'.$key), 'request_hash' => hash('sha256', 'request-'.$key),
            'request_snapshot' => '{}', 'pricing_snapshot' => '{}',
            'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $batchId = DB::table('order_batches')->insertGetId([
            'public_id' => (string) Str::ulid(), 'batch_no' => 'DB'.$key, 'user_id' => $buyer->id,
            'client_platform' => 'h5-browser', 'capability_version' => 1, 'status' => 'paid',
            'idempotency_key_hash' => hash('sha256', 'batch-'.$key), 'checkout_preview_id' => $previewId,
            'items_cash_amount' => $paidCash, 'items_points' => $paidPoints,
            'cash_discount_amount' => 0, 'points_discount' => 0, 'shipping_amount' => 0,
            'payable_cash_amount' => $paidCash, 'payable_points' => $paidPoints,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $order = Order::query()->create([
            'campus_id' => $buyer->campus_id, 'order_no' => 'DO'.$key, 'order_batch_id' => $batchId,
            'user_id' => $buyer->id, 'fulfillment_type' => $sku->fulfillment_type,
            'status' => 'completed', 'cash_payment_method' => 'wallet',
            'items_cash_amount' => $paidCash, 'items_points' => $paidPoints,
            'cash_discount_amount' => 0, 'points_discount' => 0, 'shipping_amount' => 0,
            'payable_cash_amount' => $paidCash, 'payable_points' => $paidPoints,
            'paid_wallet_amount' => $paidCash, 'paid_points' => $paidPoints,
            'paid_at' => now(), 'completed_at' => now(),
        ]);
        $item = OrderItem::query()->create([
            'order_id' => $order->id,
            'product_sku_id' => $sku->id,
            'product_public_id' => $sku->product->public_id, 'sku_public_id' => $sku->public_id,
            'product_name' => $sku->product->name, 'sku_name' => $sku->name, 'specs_snapshot' => $sku->specs ?? [],
            'purchase_mode' => $paidPoints > 0 ? 'cash_points' : 'cash', 'fulfillment_type' => $sku->fulfillment_type,
            'quantity' => 1, 'unit_cash_amount' => $paidCash, 'unit_points' => $paidPoints,
            'cash_subtotal' => $paidCash, 'points_subtotal' => $paidPoints,
            'shipping_allocated' => 0, 'paid_cash_amount' => $paidCash, 'paid_points' => $paidPoints,
            'purchase_limit_snapshot' => [], 'distribution_snapshot' => $snapshot,
        ]);

        return [$order, $item];
    }

    private function adminToken(string $role, string $account): string
    {
        $admin = AdminUser::query()->create([
            'account' => $account, 'display_name' => $account, 'password' => 'AdminPassword12345!',
        ]);
        $admin->roles()->attach(Role::query()->where('code', $role)->value('id'));

        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account, 'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');
    }
}
