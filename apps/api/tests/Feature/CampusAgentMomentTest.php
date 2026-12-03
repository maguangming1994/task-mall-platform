<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Auth\Models\UserIdentity;
use App\Modules\Auth\Services\PhoneVerificationService;
use App\Modules\Campus\Models\Campus;
use App\Modules\CampusAgent\Models\CampusAgentPost;
use App\Modules\CampusAgent\Models\CampusAgentWechatBinding;
use App\Modules\Robot\Models\RobotMomentConfig;
use App\Modules\Upload\Models\UploadedFile;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CampusAgentMomentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config()->set('services.xp.api_key', 'xp-test-key');
        config()->set('services.xp.base_url', 'https://xp.vvbot.cc');
    }

    public function test_official_account_binding_resolves_campus_agent(): void
    {
        $admin = $this->agent('campus-agent-oa');
        [$user, $token] = $this->cendUser('13900000001', $admin, 'wechat_oa', 'oa-openid-0001');

        $this->withToken($token)->getJson('/api/v1/campus-agent/posts')
            ->assertOk()
            ->assertJsonPath('data.identity.admin_user_id', $admin->id);
    }

    public function test_agent_can_share_own_post_with_post_images(): void
    {
        $admin = $this->agent('campus-agent-share');
        [$user, $token] = $this->cendUser('13900000002', $admin, 'wechat_oa', 'oa-openid-0002');
        $this->momentConfig(true, ['https://cdn.example.com/default.jpg']);
        $file = $this->imageFile($user);
        $post = $this->agentPost($admin, [$file->public_id]);

        Http::fake([
            '*' => Http::response([
                'code' => 200,
                'msg' => 'ok',
                'data' => ['status' => 'initiated', 'sns_id' => '-3378791234434493939'],
            ], 200),
        ]);

        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'campus-agent-moment-share-001'])
            ->postJson('/api/v1/campus-agent/posts/'.$post->public_id.'/moments')
            ->assertOk()
            ->assertJsonPath('data.moment_status', 'submitted')
            ->assertJsonPath('data.moment_shared_at', null)
            ->assertJsonPath('data.moment_sns_id', '-3378791234434493939');

        $sent = null;
        Http::assertSent(function ($request) use (&$sent): bool {
            if (str_ends_with($request->url(), '/api/wx/moments')) {
                $sent = $request->data();

                return true;
            }

            return false;
        });
        $this->assertSame('wxid_agent_platform', $sent['wxid'] ?? null);
        $this->assertSame('device-agent-1', $sent['device_id'] ?? null);
        $this->assertSame(
            [rtrim((string) config('app.url'), '/').'/api/v1/campus-agent/posts/'.$post->public_id.'/images/'.$file->public_id],
            $sent['images'] ?? null,
            json_encode($sent, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '',
        );

        $this->assertDatabaseHas('robot_message_requests', [
            'channel' => 'moment',
            'trigger_type' => 'AGENT_MOMENT',
            'wxid' => 'wxid_agent_platform',
        ]);
        $this->assertSame('submitted', $post->fresh()->moment_status);
        $this->assertNull($post->fresh()->moment_shared_at);
    }

    public function test_agent_post_without_images_falls_back_to_configured_images(): void
    {
        $admin = $this->agent('campus-agent-fallback');
        [, $token] = $this->cendUser('13900000003', $admin, 'wechat_mini', 'mini-openid-0003');
        $this->momentConfig(true, ['https://cdn.example.com/default.jpg']);
        $post = $this->agentPost($admin, []);

        Http::fake([
            '*' => Http::response([
                'code' => 200,
                'data' => ['status' => 'initiated', 'sns_id' => '-1'],
            ], 200),
        ]);

        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'campus-agent-moment-fallback-001'])
            ->postJson('/api/v1/campus-agent/posts/'.$post->public_id.'/moments')
            ->assertOk()
            ->assertJsonPath('data.moment_status', 'submitted');

        Http::assertSent(function ($request): bool {
            $data = $request->data();

            return ($data['images'] ?? null) === ['https://cdn.example.com/default.jpg'];
        });
    }

    public function test_share_is_rejected_when_no_image_is_available(): void
    {
        $admin = $this->agent('campus-agent-no-image');
        [, $token] = $this->cendUser('13900000004', $admin, 'wechat_oa', 'oa-openid-0004');
        $this->momentConfig(true, []);
        $post = $this->agentPost($admin, []);

        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'campus-agent-moment-no-image-001'])
            ->postJson('/api/v1/campus-agent/posts/'.$post->public_id.'/moments')
            ->assertStatus(422)
            ->assertJsonPath('details.errors.images.0', 'XP 当前要求朋友圈至少带 1 张图片，请先给帖子添加图片或联系管理员配置默认配图。');
    }

    public function test_agent_cannot_share_other_agents_post(): void
    {
        $owner = $this->agent('campus-agent-owner');
        $other = $this->agent('campus-agent-other');
        [, $token] = $this->cendUser('13900000005', $other, 'wechat_oa', 'oa-openid-0005');
        $this->momentConfig(true, ['https://cdn.example.com/default.jpg']);
        $post = $this->agentPost($owner, []);

        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'campus-agent-moment-not-author-001'])
            ->postJson('/api/v1/campus-agent/posts/'.$post->public_id.'/moments')
            ->assertForbidden()
            ->assertJsonPath('code', 'NOT_POST_AUTHOR');
    }

    public function test_share_reports_missing_platform_account(): void
    {
        $admin = $this->agent('campus-agent-no-config');
        [, $token] = $this->cendUser('13900000006', $admin, 'wechat_oa', 'oa-openid-0006');
        $post = $this->agentPost($admin, []);

        $this->withToken($token)
            ->withHeaders(['Idempotency-Key' => 'campus-agent-moment-no-config-001'])
            ->postJson('/api/v1/campus-agent/posts/'.$post->public_id.'/moments')
            ->assertStatus(422)
            ->assertJsonPath('details.errors.moment.0', '平台尚未配置代理发圈账号，请联系管理员。');
    }

    public function test_store_post_accepts_owned_clean_images_only(): void
    {
        $admin = $this->agent('campus-agent-store');
        [$user, $token] = $this->cendUser('13900000007', $admin, 'wechat_oa', 'oa-openid-0007');
        $file = $this->imageFile($user);
        $foreign = $this->imageFile(User::factory()->create());

        $created = $this->withToken($token)->postJson('/api/v1/campus-agent/posts', [
            'title' => '带图代理帖',
            'content' => '这是用于验证代理发帖图片的正文内容。',
            'category_code' => 'experience',
            'images' => [$file->public_id],
        ])->assertCreated()->json('data.item');
        $this->assertCount(1, $created['images']);
        $this->assertSame(
            rtrim((string) config('app.url'), '/').'/api/v1/campus-agent/posts/'.$created['public_id'].'/images/'.$file->public_id,
            $created['images'][0],
        );

        $this->withToken($token)->postJson('/api/v1/campus-agent/posts', [
            'title' => '盗用图片',
            'content' => '这是用于验证图片归属校验的正文内容。',
            'category_code' => 'experience',
            'images' => [$foreign->public_id],
        ])->assertStatus(422)
            ->assertJsonPath('details.errors.images.0', '图片必须由当前账号上传、用途为代理帖子且已通过安全扫描。');
    }

    private function agent(string $account): AdminUser
    {
        $campus = Campus::query()->firstOrCreate(
            ['code' => 'campus-'.$account],
            ['name' => '测试校区', 'status' => 'active', 'catalog_type' => 'manual', 'catalog_status' => 'manual'],
        );
        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => $account,
            'password' => 'AdminPassword12345!',
            'status' => 'active',
        ]);
        $admin->campuses()->attach($campus->id, ['is_primary' => true]);

        return $admin;
    }

    /** @return array{User, string} */
    private function cendUser(string $phone, AdminUser $admin, string $provider, string $openid): array
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'campus-agent-device-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)
            ->assertAccepted();
        $token = $this->postJson('/api/v1/auth/phone/login', [
            'phone' => $phone,
            'verification_code' => '246810',
        ], $headers)->assertOk()->json('data.access_token');

        $user = User::query()
            ->where('phone_hash', app(PhoneVerificationService::class)->phoneHash($phone))
            ->firstOrFail();
        UserIdentity::query()->create([
            'user_id' => $user->id,
            'provider' => $provider,
            'provider_user_id' => hash('sha256', $openid),
            'provider_user_value' => $openid,
            'metadata' => [],
            'last_login_at' => now(),
        ]);
        CampusAgentWechatBinding::query()->create([
            'app_id' => $provider,
            'openid_hash' => CampusAgentWechatBinding::hashOpenid($openid),
            'admin_user_id' => $admin->id,
            'nickname_snapshot' => $admin->display_name,
            'bound_at' => now(),
        ]);

        return [$user, $token];
    }

    private function momentConfig(bool $agentShareDefault, array $defaultImages): RobotMomentConfig
    {
        return RobotMomentConfig::query()->create([
            'name' => '代理发圈账号',
            'enabled' => true,
            'agent_share_default' => $agentShareDefault,
            'filter_rules' => [],
            'template_config' => ['images' => $defaultImages],
            'moment_targets' => [[
                'target_id' => 'target-001',
                'device_id' => 'device-agent-1',
                'device_name' => '代理设备',
                'wxid' => 'wxid_agent_platform',
                'account_name' => '代理运营号',
            ]],
        ]);
    }

    /** @param array<int, string> $images */
    private function agentPost(AdminUser $admin, array $images): CampusAgentPost
    {
        return CampusAgentPost::query()->create([
            'author_admin_id' => $admin->id,
            'title' => '代理帖子标题',
            'content' => '代理帖子正文内容，用于朋友圈发布验证。',
            'images' => $images,
            'category_code' => 'notice',
            'status' => 'published',
            'published_at' => now(),
        ]);
    }

    private function imageFile(User $owner): UploadedFile
    {
        return UploadedFile::query()->create([
            'owner_user_id' => $owner->id,
            'purpose' => 'campus_agent_post',
            'idempotency_key_hash' => hash('sha256', 'campus-agent-image-'.uniqid('', true)),
            'ticket_expires_at' => now()->addHour(),
            'original_name' => 'post.jpg',
            'extension' => 'jpg',
            'declared_mime' => 'image/jpeg',
            'detected_mime' => 'image/jpeg',
            'declared_size' => 128,
            'actual_size' => 128,
            'status' => 'clean',
            'disk' => 'local',
            'quarantine_path' => 'quarantine/'.uniqid('post-', true).'.jpg',
        ]);
    }
}
