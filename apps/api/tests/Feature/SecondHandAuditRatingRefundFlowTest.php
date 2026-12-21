<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Account\Models\UserAssetAccount;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Permission;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use App\Modules\SecondHand\Models\SecondHandItem;
use App\Modules\SecondHand\Models\SecondHandOrder;
use App\Modules\SecondHand\Models\SecondHandRefund;
use App\Modules\Upload\Models\UploadedFile;
use Database\Seeders\LegalDocumentSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SecondHandAuditRatingRefundFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LegalDocumentSeeder::class);
        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);
    }

    public function test_item_requires_audit_before_listing(): void
    {
        [$seller, $sellerToken] = $this->loginAndConsent('13800138001');
        [$buyer, $buyerToken] = $this->loginAndConsent('13800138002');
        [$admin, $adminToken] = $this->loginAdmin();

        // 发布闲置，默认进入待审核
        $item = $this->withToken($sellerToken)->postJson('/api/v1/second-hand/items', [
            'title' => '九成新 iPhone 15 Pro',
            'description' => '自用无拆修，电池健康度 92%',
            'price' => 3999.99,
            'condition' => 'like_new',
        ])->assertCreated()->assertJsonPath('data.audit_status', 'pending');

        $itemId = $item->json('data.id');

        // 待审核商品不出现在公开列表
        $this->getJson('/api/v1/second-hand/items')->assertOk()
            ->assertJsonCount(0, 'data.items');

        // 非本人（另一个用户）查看详情 404
        $this->withToken($buyerToken)->getJson('/api/v1/second-hand/items/'.$itemId)->assertNotFound();

        // 本人可查看
        $this->withToken($sellerToken)->getJson('/api/v1/second-hand/items/'.$itemId)->assertOk();

        // 管理员审核通过
        $this->withToken($adminToken)->getJson('/api/v1/admin/second-hand/items?audit_status=pending')
            ->assertOk()->assertJsonCount(1, 'data.items');

        $this->withToken($adminToken)->postJson('/api/v1/admin/second-hand/items/'.$itemId.'/review', [
            'decision' => 'approve',
        ])->assertOk()->assertJsonPath('data.audit_status', 'approved');

        // 审核后出现在公开列表（匿名访问：上一行管理员令牌残留在默认头，需显式去掉）
        unset($this->defaultHeaders['Authorization']);
        $this->getJson('/api/v1/second-hand/items')->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $itemId);
    }

    public function test_uploaded_photos_and_retained_transaction_cover(): void
    {
        [$seller, $sellerToken] = $this->loginAndConsent('13800138002');
        [, $buyerToken] = $this->loginAndConsent('13800138003');
        [, $adminToken] = $this->loginAdmin();
        $disk = Storage::fake('local');
        $disk->put('tests/image.png', 'photo');
        $file = UploadedFile::create([
            'owner_user_id' => $seller->id, 'purpose' => 'second_hand', 'original_name' => 'image.png', 'extension' => 'png',
            'declared_mime' => 'image/png', 'detected_mime' => 'image/png', 'declared_size' => 5, 'actual_size' => 5,
            'sha256' => hash('sha256', 'photo'), 'disk' => 'local', 'quarantine_path' => 'tests/image.png', 'status' => 'clean',
            'idempotency_key_hash' => hash('sha256', 'photo'), 'ticket_expires_at' => now()->addHour(), 'uploaded_at' => now(), 'scanned_at' => now(),
        ]);
        $payload = ['title' => '木书架', 'price' => 100];
        $path = '/api/v1/second-hand/items';
        $item = $this->withToken($sellerToken)->postJson($path, $payload + ['cover' => $file->public_id])->assertCreated()->json('data.id');
        $this->putJson("$path/$item", $payload + ['cover' => null, 'images' => []])->assertOk()->assertJsonPath('data.cover', null);
        $this->putJson("$path/$item", $payload + ['images' => [$file->public_id]])->assertOk();
        $this->withToken($adminToken)->postJson("/api/v1/admin/second-hand/items/$item/review", ['decision' => 'approve'])->assertOk();
        $url = $this->withToken($buyerToken)->getJson($path)->assertOk()->assertJsonPath('data.items.0.cover', $file->public_id)->json('data.items.0.cover_url');
        $this->get($url)->assertOk()->assertStreamedContent('photo');
        $detailUrl = $this->getJson("$path/$item")->assertOk()->json('data.photo_urls.'.$file->public_id);
        $this->get($detailUrl)->assertOk()->assertStreamedContent('photo');
        $chat = $this->postJson('/api/v1/chat/conversations', [
            'user_id' => $seller->public_id, 'item_id' => $item,
        ])->assertOk()->json('data.id');
        $this->getJson('/api/v1/chat/conversations')->assertOk()->assertJsonPath('data.items.0.item.cover', $file->public_id);
        $chatUrl = $this->getJson("/api/v1/chat/conversations/$chat/messages")->assertOk()->json('data.conversation.item.cover_url');
        $this->get($chatUrl)->assertOk()->assertStreamedContent('photo');
        $order = $this->postJson('/api/v1/second-hand/orders', ['item_id' => $item])->assertCreated()->json('data.id');
        SecondHandItem::where('public_id', $item)->update(['status' => 'off_shelf', 'images' => '[]']);
        $this->get($url)->assertNotFound();
        $orderUrl = $this->getJson('/api/v1/second-hand/orders/'.$order)->assertOk()->json('data.cover_url');
        $this->get($orderUrl)->assertOk()->assertStreamedContent('photo');
        $file->update(['status' => 'rejected']);
        $this->get($orderUrl)->assertNotFound();
    }

    public function test_gallery_cover_snapshot_in_chat_and_order(): void
    {
        [$seller, $sellerToken] = $this->loginAndConsent('13800138002');
        [$buyer, $buyerToken] = $this->loginAndConsent('13800138003');
        [$admin, $adminToken] = $this->loginAdmin();

        $cover = (string) Str::ulid();

        // 卖家发布并审核通过
        $item = $this->withToken($sellerToken)->postJson('/api/v1/second-hand/items', [
            'title' => '测试商品',
            'price' => 100, 'images' => [$cover],
        ])->assertCreated();
        $this->withToken($adminToken)->postJson('/api/v1/admin/second-hand/items/'.$item->json('data.id').'/review', ['decision' => 'approve'])->assertOk();

        // 买家下单并支付
        $order = $this->withToken($buyerToken)->postJson('/api/v1/second-hand/orders', [
            'item_id' => $item->json('data.id'),
        ])->assertCreated();

        SecondHandItem::where('public_id', $item->json('data.id'))
            ->update(['title' => '已下架', 'status' => 'off_shelf', 'images' => '[]']);
        $this->getJson('/api/v1/second-hand/orders/'.$order->json('data.id'))->assertOk()
            ->assertJsonPath('data.cover', $cover)->assertJsonPath('data.title', '测试商品');
    }

    public function test_rating_after_order_completion(): void
    {
        [$seller, $sellerToken] = $this->loginAndConsent('13800138002');
        [$buyer, $buyerToken] = $this->loginAndConsent('13800138003');
        [$admin, $adminToken] = $this->loginAdmin();

        $this->depositWallet($buyer, 10000);

        // 卖家发布并审核通过
        $item = $this->withToken($sellerToken)->postJson('/api/v1/second-hand/items', [
            'title' => '测试商品',
            'price' => 100,
        ])->assertCreated();
        $this->withToken($adminToken)->postJson('/api/v1/admin/second-hand/items/'.$item->json('data.id').'/review', ['decision' => 'approve'])->assertOk();

        // 买家下单并支付
        $order = $this->withToken($buyerToken)->postJson('/api/v1/second-hand/orders', [
            'item_id' => $item->json('data.id'),
        ])->assertCreated();

        $this->withToken($buyerToken)->postJson('/api/v1/second-hand/orders/'.$order->json('data.id').'/pay')->assertOk();

        // 卖家发货
        $this->withToken($sellerToken)->postJson('/api/v1/second-hand/orders/'.$order->json('data.id').'/ship')->assertOk();

        // 买家收货
        $this->withToken($buyerToken)->postJson('/api/v1/second-hand/orders/'.$order->json('data.id').'/complete')->assertOk();

        // 买家评价卖家
        $rating = $this->withToken($buyerToken)->postJson('/api/v1/second-hand/orders/'.$order->json('data.id').'/rate', [
            'score' => 5,
            'content' => '商品和描述一致，卖家发货快',
        ])->assertCreated()->assertJsonPath('data.score', 5);

        // 卖家回复评价
        $this->withToken($sellerToken)->putJson('/api/v1/second-hand/ratings/'.$rating->json('data.id').'/reply', [
            'reply_content' => '感谢支持！',
        ])->assertOk()->assertJsonPath('data.reply_content', '感谢支持！');

        // 查看用户评价列表
        $this->getJson('/api/v1/users/'.$seller->public_id.'/second-hand-ratings')
            ->assertOk()->assertJsonPath('data.average_score', 5);
    }

    public function test_refund_flow_with_seller_approve(): void
    {
        [$seller, $sellerToken] = $this->loginAndConsent('13800138004');
        [$buyer, $buyerToken] = $this->loginAndConsent('13800138005');
        [$admin, $adminToken] = $this->loginAdmin();

        // 准备钱包余额
        $this->depositWallet($buyer, 10000);

        // 发布并审核通过
        $item = $this->withToken($sellerToken)->postJson('/api/v1/second-hand/items', [
            'title' => '退款测试商品',
            'price' => 50,
        ])->assertCreated();
        $this->withToken($adminToken)->postJson('/api/v1/admin/second-hand/items/'.$item->json('data.id').'/review', ['decision' => 'approve'])->assertOk();

        // 下单并支付
        $order = $this->withToken($buyerToken)->postJson('/api/v1/second-hand/orders', [
            'item_id' => $item->json('data.id'),
        ])->assertCreated();
        $this->withToken($buyerToken)->postJson('/api/v1/second-hand/orders/'.$order->json('data.id').'/pay')->assertOk();

        $orderId = $order->json('data.id');

        // 买家申请退款
        $refund = $this->withToken($buyerToken)->postJson('/api/v1/second-hand/orders/'.$orderId.'/refund', [
            'reason' => '商品与描述不符',
            'images' => [],
        ])->assertCreated()->assertJsonPath('data.status', 'pending');

        $refundId = $refund->json('data.id');

        // 卖家同意退款
        $this->withToken($sellerToken)->postJson('/api/v1/second-hand/orders/'.$orderId.'/refund/respond', [
            'action' => 'approve',
            'seller_note' => '同意退款',
        ])->assertOk()->assertJsonPath('data.status', 'seller_approved');

        // 订单状态变为 refunded
        $this->withToken($buyerToken)->getJson('/api/v1/second-hand/orders/'.$orderId)
            ->assertOk()->assertJsonPath('data.status', 'refunded');

        // 买家钱包余额恢复
        $buyer->refresh();
        $this->assertEquals(10000, $buyer->assetAccount?->wallet_available_cents);
    }

    public function test_refund_flow_with_admin_arbitration(): void
    {
        [$seller, $sellerToken] = $this->loginAndConsent('13800138006');
        [$buyer, $buyerToken] = $this->loginAndConsent('13800138007');
        [$admin, $adminToken] = $this->loginAdmin();

        $this->depositWallet($buyer, 10000);

        $item = $this->withToken($sellerToken)->postJson('/api/v1/second-hand/items', [
            'title' => '仲裁测试商品',
            'price' => 80,
        ])->assertCreated();
        $this->withToken($adminToken)->postJson('/api/v1/admin/second-hand/items/'.$item->json('data.id').'/review', ['decision' => 'approve'])->assertOk();

        $order = $this->withToken($buyerToken)->postJson('/api/v1/second-hand/orders', [
            'item_id' => $item->json('data.id'),
        ])->assertCreated();
        $this->withToken($buyerToken)->postJson('/api/v1/second-hand/orders/'.$order->json('data.id').'/pay')->assertOk();

        $orderId = $order->json('data.id');

        // 申请退款
        $this->withToken($buyerToken)->postJson('/api/v1/second-hand/orders/'.$orderId.'/refund', [
            'reason' => '质量问题',
        ])->assertCreated();

        // 卖家拒绝
        $this->withToken($sellerToken)->postJson('/api/v1/second-hand/orders/'.$orderId.'/refund/respond', [
            'action' => 'reject',
            'seller_note' => '商品无问题',
        ])->assertOk()->assertJsonPath('data.status', 'seller_rejected');

        $queue = '/api/v1/admin/second-hand/refunds?status=awaiting_arbitration';
        $this->withToken($adminToken)->getJson($queue)->assertOk()
            ->assertJsonPath('data.items.0.status', 'seller_rejected');
        // 买家申请平台介入
        $this->withToken($buyerToken)->postJson('/api/v1/second-hand/orders/'.$orderId.'/refund/escalate')
            ->assertOk()->assertJsonPath('data.status', 'arbitrating');

        // 管理员仲裁通过
        $orderModel = SecondHandOrder::query()->where('public_id', $orderId)->firstOrFail();
        $refund = SecondHandRefund::query()->where('order_id', $orderModel->id)->firstOrFail();
        $campus = Campus::query()->create(['code' => 'refund-own', 'name' => '本校', 'status' => 'active']);
        $other = Campus::query()->create(['code' => 'refund-other', 'name' => '外校', 'status' => 'active']);
        $orderModel->item->forceFill(['campus_id' => $campus->id])->save();
        $agentRole = Role::query()->where('code', 'campus_agent')->firstOrFail();
        $agentRole->permissions()->syncWithoutDetaching([
            Permission::query()->where('code', 'after_sale.review')->firstOrFail()->id,
        ]);
        $agent = AdminUser::query()->create([
            'account' => 'refund-agent', 'display_name' => '校区售后', 'password' => 'StrongPassword123!', 'status' => 'active',
        ]);
        $agent->roles()->attach($agentRole);
        $agent->campuses()->attach($other->id, ['is_primary' => true]);
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => $agent->account, 'password' => 'StrongPassword123!',
        ])->assertOk()->json('data.access_token');
        $url = '/api/v1/admin/second-hand/refunds';
        $this->withToken($token)->getJson($url)->assertOk()->assertJsonCount(0, 'data.items');
        $this->withToken($token)->getJson('/api/v1/admin/review-workbench/summary')
            ->assertOk()->assertJsonPath('data.second_hand_refunds_pending', 0);
        $this->withToken($token)->postJson($url.'/'.$refund->public_id.'/arbitrate', [
            'decision' => 'reject', 'note' => '跨校操作应被拒绝',
        ])->assertNotFound();
        $agent->campuses()->sync([$campus->id => ['is_primary' => true]]);
        $this->withToken($token)->getJson($url)->assertOk()->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.amount', 80);
        $this->withToken($token)->getJson($queue)->assertOk()
            ->assertJsonPath('data.items.0.status', 'arbitrating');
        foreach ([['seller_rejected', 8000], ['arbitrating', 7999]] as [$status, $cents]) {
            $this->withToken($adminToken)->postJson($url.'/'.$refund->public_id.'/arbitrate', [
                'decision' => 'approve', 'note' => '过期页面', 'expected_status' => $status, 'expected_cents' => $cents,
            ])->assertStatus(409);
        }
        $this->assertSame('arbitrating', $refund->refresh()->status);
        $this->withToken($adminToken)->postJson('/api/v1/admin/second-hand/refunds/'.$refund->public_id.'/arbitrate', [
            'decision' => 'approve',
            'expected_status' => 'arbitrating', 'expected_cents' => 8000,
            'note' => '支持买家',
        ])->assertOk()->assertJsonPath('data.status', 'arbitrated_approved');
        $this->withToken($adminToken)->postJson($url.'/'.$refund->public_id.'/arbitrate', [
            'decision' => 'reject', 'note' => '另一审核员重复处理',
        ])->assertStatus(409);
        $this->assertSame('arbitrated_approved', $refund->refresh()->status);
        $this->withToken($adminToken)->getJson($queue)->assertOk()->assertJsonCount(0, 'data.items');

        // 订单状态 refunded
        $this->withToken($buyerToken)->getJson('/api/v1/second-hand/orders/'.$orderId)
            ->assertOk()->assertJsonPath('data.status', 'refunded');

        // 买家钱包余额恢复
        $buyer->refresh();
        $this->assertEquals(10000, $buyer->assetAccount?->wallet_available_cents);
    }

    public function test_buyer_can_cancel_pending_refund_then_reapply_and_cannot_cancel_after_response(): void
    {
        [$seller, $sellerToken] = $this->loginAndConsent('13800138008');
        [$buyer, $buyerToken] = $this->loginAndConsent('13800138009');
        [$admin, $adminToken] = $this->loginAdmin();

        $this->depositWallet($buyer, 10000);

        $item = $this->withToken($sellerToken)->postJson('/api/v1/second-hand/items', [
            'title' => '撤销退款测试商品',
            'price' => 60,
        ])->assertCreated();
        $this->withToken($adminToken)->postJson('/api/v1/admin/second-hand/items/'.$item->json('data.id').'/review', ['decision' => 'approve'])->assertOk();

        $order = $this->withToken($buyerToken)->postJson('/api/v1/second-hand/orders', [
            'item_id' => $item->json('data.id'),
        ])->assertCreated();
        $this->withToken($buyerToken)->postJson('/api/v1/second-hand/orders/'.$order->json('data.id').'/pay')->assertOk();
        $orderId = $order->json('data.id');

        // 申请退款
        $this->withToken($buyerToken)->postJson('/api/v1/second-hand/orders/'.$orderId.'/refund', [
            'reason' => '不想要了',
        ])->assertCreated()->assertJsonPath('data.status', 'pending');

        // 卖家无权撤销
        $this->withToken($sellerToken)->postJson('/api/v1/second-hand/orders/'.$orderId.'/refund/cancel')->assertForbidden();

        // 买家撤销
        $this->withToken($buyerToken)->postJson('/api/v1/second-hand/orders/'.$orderId.'/refund/cancel')
            ->assertOk()->assertJsonPath('data.status', 'cancelled');

        // 撤销后订单不再挂起退款，可重新申请
        $this->withToken($buyerToken)->getJson('/api/v1/second-hand/orders/'.$orderId)
            ->assertOk()->assertJsonPath('data.has_refund', false)->assertJsonPath('data.status', 'paid');
        $this->withToken($buyerToken)->postJson('/api/v1/second-hand/orders/'.$orderId.'/refund', [
            'reason' => '重新申请退款',
        ])->assertCreated()->assertJsonPath('data.status', 'pending');

        // 卖家同意后不可再撤销
        $this->withToken($sellerToken)->postJson('/api/v1/second-hand/orders/'.$orderId.'/refund/respond', [
            'action' => 'approve',
        ])->assertOk()->assertJsonPath('data.status', 'seller_approved');
        $this->withToken($buyerToken)->postJson('/api/v1/second-hand/orders/'.$orderId.'/refund/cancel')->assertConflict();
    }

    public function test_mail_order_charges_shipping_and_requires_logistics(): void
    {
        [$seller, $sellerToken] = $this->loginAndConsent('13800138006');
        [$buyer, $buyerToken] = $this->loginAndConsent('13800138007');
        [, $adminToken] = $this->loginAdmin();
        $this->depositWallet($buyer, 20000);

        $item = $this->withToken($sellerToken)->postJson('/api/v1/second-hand/items', [
            'title' => '邮寄闲置测试商品',
            'price' => 100,
            'shipping_fee' => 12.5,
            'trade_type' => 'mail',
        ])->assertCreated()->assertJsonPath('data.trade_type', 'mail')->assertJsonPath('data.shipping_fee', 12.5);
        $itemId = $item->json('data.id');
        $this->withToken($adminToken)->postJson('/api/v1/admin/second-hand/items/'.$itemId.'/review', ['decision' => 'approve'])->assertOk();

        $order = $this->withToken($buyerToken)->postJson('/api/v1/second-hand/orders', [
            'item_id' => $itemId,
            'address' => [
                'recipient_name' => '邮寄买家', 'phone' => '13800138007',
                'province' => '广东省', 'city' => '深圳市', 'district' => '南山区', 'detail' => '科技园 1 号',
            ],
        ])->assertCreated()
            ->assertJsonPath('data.trade_type', 'mail')
            ->assertJsonPath('data.shipping_fee', 12.5)
            ->assertJsonPath('data.total_amount', 112.5);
        $orderId = $order->json('data.id');

        $this->withToken($buyerToken)->postJson('/api/v1/second-hand/orders/'.$orderId.'/pay')->assertOk();
        $this->assertDatabaseHas('second_hand_orders', ['public_id' => $orderId, 'status' => 'paid', 'paid_amount' => 11250]);

        // 邮寄订单未发货前买家不能确认收货，避免托管货款提前结算
        $this->withToken($buyerToken)->postJson('/api/v1/second-hand/orders/'.$orderId.'/complete')->assertStatus(409);

        // 邮寄订单必须填写物流公司与运单号
        $this->withToken($sellerToken)->postJson('/api/v1/second-hand/orders/'.$orderId.'/ship')->assertStatus(422);
        $this->withToken($sellerToken)->postJson('/api/v1/second-hand/orders/'.$orderId.'/ship', [
            'logistics_company' => '顺丰速运',
            'tracking_no' => 'SF1234567890',
        ])->assertOk()
            ->assertJsonPath('data.status', 'shipped')
            ->assertJsonPath('data.logistics_company', '顺丰速运')
            ->assertJsonPath('data.tracking_no', 'SF1234567890');

        $this->withToken($buyerToken)->postJson('/api/v1/second-hand/orders/'.$orderId.'/complete')
            ->assertOk()->assertJsonPath('data.status', 'completed');
    }

    private function loginAndConsent(string $phone): array
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'sh-test-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', ['phone' => $phone, 'verification_code' => '246810'], $headers)->assertOk();
        $token = $login->json('data.access_token');
        $pending = $this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=account')->json('data');
        foreach ($pending as $index => $document) {
            $this->withToken($token)->withHeaders(['Idempotency-Key' => 'sh-consent-'.$phone.'-'.$index, 'X-Client-Platform' => 'h5-browser'])->postJson('/api/v1/me/legal-consents', [
                'legal_document_version_id' => $document['id'], 'action' => 'accept', 'acknowledge_service_restriction' => false,
            ])->assertCreated();
        }

        $user = User::query()->where('public_id', $login->json('data.user.id'))->firstOrFail();
        $this->bindTestCampus($user);

        return [$user, $token];
    }

    private function loginAdmin(): array
    {
        $admin = AdminUser::query()->create([
            'account' => 'sh-admin-test',
            'display_name' => '闲置测试管理员',
            'password' => 'StrongPassword123!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));
        $login = $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'sh-admin-test',
            'password' => 'StrongPassword123!',
        ])->assertOk();

        return [$admin, $login->json('data.access_token')];
    }

    private function depositWallet(User $user, int $cents): void
    {
        $account = UserAssetAccount::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['wallet_available_cents' => 0, 'wallet_frozen_cents' => 0, 'version' => 0]
        );
        $account->increment('wallet_available_cents', $cents);
    }
}
