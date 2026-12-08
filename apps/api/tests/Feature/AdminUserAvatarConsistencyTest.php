<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Auth\Models\UserIdentity;
use App\Modules\Identity\Models\UserIdentityVerification;
use App\Modules\Upload\Models\UploadedFile;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUserAvatarConsistencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_social_avatar_is_shared_by_user_list_and_identity_review(): void
    {
        $this->seed(RbacSeeder::class);
        $token = $this->platformToken();
        $avatarUrl = 'https://thirdwx.qlogo.cn/mmopen/fallback-avatar.jpg';

        $user = User::factory()->create([
            'nickname' => '社交头像兜底用户',
            'status' => 'active',
        ]);
        UserIdentity::query()->create([
            'user_id' => $user->id,
            'provider' => 'wechat_oa',
            'provider_user_id' => hash('sha256', 'avatar-fallback-openid'),
            'provider_user_value' => 'avatar-fallback-openid',
            'metadata' => ['wechat_profile' => ['nickname' => '微信头像用户', 'headimgurl' => $avatarUrl]],
            'last_login_at' => now(),
        ]);
        UserIdentityVerification::query()->create([
            'user_id' => $user->id,
            'provider' => 'aliyun',
            'status' => 'pending',
            'real_name_masked' => '张*',
            'identity_number_masked' => '110***********1234',
            'identity_number_hash' => str_repeat('c', 64),
        ]);

        $this->withToken($token)
            ->getJson('/api/v1/admin/user-center/users?keyword=社交头像兜底用户')
            ->assertOk()
            ->assertJsonPath('data.items.0.avatar_url', $avatarUrl);

        $this->withToken($token)
            ->getJson('/api/v1/admin/identity-verifications?status=pending')
            ->assertOk()
            ->assertJsonPath('data.items.0.user.avatar_url', $avatarUrl)
            ->assertJsonPath('data.items.0.user.avatar', null);
    }

    public function test_uploaded_avatar_takes_precedence_and_url_tracks_file_version(): void
    {
        $this->seed(RbacSeeder::class);
        $token = $this->platformToken();

        $user = User::factory()->create([
            'nickname' => '上传头像优先用户',
            'status' => 'active',
        ]);
        UserIdentity::query()->create([
            'user_id' => $user->id,
            'provider' => 'wechat_oa',
            'provider_user_id' => hash('sha256', 'avatar-uploaded-openid'),
            'provider_user_value' => 'avatar-uploaded-openid',
            'metadata' => ['wechat_profile' => ['headimgurl' => 'https://thirdwx.qlogo.cn/mmopen/old-avatar.jpg']],
            'last_login_at' => now(),
        ]);
        $file = UploadedFile::query()->create([
            'owner_user_id' => $user->id,
            'purpose' => 'avatar',
            'original_name' => 'avatar.jpg',
            'extension' => 'jpg',
            'declared_mime' => 'image/jpeg',
            'detected_mime' => 'image/jpeg',
            'declared_size' => 128,
            'actual_size' => 128,
            'sha256' => str_repeat('a', 64),
            'disk' => 'local',
            'quarantine_path' => 'test/avatar-uploaded.jpg',
            'status' => 'clean',
            'idempotency_key_hash' => str_repeat('b', 64),
            'ticket_expires_at' => now(),
            'uploaded_at' => now(),
            'scanned_at' => now(),
        ]);
        $user->update(['avatar_file_id' => $file->id]);

        $first = $this->withToken($token)
            ->getJson('/api/v1/admin/user-center/users?keyword=上传头像优先用户')
            ->assertOk()
            ->json('data.items.0.avatar_url');
        $this->assertStringContainsString('/api/v1/avatars/'.$file->public_id, $first);
        $this->assertStringContainsString('?v=', $first);
        $this->assertStringNotContainsString('thirdwx.qlogo.cn', $first);

        UploadedFile::query()->whereKey($file->id)->update(['updated_at' => now()->subMinute()]);
        $before = $this->withToken($token)
            ->getJson('/api/v1/admin/user-center/users?keyword=上传头像优先用户')
            ->assertOk()
            ->json('data.items.0.avatar_url');

        UploadedFile::query()->whereKey($file->id)->update(['updated_at' => now()]);
        $after = $this->withToken($token)
            ->getJson('/api/v1/admin/user-center/users?keyword=上传头像优先用户')
            ->assertOk()
            ->json('data.items.0.avatar_url');

        $this->assertNotSame($before, $after);
    }

    private function platformToken(): string
    {
        $admin = AdminUser::query()->create([
            'account' => 'avatar-consistency-admin',
            'display_name' => '头像一致性管理员',
            'password' => 'AdminPassword12345!',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'platform_admin')->value('id'));

        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'avatar-consistency-admin',
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');
    }
}
