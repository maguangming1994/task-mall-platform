<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Account\Models\UserAssetAccount;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Assets\Services\AssetLedgerService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Community\Models\CommunityAdCampaign;
use App\Modules\Community\Models\CommunityAdCampaignSchool;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Community\Models\CommunityPostPin;
use App\Modules\Payment\Models\Payment;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CommunityPromotionFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_post_pin_wallet_purchase_review_feed_and_expiry(): void
    {
        [$token, $user] = $this->login('13800138201');
        app(AssetLedgerService::class)->changeWallet($user, 5_000, '置顶测试充值', 'promotion-pin-credit');
        $post = $this->createPost($user);

        $packages = $this->withToken($token)->getJson('/api/v1/community/ad-packages?scene=post_pin')
            ->assertOk()
            ->assertJsonPath('data.payment.wallet.enabled', true);
        $packageId = $packages->json('data.items.0.id');
        $this->assertSame(1, $packages->json('data.items.0.days'));

        $created = $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'pin-http-1', 'X-Client-Platform' => 'wechat-mini'])
            ->postJson("/api/v1/community/posts/{$post->public_id}/pin", [
                'package_id' => $packageId,
                'payment_method' => 'wallet',
            ])
            ->assertCreated()
            ->assertJsonPath('data.pin.status', 'pending_review')
            ->assertJsonPath('data.pin.amount_cents', 500);

        $pinId = $created->json('data.pin.id');
        $this->assertSame(4_500, $this->wallet($user));

        $this->withToken($token)->getJson('/api/v1/community/my-posts')
            ->assertOk()
            ->assertJsonPath('data.items.0.pin.status', 'pending_review');

        [, $adminToken] = $this->admin('promotion-pin-reviewer', $user->campus_id);
        $this->withToken($adminToken)->getJson('/api/v1/admin/community/post-pins?status=pending_review')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1);
        $this->withToken($adminToken)->postJson("/api/v1/admin/community/post-pins/{$pinId}/review", [
            'decision' => 'approve',
            'note' => '置顶内容合规。',
        ])->assertOk()->assertJsonPath('data.pin.status', 'active');

        $this->withToken($token)->getJson('/api/v1/community/posts?feed=discover&page=1&page_size=10')
            ->assertOk()
            ->assertJsonPath('data.pinned.0.id', $post->public_id);

        $this->travel(2)->days();
        $this->artisan('community:expire-promotions')->assertSuccessful();
        $this->assertSame('expired', CommunityPostPin::query()->where('public_id', $pinId)->value('status'));
    }

    public function test_multi_campus_ad_campaign_is_charged_and_refunded_after_rejection(): void
    {
        [$token, $user] = $this->login('13800138202');
        app(AssetLedgerService::class)->changeWallet($user, 20_000, '广告测试充值', 'promotion-ad-credit');
        [$first, $second] = Campus::query()->orderBy('id')->limit(2)->get()->all();

        $created = $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'ad-http-1', 'X-Client-Platform' => 'wechat-mini'])
            ->postJson('/api/v1/community/ad-campaigns', [
                'section' => 'business_promotion',
                'content' => '校园二手书回收，上门取件，价格公道，欢迎同学咨询。',
                'schools' => [
                    ['campus_id' => $first->public_id, 'days' => 1],
                    ['campus_id' => $second->public_id, 'days' => 1],
                ],
                'payment_method' => 'wallet',
            ])
            ->assertCreated()
            ->assertJsonPath('data.campaign.status', 'pending_review')
            ->assertJsonPath('data.campaign.amount_cents', 16_000)
            ->assertJsonCount(2, 'data.campaign.schools');

        $campaignId = $created->json('data.campaign.id');
        $this->assertSame(4_000, $this->wallet($user));
        $this->assertSame(2, CommunityAdCampaignSchool::query()->count());

        [, $adminToken] = $this->admin('promotion-ad-reviewer', $user->campus_id);
        $this->withToken($adminToken)->postJson("/api/v1/admin/community/ad-campaigns/{$campaignId}/review", [
            'decision' => 'reject',
            'note' => '宣传内容缺少资质说明。',
        ])->assertOk()->assertJsonPath('data.campaign.status', 'rejected');

        $this->assertSame(20_000, $this->wallet($user));
    }

    public function test_approved_campaign_runs_on_selected_campuses_and_feed_shows_sponsor(): void
    {
        [$token, $user] = $this->login('13800138203');
        app(AssetLedgerService::class)->changeWallet($user, 10_000, '广告测试充值', 'promotion-ad-approve-credit');
        $campus = Campus::query()->findOrFail($user->campus_id);

        $created = $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'ad-http-approve', 'X-Client-Platform' => 'wechat-mini'])
            ->postJson('/api/v1/community/ad-campaigns', [
                'section' => 'business_promotion',
                'content' => '本校周边打印店，凭学生证立减，支持线上传文件。',
                'schools' => [['campus_id' => $campus->id, 'days' => 1]],
                'payment_method' => 'wallet',
            ])
            ->assertCreated();

        [, $adminToken] = $this->admin('promotion-ad-approver', $user->campus_id);
        $this->withToken($adminToken)
            ->postJson('/api/v1/admin/community/ad-campaigns/'.$created->json('data.campaign.id').'/review', ['decision' => 'approve'])
            ->assertOk()
            ->assertJsonPath('data.campaign.status', 'running');

        $this->assertSame('running', CommunityAdCampaignSchool::query()->value('status'));
        $this->withToken($token)->getJson('/api/v1/community/posts?feed=discover&page=1')
            ->assertOk()
            ->assertJsonPath('data.sponsored.content', '本校周边打印店，凭学生证立减，支持线上传文件。');
        $this->assertSame(1, CommunityAdCampaign::query()->where('status', 'running')->count());
    }

    public function test_wechat_paid_ad_campaign_records_system_refund_after_rejection(): void
    {
        [$token, $user] = $this->login('13800138204');
        $campus = Campus::query()->findOrFail($user->campus_id);

        $created = $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'ad-http-wechat', 'X-Client-Platform' => 'wechat-mini'])
            ->postJson('/api/v1/community/ad-campaigns', [
                'section' => 'business_promotion',
                'content' => '校园周边打印店，凭学生证立减，支持线上传文件。',
                'schools' => [['campus_id' => $campus->id, 'days' => 1]],
                'payment_method' => 'wechat',
            ])
            ->assertCreated()
            ->assertJsonPath('data.campaign.status', 'pending_payment');
        $payment = $created->json('data.payment');
        $this->assertNotEmpty($payment['payment_no']);

        $this->postJson('/api/v1/payment-notifications/wechat', [
            'id' => 'notify-promotion-campaign-1',
            'event_type' => 'TRANSACTION.SUCCESS',
            'resource' => [
                'out_trade_no' => $payment['payment_no'],
                'transaction_id' => 'wx-'.$payment['payment_no'],
                'trade_state' => 'SUCCESS',
                'amount' => ['total' => $payment['cash_amount']],
                'success_time' => now()->toIso8601String(),
            ],
        ], ['Wechatpay-Signature' => 'local-test-signature'])->assertOk();
        $this->assertSame('pending_review', CommunityAdCampaign::query()->where('public_id', $created->json('data.campaign.id'))->value('status'));

        [, $adminToken] = $this->admin('promotion-ad-wechat-reviewer', $user->campus_id);
        $this->withToken($adminToken)->postJson('/api/v1/admin/community/ad-campaigns/'.$created->json('data.campaign.id').'/review', [
            'decision' => 'reject',
            'note' => '宣传内容缺少资质说明。',
        ])->assertOk()->assertJsonPath('data.campaign.status', 'rejected');

        // 微信支付的推广驳回必须落退款单并提交渠道，不能静默不退款。
        $refund = DB::table('refunds')->where('payment_id', Payment::query()->where('payment_no', $payment['payment_no'])->value('id'))->first();
        $this->assertNotNull($refund);
        $this->assertSame('system', $refund->origin);
        $this->assertSame((int) $payment['cash_amount'], (int) $refund->refund_external_amount);
        $this->assertDatabaseHas('refund_components', ['refund_id' => $refund->id, 'component_type' => 'external']);
    }

    public function test_abandoned_unpaid_promotion_is_cancelled_after_payment_window(): void
    {
        [$token, $user] = $this->login('13800138205');
        $campus = Campus::query()->findOrFail($user->campus_id);
        $campaignId = $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'ad-http-abandoned', 'X-Client-Platform' => 'wechat-mini'])
            ->postJson('/api/v1/community/ad-campaigns', [
                'section' => 'business_promotion',
                'content' => '校园周边打印店，凭学生证立减，支持线上传文件。',
                'schools' => [['campus_id' => $campus->id, 'days' => 1]],
                'payment_method' => 'wechat',
            ])
            ->assertCreated()
            ->assertJsonPath('data.campaign.status', 'pending_payment')
            ->json('data.campaign.id');

        // 放弃支付超过渠道支付有效期后必须自动取消，否则永久占用广告位。
        $this->travel(31)->minutes();
        $this->artisan('community:expire-promotions')->assertSuccessful();
        $this->assertSame('cancelled', CommunityAdCampaign::query()->where('public_id', $campaignId)->value('status'));
    }

    private function wallet(User $user): int
    {
        return (int) UserAssetAccount::query()->where('user_id', $user->id)->value('wallet_available_cents');
    }

    private function createPost(User $user): CommunityPost
    {
        return CommunityPost::query()->create([
            'campus_id' => $user->campus_id,
            'user_id' => $user->id,
            'title' => '图书馆自习位拼座信息',
            'content' => '工作日白天图书馆四楼有空位，可以一起拼座自习，互相监督进度。',
            'category_code' => 'experience',
            'status' => 'published',
            'published_at' => now(),
            'idempotency_key_hash' => hash('sha256', 'promotion-test-post-'.$user->id),
        ]);
    }

    private function login(string $phone): array
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'promotion-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', ['phone' => $phone, 'verification_code' => '246810'], $headers)->assertOk();
        $token = $login->json('data.access_token');
        $user = User::query()->where('public_id', $login->json('data.user.id'))->firstOrFail();
        $this->bindTestCampus($user);
        foreach ($this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=community')->assertOk()->json('data') as $index => $document) {
            $this->withToken($token)->withHeaders(['Idempotency-Key' => "promotion-consent-{$phone}-{$index}", 'X-Client-Platform' => 'h5-browser'])
                ->postJson('/api/v1/me/legal-consents', ['legal_document_version_id' => $document['id'], 'action' => 'accept', 'acknowledge_service_restriction' => false])
                ->assertCreated();
        }

        return [$token, $user->fresh()];
    }

    private function admin(string $account, ?int $campusId): array
    {
        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => $account,
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'campus_agent')->value('id'));
        if ($campusId !== null) {
            $admin->campuses()->attach($campusId, ['is_primary' => true]);
        }
        $token = $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account,
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');

        return [$admin, $token];
    }
}
