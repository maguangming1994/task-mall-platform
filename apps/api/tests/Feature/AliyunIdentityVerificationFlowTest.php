<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Auth\Services\PhoneVerificationService;
use App\Modules\Identity\Models\IdentityProviderCredential;
use App\Modules\Identity\Models\UserIdentityVerification;
use App\Modules\Identity\Services\AliyunIdentityVerifier;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class AliyunIdentityVerificationFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);
    }

    public function test_admin_can_enable_aliyun_with_encrypted_credentials_that_are_never_returned(): void
    {
        $token = $this->adminToken('identity-settings-owner');
        $accessKeyId = 'LTAI5tIdentityExample';
        $accessKeySecret = 'aliyun-identity-secret-example-value';

        $response = $this->withToken($token)->putJson('/api/v1/admin/identity-verification/settings', [
            'driver' => 'aliyun',
            'collection_enabled' => true,
            'manual_review_enabled' => false,
            'aliyun' => ['region' => 'cn-hangzhou', 'endpoint' => 'cloudauth.aliyuncs.com', 'timeout_seconds' => 8],
            'access_key_id' => $accessKeyId,
            'access_key_secret' => $accessKeySecret,
            'reason' => '启用阿里云身份二要素核验服务。',
        ])->assertOk()
            ->assertJsonPath('data.driver', 'aliyun')
            ->assertJsonPath('data.ready', true)
            ->assertJsonPath('data.access_key_id.configured', true)
            ->assertJsonPath('data.access_key_secret.configured', true);

        $this->assertStringNotContainsString($accessKeyId, $response->getContent());
        $this->assertStringNotContainsString($accessKeySecret, $response->getContent());
        $record = IdentityProviderCredential::query()->where('provider', 'aliyun')->firstOrFail();
        $raw = DB::table('identity_provider_credentials')->where('provider', 'aliyun')->first();
        $this->assertSame($accessKeyId, $record->access_key_id);
        $this->assertSame($accessKeySecret, $record->access_key_secret);
        $this->assertNotSame($accessKeyId, $raw->access_key_id);
        $this->assertNotSame($accessKeySecret, $raw->access_key_secret);

        $auditPayload = DB::table('operation_logs')->latest('id')->value('after_value');
        $this->assertStringNotContainsString($accessKeyId, (string) $auditPayload);
        $this->assertStringNotContainsString($accessKeySecret, (string) $auditPayload);
    }

    public function test_user_identity_is_verified_without_persisting_raw_personal_information(): void
    {
        $this->enableAliyun();
        [$user, $token] = $this->loginUser('13800138101');
        $identityNumber = '11010519491231002X';
        $realName = '测试用户';
        $this->issueIdentityCode('13800138101');
        $this->mock(AliyunIdentityVerifier::class)
            ->shouldReceive('verify')
            ->once()
            ->with($realName, $identityNumber)
            ->andReturn(['matched' => true, 'request_id' => 'aliyun-request-001', 'provider_code' => '1']);

        $response = $this->withToken($token)->postJson('/api/v1/me/identity-verification', [
            'real_name' => $realName,
            'identity_number' => $identityNumber,
            'phone' => '13800138101',
            'phone_verification_code' => '246810',
            'personal_information_consent' => true,
        ])->assertOk()
            ->assertJsonPath('data.status', 'verified')
            ->assertJsonPath('data.real_name_masked', '测***')
            ->assertJsonPath('data.identity_number_masked', '110***********002X');

        $this->assertStringNotContainsString($realName, $response->getContent());
        $this->assertStringNotContainsString($identityNumber, $response->getContent());
        $row = DB::table('user_identity_verifications')->where('user_id', $user->id)->first();
        $serialized = json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString($realName, $serialized);
        $this->assertStringNotContainsString($identityNumber, $serialized);
        $this->assertSame('aliyun-request-001', $row->provider_request_id);
        $this->assertSame(64, strlen($row->identity_number_hash));
        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.real_name_status', 'verified');
    }

    public function test_invalid_number_is_rejected_before_provider_and_provider_failure_is_generic(): void
    {
        $this->enableAliyun();
        [, $token] = $this->loginUser('13800138102');
        $this->issueIdentityCode('13800138102');
        $mock = $this->mock(AliyunIdentityVerifier::class);
        $mock->shouldReceive('verify')->once()->andThrow(new RuntimeException('secret upstream detail'));

        $this->withToken($token)->postJson('/api/v1/me/identity-verification', [
            'real_name' => '测试用户',
            'identity_number' => '110105194912310021',
            'phone' => '13800138102',
            'phone_verification_code' => '246810',
            'personal_information_consent' => true,
        ])->assertUnprocessable();

        $this->issueIdentityCode('13800138102');
        $response = $this->withToken($token)->postJson('/api/v1/me/identity-verification', [
            'real_name' => '测试用户',
            'identity_number' => '11010519491231002X',
            'phone' => '13800138102',
            'phone_verification_code' => '246810',
            'personal_information_consent' => true,
        ])->assertStatus(503)->assertJsonPath('code', 'IDENTITY_PROVIDER_UNAVAILABLE');
        $this->assertStringNotContainsString('secret upstream detail', $response->getContent());
        $this->assertDatabaseHas('user_identity_verifications', ['status' => 'provider_error', 'failure_code' => 'provider_unavailable']);
    }

    public function test_same_identity_number_cannot_verify_two_accounts(): void
    {
        // 同一测试进程内多次登录会占用接口频控额度，这里只验证实名查重逻辑。
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->enableAliyun();
        [, $firstToken] = $this->loginUser('13800138103');
        $identityNumber = '11010519491231002X';
        $this->issueIdentityCode('13800138103');
        $this->mock(AliyunIdentityVerifier::class)
            ->shouldReceive('verify')
            ->once()
            ->andReturn(['matched' => true, 'request_id' => 'aliyun-request-first', 'provider_code' => '1']);

        $this->withToken($firstToken)->postJson('/api/v1/me/identity-verification', [
            'real_name' => '测试用户',
            'identity_number' => $identityNumber,
            'phone' => '13800138103',
            'phone_verification_code' => '246810',
            'personal_information_consent' => true,
        ])->assertOk()->assertJsonPath('data.status', 'verified');

        [$second, $secondToken] = $this->loginUser('13800138104');
        $this->issueIdentityCode('13800138104');
        $secondResponse = $this->withToken($secondToken)->postJson('/api/v1/me/identity-verification', [
            'real_name' => '测试用户',
            'identity_number' => $identityNumber,
            'phone' => '13800138104',
            'phone_verification_code' => '246810',
            'personal_information_consent' => true,
        ]);
        $secondResponse->assertUnprocessable()
            ->assertJsonPath('details.errors.identity_number.0', '该身份证已绑定其他账号，不能重复认证。');

        $this->assertSame(1, DB::table('user_identity_verifications')->where('status', 'verified')->count());
        $this->assertDatabaseMissing('user_identity_verifications', ['user_id' => $second->id, 'status' => 'verified']);
    }

    public function test_provider_failure_keeps_phone_code_usable_for_retry(): void
    {
        $this->enableAliyun();
        [, $token] = $this->loginUser('13800138105');
        $this->issueIdentityCode('13800138105');
        $calls = 0;
        $this->mock(AliyunIdentityVerifier::class)
            ->shouldReceive('verify')
            ->twice()
            ->andReturnUsing(function () use (&$calls) {
                $calls++;
                if ($calls === 1) {
                    throw new RuntimeException('upstream unavailable');
                }

                return ['matched' => true, 'request_id' => 'retry-request', 'provider_code' => '1'];
            });
        $payload = [
            'real_name' => '测试用户',
            'identity_number' => '11010519491231002X',
            'phone' => '13800138105',
            'phone_verification_code' => '246810',
            'personal_information_consent' => true,
        ];

        $this->withToken($token)->postJson('/api/v1/me/identity-verification', $payload)
            ->assertStatus(503)->assertJsonPath('code', 'IDENTITY_PROVIDER_UNAVAILABLE');
        $this->withToken($token)->postJson('/api/v1/me/identity-verification', $payload)
            ->assertOk()->assertJsonPath('data.status', 'verified');
    }

    public function test_aliyun_identity_settings_require_credentials(): void
    {
        $token = $this->adminToken('identity-settings-missing-credentials');

        $this->withToken($token)->putJson('/api/v1/admin/identity-verification/settings', [
            'driver' => 'aliyun',
            'collection_enabled' => true,
            'manual_review_enabled' => false,
            'aliyun' => ['region' => 'cn-hangzhou', 'endpoint' => 'cloudauth.aliyuncs.com', 'timeout_seconds' => 8],
            'reason' => '启用阿里云实名认证但缺少凭据。',
        ])->assertUnprocessable()
            ->assertJsonPath('details.errors.access_key_id.0', '启用阿里云实名认证时必须配置 AccessKey ID 和 AccessKey Secret。');
    }

    public function test_admin_identity_list_defaults_to_all_statuses(): void
    {
        $token = $this->adminToken('identity-list-all-statuses');
        $pendingUser = User::query()->create(['nickname' => '待审用户', 'status' => 'active']);
        $verifiedUser = User::query()->create(['nickname' => '已认证用户', 'status' => 'active']);
        UserIdentityVerification::query()->create([
            'user_id' => $pendingUser->id, 'provider' => 'manual', 'status' => 'pending',
            'real_name_masked' => '张*', 'identity_number_masked' => '110***********002X',
            'identity_number_hash' => str_repeat('a', 64),
        ]);
        UserIdentityVerification::query()->create([
            'user_id' => $verifiedUser->id, 'provider' => 'aliyun', 'status' => 'verified',
            'real_name_masked' => '李*', 'identity_number_masked' => '110***********003X',
            'identity_number_hash' => str_repeat('b', 64), 'verified_at' => now(),
        ]);

        $this->withToken($token)->getJson('/api/v1/admin/identity-verifications')
            ->assertOk()->assertJsonPath('data.pagination.total', 2);
        $items = $this->withToken($token)->getJson('/api/v1/admin/user-center/users')
            ->assertOk()->assertJsonMissingPath('data.items.0.identity_number_hash')->json('data.items');
        $statuses = array_column($items, 'real_name_status', 'id');
        $this->assertSame('verified', $statuses[$verifiedUser->public_id]);
        $this->assertSame('pending', $statuses[$pendingUser->public_id]);
    }

    public function test_admin_cannot_approve_duplicate_identity_for_another_account(): void
    {
        $token = $this->adminToken('identity-review-duplicate');
        $first = User::query()->create(['nickname' => '已有认证用户', 'status' => 'active']);
        $second = User::query()->create(['nickname' => '待审重复用户', 'status' => 'active']);
        $hash = str_repeat('c', 64);
        UserIdentityVerification::query()->create([
            'user_id' => $first->id, 'provider' => 'aliyun', 'status' => 'verified',
            'real_name_masked' => '王*', 'identity_number_masked' => '110***********004X',
            'identity_number_hash' => $hash, 'verified_at' => now(),
        ]);
        $pending = UserIdentityVerification::query()->create([
            'user_id' => $second->id, 'provider' => 'manual', 'status' => 'pending',
            'real_name_masked' => '王*', 'identity_number_masked' => '110***********004X',
            'identity_number_hash' => $hash,
        ]);

        $this->withToken($token)->postJson("/api/v1/admin/identity-verifications/{$pending->public_id}/review", [
            'decision' => 'approve',
        ])->assertUnprocessable();

        $this->assertSame('pending', $pending->fresh()->status);
    }

    public function test_aliyun_manual_fallback_only_handles_provider_exceptions(): void
    {
        $this->enableAliyun(true);
        [$user, $token] = $this->loginUser('13800138109');
        $this->issueIdentityCode('13800138109');
        $this->mock(AliyunIdentityVerifier::class)->shouldReceive('verify')->once()
            ->andThrow(new RuntimeException('upstream unavailable'));
        $this->withToken($token)->postJson('/api/v1/me/identity-verification', [
            'real_name' => '测试用户', 'identity_number' => '11010519491231002X',
            'phone' => '13800138109', 'phone_verification_code' => '246810',
            'personal_information_consent' => true,
        ])->assertOk()->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.can_retry_automatically', false);
        $this->assertDatabaseHas('user_identity_verifications', [
            'user_id' => $user->id, 'provider' => 'aliyun', 'status' => 'pending',
            'failure_code' => 'provider_unavailable', 'verified_at' => null,
        ]);
    }

    public function test_old_manual_application_can_be_replaced_but_mismatch_is_never_pending(): void
    {
        $this->enableAliyun(true);
        [$user, $token] = $this->loginUser('13800138108');
        $old = UserIdentityVerification::query()->create([
            'user_id' => $user->id, 'provider' => 'manual', 'status' => 'pending',
            'real_name_masked' => '测*', 'identity_number_masked' => '110***********002X',
            'identity_number_hash' => str_repeat('b', 64),
        ]);
        $this->withToken($token)->getJson('/api/v1/me/identity-verification')
            ->assertOk()->assertJsonPath('data.can_retry_automatically', true);
        $this->issueIdentityCode('13800138108');
        $this->mock(AliyunIdentityVerifier::class)->shouldReceive('verify')->once()
            ->andReturn(['matched' => false, 'request_id' => 'test', 'provider_code' => '2']);
        $this->withToken($token)->postJson('/api/v1/me/identity-verification', [
            'real_name' => '测试用户', 'identity_number' => '11010519491231002X',
            'phone' => '13800138108', 'phone_verification_code' => '246810',
            'personal_information_consent' => true,
        ])->assertOk()->assertJsonPath('data.status', 'failed');
        $this->assertSame('superseded', $old->fresh()->failure_code);
        $this->withToken($this->adminToken('stale-identity-reviewer'))
            ->postJson("/api/v1/admin/identity-verifications/{$old->public_id}/review", ['decision' => 'approve'])
            ->assertStatus(409)->assertJsonPath('code', 'REVIEW_ALREADY_FINISHED');
        $this->assertNull($old->fresh()->verified_at);
        $this->assertDatabaseMissing('user_identity_verifications', ['user_id' => $user->id, 'status' => 'pending']);
        $this->assertDatabaseHas('user_identity_verifications', ['user_id' => $user->id, 'failure_code' => 'identity_mismatch']);
    }

    private function enableAliyun(bool $fallback = false): void
    {
        $token = $this->adminToken('identity-enable-'.str()->lower(str()->random(5)));
        $this->withToken($token)->putJson('/api/v1/admin/identity-verification/settings', [
            'driver' => 'aliyun', 'collection_enabled' => true, 'manual_review_enabled' => $fallback,
            'aliyun' => ['region' => 'cn-hangzhou', 'endpoint' => 'cloudauth.aliyuncs.com', 'timeout_seconds' => 8],
            'access_key_id' => 'LTAI5tTestOnly', 'access_key_secret' => 'test-only-secret',
            'reason' => '测试启用阿里云实名认证服务。',
        ])->assertOk();
    }

    private function adminToken(string $account): string
    {
        $admin = AdminUser::query()->create([
            'account' => $account, 'display_name' => $account,
            'password' => 'AdminPassword12345!', 'status' => 'active',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));

        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => $account, 'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');
    }

    private function issueIdentityCode(string $phone): void
    {
        // 直接调用服务发码，避免测试进程内多次 HTTP 发码触发全局限流。
        app(PhoneVerificationService::class)->issue($phone, 'identity_verification');
    }

    /** @return array{User,string} */
    private function loginUser(string $phone): array
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'identity-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', ['phone' => $phone, 'verification_code' => '246810'], $headers)->assertOk();
        $token = $login->json('data.access_token');
        foreach ($this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=account')->assertOk()->json('data') as $index => $document) {
            $this->withToken($token)->withHeaders([
                'Idempotency-Key' => "identity-consent-{$phone}-{$index}",
                'X-Client-Platform' => 'h5-browser',
            ])->postJson('/api/v1/me/legal-consents', [
                'legal_document_version_id' => $document['id'], 'action' => 'accept',
                'acknowledge_service_restriction' => false,
            ])->assertCreated();
        }

        return [User::query()->where('public_id', $login->json('data.user.id'))->firstOrFail(), $token];
    }
}
