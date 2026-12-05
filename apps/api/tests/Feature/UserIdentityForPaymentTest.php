<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Auth\Models\UserIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserIdentityForPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_skips_dev_placeholder_and_prefers_latest_login(): void
    {
        $user = User::factory()->create();
        UserIdentity::query()->create([
            'user_id' => $user->id,
            'provider' => 'wechat_mini',
            'provider_user_id' => uniqid('id-', true),
            'provider_user_value' => 'mini-dev-1787527304360-cr57uaqt',
            'last_login_at' => now()->subDays(2),
        ]);
        UserIdentity::query()->create([
            'user_id' => $user->id,
            'provider' => 'wechat_mini',
            'provider_user_id' => uniqid('id-', true),
            'provider_user_value' => 'oKLJW7MDdk0i64kth_CjO3ti9R90',
            'last_login_at' => now()->subDay(),
        ]);
        $current = UserIdentity::query()->create([
            'user_id' => $user->id,
            'provider' => 'wechat_mini',
            'provider_user_id' => uniqid('id-', true),
            'provider_user_value' => 'ofp1C3RQ7tbiZ0rKS2kOs6nFYF3s',
            'last_login_at' => now(),
        ]);

        $this->assertSame($current->id, UserIdentity::forWechatApi($user->id, 'wechat_mini')?->id);
    }

    public function test_it_returns_null_when_only_dev_placeholder_exists(): void
    {
        $user = User::factory()->create();
        UserIdentity::query()->create([
            'user_id' => $user->id,
            'provider' => 'wechat_mini',
            'provider_user_id' => uniqid('id-', true),
            'provider_user_value' => 'mini-dev-only',
        ]);

        $this->assertNull(UserIdentity::forWechatApi($user->id, 'wechat_mini'));
    }
}
