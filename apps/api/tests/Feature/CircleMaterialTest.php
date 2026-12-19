<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Auth\Models\UserDevice;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Auth\Services\AccessTokenService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Circle\Models\Circle;
use App\Modules\Material\Models\Material;
use App\Modules\Material\Models\MaterialCategory;
use App\Modules\Operations\Models\FeatureFlag;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 圈内资料：列表（关键词 / 分类）、详情（分享人、获取状态）、越权保护。
 */
class CircleMaterialTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    private Circle $circle;

    private MaterialCategory $category;

    private Material $material;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seed(DatabaseSeeder::class);
        foreach (['module_circle', 'module_material'] as $code) {
            FeatureFlag::query()->updateOrCreate(['code' => $code], ['mode' => 'enabled', 'rollout_percentage' => 100]);
        }

        $this->campus = Campus::query()->firstOrFail();
        [$uploader] = $this->makeUser('13900000401', '林小满');

        $this->circle = Circle::query()->create([
            'campus_id' => null,
            'access_mode' => Circle::ACCESS_CODE,
            'join_code' => 'MATERIALCIRCLE2026',
            'name' => '考研上岸自习室',
            'description' => '资料测试圈。',
            'category' => 'study',
            'is_published' => true,
        ]);

        $this->category = MaterialCategory::query()->create([
            'name' => '政治',
            'sort_order' => 0,
            'status' => 'active',
        ]);

        $this->material = Material::query()->create([
            'campus_id' => null,
            'circle_id' => $this->circle->id,
            'category_id' => $this->category->id,
            'uploader_user_id' => $uploader->id,
            'uploader_name' => '林小满',
            'title' => '政治思维导图全科汇总',
            'description' => '覆盖马原、毛中特、史纲、思修、形策五大模块，知识框架清晰。',
            'netdisk_type' => 'baidu',
            'share_url' => 'https://pan.baidu.com/s/1AbCdEfGh',
            'extract_code' => 'abcd',
            'file_type' => 'pdf',
            'source' => 'user',
            'status' => 'approved',
        ]);
    }

    public function test_member_can_list_and_filter_circle_materials(): void
    {
        [, $token] = $this->makeUser('13900000402', '圈内同学');
        $this->withToken($token)->postJson('/api/v1/circles/join-by-code', ['code' => 'MATERIALCIRCLE2026'])->assertOk();

        $this->withToken($token)
            ->withHeaders(['X-Circle-Id' => $this->circle->public_id])
            ->getJson("/api/v1/circles/{$this->circle->public_id}/materials")
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $this->material->public_id)
            ->assertJsonPath('data.items.0.category.name', '政治')
            ->assertJsonPath('data.items.0.netdisk_label', '百度网盘')
            ->assertJsonPath('data.items.0.is_circle_material', true);

        $this->withToken($token)
            ->withHeaders(['X-Circle-Id' => $this->circle->public_id])
            ->getJson("/api/v1/circles/{$this->circle->public_id}/materials?keyword=思维导图")
            ->assertOk()
            ->assertJsonCount(1, 'data.items');

        $this->withToken($token)
            ->withHeaders(['X-Circle-Id' => $this->circle->public_id])
            ->getJson("/api/v1/circles/{$this->circle->public_id}/materials?keyword=不存在的资料")
            ->assertOk()
            ->assertJsonCount(0, 'data.items');

        $this->withToken($token)
            ->withHeaders(['X-Circle-Id' => $this->circle->public_id])
            ->getJson("/api/v1/circles/{$this->circle->public_id}/materials?category_id={$this->category->public_id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.items');

        $other = MaterialCategory::query()->create(['name' => '英语', 'sort_order' => 1, 'status' => 'active']);
        $this->withToken($token)
            ->withHeaders(['X-Circle-Id' => $this->circle->public_id])
            ->getJson("/api/v1/circles/{$this->circle->public_id}/materials?category_id={$other->public_id}")
            ->assertOk()
            ->assertJsonCount(0, 'data.items');
    }

    public function test_member_can_read_material_detail_with_uploader(): void
    {
        [, $token] = $this->makeUser('13900000403', '圈内同学');
        $this->withToken($token)->postJson('/api/v1/circles/join-by-code', ['code' => 'MATERIALCIRCLE2026'])->assertOk();

        $before = (int) $this->material->view_count;

        $this->withToken($token)
            ->withHeaders(['X-Circle-Id' => $this->circle->public_id])
            ->getJson("/api/v1/circles/{$this->circle->public_id}/materials/{$this->material->public_id}")
            ->assertOk()
            ->assertJsonPath('data.material.title', '政治思维导图全科汇总')
            ->assertJsonPath('data.material.uploader.name', '林小满')
            ->assertJsonPath('data.material.is_circle_material', true)
            ->assertJsonPath('data.already_fetched', false);

        $this->assertSame($before + 1, (int) $this->material->fresh()->view_count);

        // 其他圈的私有资料不可见
        $otherCircle = Circle::query()->create([
            'campus_id' => null,
            'access_mode' => Circle::ACCESS_CODE,
            'join_code' => 'OTHERMATERIAL2026',
            'name' => '另一个圈子',
            'description' => '另一个圈子。',
            'category' => 'study',
            'is_published' => true,
        ]);
        $otherMaterial = Material::query()->create([
            'campus_id' => null,
            'circle_id' => $otherCircle->id,
            'uploader_user_id' => null,
            'uploader_name' => '圈主',
            'title' => '别的圈子的资料',
            'netdisk_type' => 'quark',
            'share_url' => 'https://pan.quark.cn/s/xyz',
            'file_type' => 'pdf',
            'source' => 'user',
            'status' => 'approved',
        ]);

        $this->withToken($token)
            ->withHeaders(['X-Circle-Id' => $this->circle->public_id])
            ->getJson("/api/v1/circles/{$this->circle->public_id}/materials/{$otherMaterial->public_id}")
            ->assertNotFound();
    }

    public function test_outsider_cannot_read_circle_materials(): void
    {
        [, $token] = $this->makeUser('13900000404', '圈外同学');

        $this->withToken($token)
            ->withHeaders(['X-Circle-Id' => $this->circle->public_id])
            ->getJson("/api/v1/circles/{$this->circle->public_id}/materials/{$this->material->public_id}")
            ->assertStatus(403)
            ->assertJsonPath('code', 'CIRCLE_MEMBERSHIP_REQUIRED');
    }

    /**
     * @return array{0: User, 1: string}
     */
    private function makeUser(string $phone, string $nickname): array
    {
        $user = new User;
        $user->forceFill([
            'public_id' => (string) Str::ulid(),
            'nickname' => $nickname,
            'phone' => $phone,
            'phone_hash' => hash('sha256', $phone),
            'phone_verified_at' => now(),
            'campus_id' => $this->campus->id,
            'status' => 'active',
            'grade_year' => 2025,
            'major' => '计算机科学',
        ])->save();

        $device = UserDevice::query()->create([
            'user_id' => $user->id,
            'device_fingerprint_hash' => hash('sha256', 'circle-material-device-'.$phone),
            'client_platform' => 'h5-browser',
            'last_active_at' => now(),
        ]);
        $session = UserSession::query()->create([
            'user_id' => $user->id,
            'user_device_id' => $device->id,
            'refresh_token_hash' => hash('sha256', 'circle-material-refresh-'.$phone),
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        return [$user, app(AccessTokenService::class)->issue($user, $session)['token']];
    }
}
