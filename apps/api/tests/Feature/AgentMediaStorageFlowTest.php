<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Campus\Models\Campus;
use App\Modules\Media\Models\AgentMediaStorage;
use App\Modules\Media\Services\AgentMediaStorageResolver;
use App\Modules\Media\Services\MediaStorageService;
use App\Modules\Upload\Services\UploadService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AgentMediaStorageFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_campus_storage_falls_back_from_city_to_province_without_district(): void
    {
        $this->seed(RbacSeeder::class);
        $districtCampus = Campus::query()->create(['code' => 'hgt', 'name' => '红谷滩学校', 'province' => '江西省', 'city' => '南昌市', 'district' => '红谷滩区', 'status' => 'active']);
        $cityCampus = Campus::query()->create(['code' => 'qsh', 'name' => '青山湖学校', 'province' => '江西省', 'city' => '南昌市', 'district' => '青山湖区', 'status' => 'active']);
        $provinceCampus = Campus::query()->create(['code' => 'gz', 'name' => '赣州学校', 'province' => '江西省', 'city' => '赣州市', 'district' => '章贡区', 'status' => 'active']);
        $outsideCampus = Campus::query()->create(['code' => 'hz', 'name' => '杭州学校', 'province' => '浙江省', 'city' => '杭州市', 'district' => '滨江区', 'status' => 'active']);

        $provinceStorage = $this->storageFor($this->createAgent('province-agent', ['level' => 'province', 'province' => '江西省']), 'province-bucket');
        $cityStorage = $this->storageFor($this->createAgent('city-agent', ['level' => 'city', 'province' => '江西省', 'city' => '南昌市']), 'city-bucket');
        // 区县级经销商不参与学校图片回退。
        $this->storageFor($this->createAgent('district-agent', ['level' => 'district', 'province' => '江西省', 'city' => '南昌市', 'district' => '红谷滩区']), 'district-bucket');

        $resolver = app(AgentMediaStorageResolver::class);
        $this->assertSame($cityStorage->id, $resolver->forCampus($districtCampus->id)?->id);
        $this->assertSame($cityStorage->id, $resolver->forCampus($cityCampus->id)?->id);
        $this->assertSame($provinceStorage->id, $resolver->forCampus($provinceCampus->id)?->id);
        $this->assertNull($resolver->forCampus($outsideCampus->id));
    }

    public function test_disabled_agent_storage_is_skipped_in_favour_of_platform_default(): void
    {
        $this->seed(RbacSeeder::class);
        $campus = Campus::query()->create(['code' => 'disabled', 'name' => '停用存储学校', 'province' => '福建省', 'city' => '厦门市', 'district' => '思明区', 'status' => 'active']);
        $this->storageFor($this->createAgent('disabled-agent', ['level' => 'city', 'province' => '福建省', 'city' => '厦门市']), 'disabled-bucket', enabled: false);

        $this->assertNull(app(AgentMediaStorageResolver::class)->forCampus($campus->id));
    }

    public function test_public_media_upload_uses_the_agent_bucket(): void
    {
        $this->seed(RbacSeeder::class);
        $campus = Campus::query()->create(['code' => 'upload', 'name' => '上传学校', 'province' => '湖南省', 'city' => '长沙市', 'district' => '岳麓区', 'status' => 'active']);
        $storage = $this->storageFor($this->createAgent('upload-agent', ['level' => 'city', 'province' => '湖南省', 'city' => '长沙市']), 'agent-public-bucket');
        $user = User::factory()->create(['campus_id' => $campus->id, 'nickname' => '上传用户']);

        $disk = Storage::fake('agent-public');
        Storage::shouldReceive('build')->once()->andReturn($disk);

        $asset = app(MediaStorageService::class)->upload(UploadedFile::fake()->image('cover.png', 32, 32), $user);

        $this->assertSame($storage->diskName(), $asset->storage_provider);
        $this->assertStringStartsWith('https://agent-public-bucket.example.com/', $asset->public_url);
        $this->assertTrue($disk->exists($asset->object_path));
    }

    public function test_private_upload_ticket_routes_campus_user_to_agent_private_disk(): void
    {
        $this->seed(RbacSeeder::class);
        $campus = Campus::query()->create(['code' => 'private', 'name' => '私有学校', 'province' => '湖北省', 'city' => '武汉市', 'district' => '洪山区', 'status' => 'active']);
        $storage = $this->storageFor($this->createAgent('private-agent', ['level' => 'city', 'province' => '湖北省', 'city' => '武汉市']), 'agent-private-public');
        $user = User::factory()->create(['campus_id' => $campus->id, 'nickname' => '私有用户']);

        $result = app(UploadService::class)->createTicket($user, [
            'filename' => 'avatar.png',
            'content_type' => 'image/png',
            'size' => 128,
            'purpose' => 'avatar',
        ], 'agent-storage-idempotency');

        $this->assertSame($storage->diskName(), $result['file']->disk);
        $this->assertDatabaseHas('uploaded_files', ['public_id' => $result['file']->public_id, 'disk' => $storage->diskName()]);
    }

    public function test_super_admin_can_configure_agent_storage_with_masked_credentials(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->createAdmin('storage-root', 'super_admin');
        $agent = $this->createAdmin('storage-agent', 'region_agent');
        $token = $this->login($root);

        $this->withToken($token)->putJson("/api/v1/admin/region-agents/{$agent->public_id}/storage", [
            'enabled' => false,
            'endpoint' => 'https://cos.ap-guangzhou.myqcloud.com/',
            'region' => 'ap-guangzhou',
            'bucket' => 'agent-public-1250000000',
            'private_bucket' => 'agent-private-1250000000',
            'public_base_url' => 'https://agent-public-1250000000.cos.ap-guangzhou.myqcloud.com/',
            'access_key' => 'AKID_AGENT_EXAMPLE_VALUE',
            'secret_key' => 'AGENT_SECRET_EXAMPLE_VALUE',
        ])->assertOk()
            ->assertJsonPath('data.enabled', false)
            ->assertJsonPath('data.access_key_configured', true)
            ->assertJsonPath('data.secret_key_configured', true);

        $response = $this->withToken($token)->getJson("/api/v1/admin/region-agents/{$agent->public_id}/storage")->assertOk();
        $this->assertArrayNotHasKey('access_key', $response->json('data'));
        $this->assertArrayNotHasKey('secret_key', $response->json('data'));
        $this->assertSame('https://cos.ap-guangzhou.myqcloud.com', $response->json('data.endpoint'));
        $this->assertSame('https://agent-public-1250000000.cos.ap-guangzhou.myqcloud.com', $response->json('data.public_base_url'));
        $this->assertDatabaseHas('operation_logs', ['action' => 'agent.storage_configure', 'subject_type' => 'agent_media_storage']);
    }

    public function test_storage_configuration_rejects_non_agent_accounts(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->createAdmin('storage-root-reject', 'super_admin');
        $plain = $this->createAdmin('storage-plain', 'platform_admin');
        $token = $this->login($root);

        $this->withToken($token)->putJson("/api/v1/admin/region-agents/{$plain->public_id}/storage", [
            'enabled' => false,
        ])->assertUnprocessable()
            ->assertJsonPath('details.errors.agent.0', '只能为状态正常且具有代理角色的账号配置独立 COS 存储。');
    }

    public function test_enabling_agent_storage_preflights_and_exposes_masked_secret(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->createAdmin('probe-root', 'super_admin');
        $agent = $this->createAdmin('probe-agent', 'region_agent');
        $token = $this->login($root);

        $this->mock(MediaStorageService::class, function ($mock): void {
            $mock->shouldReceive('probeAgent')->andReturn('代理 COS 公共素材可匿名读取。');
        });

        $this->withToken($token)->putJson("/api/v1/admin/region-agents/{$agent->public_id}/storage", [
            'enabled' => true,
            'endpoint' => 'https://cos.ap-guangzhou.myqcloud.com',
            'region' => 'ap-guangzhou',
            'bucket' => 'probe-public-1250000000',
            'private_bucket' => 'probe-private-1250000000',
            'public_base_url' => 'https://probe-public-1250000000.cos.ap-guangzhou.myqcloud.com',
            'access_key' => 'AKID_PROBE_VALUE',
            'secret_key' => 'PROBE_SECRET_VALUE',
        ])->assertOk()
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.configured', true)
            ->assertJsonPath('data.access_key_configured', true)
            ->assertJsonPath('data.last_test_status', 'success');

        $storage = AgentMediaStorage::query()->where('admin_user_id', $agent->id)->firstOrFail();
        $this->assertSame('AKID_PROBE_VALUE', $storage->access_key);
        $this->assertSame('PROBE_SECRET_VALUE', $storage->secret_key);

        $this->withToken($token)->postJson("/api/v1/admin/region-agents/{$agent->public_id}/storage/test")
            ->assertOk()
            ->assertJsonPath('data.ok', true);
    }

    public function test_campus_agent_storage_is_used_for_its_schools_then_falls_back_to_region(): void
    {
        $this->seed(RbacSeeder::class);
        $campusWithStorage = Campus::query()->create(['code' => 'sz-ns', 'name' => '南山学校', 'province' => '广东省', 'city' => '深圳市', 'district' => '南山区', 'status' => 'active']);
        $campusWithoutStorage = Campus::query()->create(['code' => 'sz-ft', 'name' => '福田学校', 'province' => '广东省', 'city' => '深圳市', 'district' => '福田区', 'status' => 'active']);
        $campusWithoutAgent = Campus::query()->create(['code' => 'sz-ba', 'name' => '宝安学校', 'province' => '广东省', 'city' => '深圳市', 'district' => '宝安区', 'status' => 'active']);

        $agentWithStorage = $this->createAdmin('campus-agent-with', 'campus_agent');
        $agentWithStorage->campuses()->attach($campusWithStorage->id, ['is_primary' => true]);
        $campusStorage = $this->storageFor($agentWithStorage, 'campus-agent-bucket');

        $agentWithoutStorage = $this->createAdmin('campus-agent-without', 'campus_agent');
        $agentWithoutStorage->campuses()->attach($campusWithoutStorage->id, ['is_primary' => true]);

        $regionStorage = $this->storageFor($this->createAgent('region-sz', ['level' => 'city', 'province' => '广东省', 'city' => '深圳市']), 'region-sz-bucket');

        $resolver = app(AgentMediaStorageResolver::class);
        $this->assertSame($campusStorage->id, $resolver->forCampus($campusWithStorage->id)?->id);
        $this->assertSame($regionStorage->id, $resolver->forCampus($campusWithoutStorage->id)?->id);
        $this->assertSame($regionStorage->id, $resolver->forCampus($campusWithoutAgent->id)?->id);
    }

    public function test_campus_agent_admin_uses_own_storage_and_falls_back_to_region_for_other_schools(): void
    {
        $this->seed(RbacSeeder::class);
        $campusWithStorage = Campus::query()->create(['code' => 'dg', 'name' => '东莞学校', 'province' => '广东省', 'city' => '东莞市', 'district' => '南城街道', 'status' => 'active']);
        $campusWithoutStorage = Campus::query()->create(['code' => 'fs', 'name' => '佛山学校', 'province' => '广东省', 'city' => '佛山市', 'district' => '禅城区', 'status' => 'active']);

        $agentWithStorage = $this->createAdmin('campus-actor-with', 'campus_agent');
        $agentWithStorage->campuses()->attach($campusWithStorage->id, ['is_primary' => true]);
        $storage = $this->storageFor($agentWithStorage, 'campus-actor-bucket');

        $agentWithoutStorage = $this->createAdmin('campus-actor-without', 'campus_agent');
        $agentWithoutStorage->campuses()->attach($campusWithoutStorage->id, ['is_primary' => true]);

        $regionStorage = $this->storageFor($this->createAgent('region-gd', ['level' => 'province', 'province' => '广东省']), 'region-gd-bucket');

        $resolver = app(AgentMediaStorageResolver::class);
        $this->assertSame($storage->id, $resolver->forActor($agentWithStorage)?->id);
        $this->assertSame($regionStorage->id, $resolver->forActor($agentWithoutStorage)?->id);
    }

    private function storageFor(AdminUser $agent, string $bucket, bool $enabled = true): AgentMediaStorage
    {
        return AgentMediaStorage::query()->create([
            'admin_user_id' => $agent->id,
            'provider' => 'tencent_cos',
            'enabled' => $enabled,
            'endpoint' => 'https://cos.ap-guangzhou.myqcloud.com',
            'region' => 'ap-guangzhou',
            'bucket' => $bucket,
            'private_bucket' => $bucket.'-private',
            'public_base_url' => 'https://'.$bucket.'.example.com',
            'access_key' => 'AKID_'.strtoupper($bucket),
            'secret_key' => 'SECRET_'.strtoupper($bucket),
        ]);
    }

    /** @param array<string,string> $assignment */
    private function createAgent(string $account, array $assignment): AdminUser
    {
        $agent = AdminUser::query()->create([
            'account' => $account,
            'display_name' => $account,
            'password' => 'StrongPassword123!',
            'status' => 'active',
        ]);
        $agent->roles()->attach(Role::query()->where('code', 'region_agent')->value('id'));
        $agent->regionAssignments()->create($assignment);

        return $agent;
    }

    private function createAdmin(string $account, string $role): AdminUser
    {
        $admin = AdminUser::query()->create([
            'account' => $account,
            'display_name' => $account,
            'password' => 'StrongPassword123!',
            'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', $role)->value('id'));

        return $admin;
    }

    private function login(AdminUser $admin): string
    {
        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $admin->account,
            'password' => 'StrongPassword123!',
        ])->assertOk()->json('data.access_token');
    }
}
