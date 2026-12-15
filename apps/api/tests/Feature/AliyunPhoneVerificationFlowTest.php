<?php

namespace Tests\Feature;

use App\Modules\Auth\Services\AliyunSmsSender;
use App\Modules\Auth\Services\PhoneVerificationService;
use App\Modules\Auth\Services\SmsProviderSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class AliyunPhoneVerificationFlowTest extends TestCase
{
    use RefreshDatabase;

    private const HEADERS = [
        'X-Client-Platform' => 'h5-browser',
        'X-Device-Id' => 'aliyun-sms-test-device',
    ];

    public function test_aliyun_accepted_code_can_complete_phone_login(): void
    {
        config([
            'auth_tokens.phone_verification.driver' => 'aliyun',
            'auth_tokens.phone_verification.resend_interval_seconds' => 0,
        ]);
        $this->mock(AliyunSmsSender::class)
            ->shouldReceive('send')
            ->once()
            ->with('13800138100', 'login', '246810');

        $this->postJson('/api/v1/auth/phone/verification-codes', [
            'phone' => '13800138100',
            'purpose' => 'login',
        ], self::HEADERS)
            ->assertAccepted()
            ->assertJsonPath('code', 'OK')
            ->assertJsonPath('message', '验证码已发送，请注意查收。');

        $this->postJson('/api/v1/auth/phone/login', [
            'phone' => '13800138100',
            'verification_code' => '246810',
        ], self::HEADERS)
            ->assertOk()
            ->assertJsonPath('code', 'OK');
    }

    /** @return array<string, array{string}> */
    public static function supportedPurposes(): array
    {
        $cases = [];
        foreach (SmsProviderSettingsService::PURPOSES as $purpose) {
            $cases[$purpose] = [$purpose];
        }

        return $cases;
    }

    #[DataProvider('supportedPurposes')]
    public function test_every_supported_purpose_is_accepted_by_the_verification_code_endpoint(string $purpose): void
    {
        config([
            'auth_tokens.phone_verification.driver' => 'aliyun',
            'auth_tokens.phone_verification.resend_interval_seconds' => 0,
        ]);
        $this->mock(AliyunSmsSender::class)
            ->shouldReceive('send')
            ->once()
            ->with('13800138110', $purpose, '246810');

        $this->postJson('/api/v1/auth/phone/verification-codes', [
            'phone' => '13800138110',
            'purpose' => $purpose,
        ], self::HEADERS)->assertAccepted();
    }

    public function test_provider_failure_does_not_leave_a_usable_code(): void
    {
        config([
            'auth_tokens.phone_verification.driver' => 'aliyun',
            'auth_tokens.phone_verification.resend_interval_seconds' => 0,
        ]);
        $this->mock(AliyunSmsSender::class)
            ->shouldReceive('send')
            ->once()
            ->andThrow(new RuntimeException('provider unavailable'));

        $this->postJson('/api/v1/auth/phone/verification-codes', [
            'phone' => '13800138101',
            'purpose' => 'login',
        ], self::HEADERS)
            ->assertServiceUnavailable()
            ->assertJsonPath('code', 'PHONE_VERIFICATION_PROVIDER_UNAVAILABLE');

        $this->postJson('/api/v1/auth/phone/login', [
            'phone' => '13800138101',
            'verification_code' => '246810',
        ], self::HEADERS)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'PHONE_VERIFICATION_FAILED');
    }

    public function test_only_mainland_phone_numbers_are_accepted(): void
    {
        $this->postJson('/api/v1/auth/phone/verification-codes', [
            'phone' => '+1 4155550123',
            'purpose' => 'login',
        ], self::HEADERS)
            ->assertUnprocessable()
            ->assertJsonPath('details.errors.phone.0', '仅支持中国大陆手机号。');
    }

    public function test_plus_86_prefix_is_normalized_before_sending(): void
    {
        config([
            'auth_tokens.phone_verification.driver' => 'aliyun',
            'auth_tokens.phone_verification.resend_interval_seconds' => 0,
        ]);
        $this->mock(AliyunSmsSender::class)
            ->shouldReceive('send')
            ->once()
            ->with('13800138103', 'login', '246810');

        $this->postJson('/api/v1/auth/phone/verification-codes', [
            'phone' => '+86 138-0013-8103',
            'purpose' => 'login',
        ], self::HEADERS)->assertAccepted();

        $this->postJson('/api/v1/auth/phone/login', [
            'phone' => '13800138103',
            'verification_code' => '246810',
        ], self::HEADERS)->assertOk();
    }

    public function test_code_is_bound_to_the_requesting_device(): void
    {
        config([
            'auth_tokens.phone_verification.driver' => 'log',
            'auth_tokens.phone_verification.resend_interval_seconds' => 0,
        ]);
        $service = app(PhoneVerificationService::class);
        $service->issue('13800138104', 'login', 'device-a');

        $this->assertTrue($service->check('13800138104', 'login', '246810', 'device-a'));
        $this->assertFalse($service->check('13800138104', 'login', '246810', 'device-b'));
        $this->assertTrue($service->check('13800138104', 'login', '246810', 'device-a'));
    }

    public function test_repeated_requests_return_a_chinese_rate_limit_error(): void
    {
        config([
            'auth_tokens.phone_verification.driver' => 'log',
            'auth_tokens.phone_verification.resend_interval_seconds' => 60,
        ]);

        $payload = [
            'phone' => '13800138102',
            'purpose' => 'login',
        ];
        $this->postJson('/api/v1/auth/phone/verification-codes', $payload, self::HEADERS)
            ->assertAccepted();

        $this->postJson('/api/v1/auth/phone/verification-codes', $payload, self::HEADERS)
            ->assertStatus(429)
            ->assertJsonPath('code', 'PHONE_VERIFICATION_RATE_LIMITED')
            ->assertJsonPath('message', '验证码发送过于频繁，请稍后再试。')
            ->assertJsonPath('details.retry_after_seconds', 60);
    }
}
