<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleMember;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 口令入圈：不绑校用户凭口令进入圈子壳，并以圈子通道使用圈内模块。
 */
class CircleCodeEntryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_user_without_campus_can_join_circle_by_code_and_enter_shell(): void
    {
        $codeCircle = $this->createCodeCircle('CIRCLE2026', 2);

        [$token] = $this->phoneLoginUnbound('13800139401');

        // 未登录也可预览口令圈介绍（此处带 token，验证 requires_login=false）
        $this->withToken($token)->getJson('/api/v1/circles/by-code/CIRCLE2026')
            ->assertOk()
            ->assertJsonPath('data.name', '考研互助口令圈')
            ->assertJsonPath('data.requires_login', false)
            ->assertJsonPath('data.joined_by_me', false);

        // 口令按大写归一化后入圈
        $this->withToken($token)->postJson('/api/v1/circles/join-by-code', ['code' => 'circle2026'])
            ->assertOk()
            ->assertJsonPath('data.joined_by_me', true)
            ->assertJsonPath('data.my_role', CircleMember::ROLE_MEMBER);

        $codeCircle->refresh();
        $this->assertSame(1, $codeCircle->code_used_count);
        $this->assertSame(CircleMember::JOINED_VIA_CODE, CircleMember::query()
            ->where('circle_id', $codeCircle->id)
            ->value('joined_via'));

        // 圈壳接口：home / tasks 均可在无校区上下文时访问
        $this->withToken($token)
            ->withHeaders(['X-Circle-Id' => $codeCircle->public_id])
            ->getJson("/api/v1/circles/{$codeCircle->public_id}/home")
            ->assertOk()
            ->assertJsonPath('data.is_member', true)
            ->assertJsonPath('data.locked', false)
            ->assertJsonPath('data.my_role', CircleMember::ROLE_MEMBER);

        $this->withToken($token)
            ->withHeaders(['X-Circle-Id' => $codeCircle->public_id])
            ->getJson("/api/v1/circles/{$codeCircle->public_id}/tasks")
            ->assertOk()
            ->assertJsonPath('data.items', []);

        // 能力接口：入口通道切换为 circle，只放行圈子与学习成长类模块
        $capabilities = $this->withToken($token)
            ->withHeaders([
                'X-Client-Platform' => 'h5-browser',
                'X-Device-Id' => 'circle-code-entry',
                'X-Circle-Id' => $codeCircle->public_id,
                'X-Entry-Channel' => 'circle',
            ])
            ->getJson('/api/v1/client-capabilities')
            ->assertOk()
            ->json('data');
        $this->assertSame('circle', $capabilities['entry_channel']);
        $this->assertSame($codeCircle->public_id, $capabilities['circle']['id']);
        $this->assertContains('module_course', $capabilities['circle_allowed_modules']);
        $this->assertNotContains('module_mall', $capabilities['circle_allowed_modules']);
    }

    public function test_code_usage_limit_and_expiry_are_enforced(): void
    {
        $codeCircle = $this->createCodeCircle('LIMITED2026', 1);

        [$firstToken] = $this->phoneLoginUnbound('13800139402');
        [$secondToken] = $this->phoneLoginUnbound('13800139403');

        $this->withToken($firstToken)->postJson('/api/v1/circles/join-by-code', ['code' => 'LIMITED2026'])->assertOk();

        // 使用次数耗尽：预览与入圈均拒绝
        $this->getJson('/api/v1/circles/by-code/LIMITED2026')->assertNotFound();
        $this->withToken($secondToken)->postJson('/api/v1/circles/join-by-code', ['code' => 'LIMITED2026'])
            ->assertStatus(422);

        $this->assertSame(1, $codeCircle->refresh()->code_used_count);

        // 过期口令同样不可用
        $expired = $this->createCodeCircle('EXPIRED2026', null);
        $expired->forceFill(['code_expires_at' => now()->subMinute()])->save();
        $this->withToken($secondToken)->postJson('/api/v1/circles/join-by-code', ['code' => 'EXPIRED2026'])
            ->assertStatus(422);
    }

    private function createCodeCircle(string $code, ?int $maxUses): Circle
    {
        return Circle::query()->create([
            'campus_id' => null,
            'access_mode' => Circle::ACCESS_CODE,
            'join_code' => $code,
            'code_max_uses' => $maxUses,
            'name' => '考研互助口令圈',
            'description' => '跨校考研互助，凭口令加入',
            'category' => 'study',
            'is_published' => true,
        ]);
    }

    /**
     * 登录但故意不绑定校区：验证口令通道不依赖 campus.bound。
     *
     * @return array{0:string,1:User}
     */
    private function phoneLoginUnbound(string $phone): array
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'circle-code-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', ['phone' => $phone, 'verification_code' => '246810'], $headers)->assertOk();
        $user = User::query()->where('public_id', $login->json('data.user.id'))->firstOrFail();

        return [$login->json('data.access_token'), $user];
    }
}
