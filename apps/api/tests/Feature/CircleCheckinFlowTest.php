<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Account\Models\UserAssetAccount;
use App\Modules\Campus\Models\Campus;
use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleCheckin;
use App\Modules\Community\Models\CommunityPost;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CircleCheckinFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_member_can_check_in_once_per_day_and_receives_points(): void
    {
        $campus = $this->seedCampus();
        [$token, $user] = $this->phoneLoginWithCommunityConsent('13800139301');
        $circle = $this->makeCircle($campus);
        $this->withToken($token)->postJson("/api/v1/circles/{$circle->public_id}/join")->assertOk();

        $this->withToken($token)->getJson("/api/v1/circles/{$circle->public_id}/checkin")
            ->assertOk()
            ->assertJsonPath('data.today_checked', false)
            ->assertJsonPath('data.streak_days', 0)
            ->assertJsonPath('data.reward_points', 15);

        $this->withToken($token)
            ->postJson("/api/v1/circles/{$circle->public_id}/checkin", [
                'content' => '今天完成了高数第七章的复习，整理了错题并做了巩固练习。',
                'sync_to_circle' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.reward_points', 15)
            ->assertJsonPath('data.streak_days', 1)
            ->assertJsonPath('data.post_status', 'pending_review');

        $this->withToken($token)->getJson("/api/v1/circles/{$circle->public_id}/home?learning_stats=1")
            ->assertOk()->assertJsonPath('data.learning_stats.checkin_days', 1)
            ->assertJsonPath('data.learning_stats.study_seconds', 0)
            ->assertJsonPath('data.learning_stats.completion_rate', null);

        $record = CircleCheckin::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame(15, (int) $record->reward_points);
        $this->assertSame(15, (int) UserAssetAccount::query()->where('user_id', $user->id)->value('points_available'));

        // 同一天重复打卡被拒绝，且不会重复发积分
        $this->withToken($token)
            ->postJson("/api/v1/circles/{$circle->public_id}/checkin", [
                'content' => '再打一次卡，这次应该被今天的记录拦住。',
                'sync_to_circle' => false,
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'CIRCLE_CHECKIN_DONE');
        $this->assertSame(1, CircleCheckin::query()->where('user_id', $user->id)->count());

        $this->withToken($token)->getJson("/api/v1/circles/{$circle->public_id}/checkin")
            ->assertOk()
            ->assertJsonPath('data.today_checked', true)
            ->assertJsonPath('data.streak_days', 1)
            ->assertJsonPath('data.total_days', 1)
            ->assertJsonPath('data.recent.0.reward_points', 15);

        $this->withToken($token)->getJson("/api/v1/circles/{$circle->public_id}/checkins")
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1);
    }

    public function test_check_in_reward_is_granted_only_once_per_day_across_circles(): void
    {
        $campus = $this->seedCampus();
        [$token, $user] = $this->phoneLoginWithCommunityConsent('13800139304');
        $first = $this->makeCircle($campus);
        $second = Circle::query()->create([
            'campus_id' => $campus->id,
            'name' => '英语角晨读',
            'description' => '每天背单词、练听力',
            'category' => 'study',
            'is_published' => true,
        ]);
        foreach ([$first, $second] as $circle) {
            $this->withToken($token)->postJson("/api/v1/circles/{$circle->public_id}/join")->assertOk();
        }

        $this->withToken($token)
            ->postJson("/api/v1/circles/{$first->public_id}/checkin", [
                'content' => '今天完成了高数第七章的复习，整理了错题并做了巩固练习。',
                'sync_to_circle' => false,
            ])
            ->assertCreated()
            ->assertJsonPath('data.reward_points', 15);

        // 同一天在另一个圈子仍可打卡，但不再重复发放积分，并明确回显今日已领过奖励。
        $this->withToken($token)->getJson("/api/v1/circles/{$second->public_id}/checkin")
            ->assertOk()
            ->assertJsonPath('data.today_checked', false)
            ->assertJsonPath('data.daily_reward_claimed', true)
            ->assertJsonPath('data.reward_points', 0);

        $this->withToken($token)
            ->postJson("/api/v1/circles/{$second->public_id}/checkin", [
                'content' => '英语角打卡：背了五十个考研核心词汇，并完成两篇阅读精读。',
                'sync_to_circle' => false,
            ])
            ->assertCreated()
            ->assertJsonPath('data.reward_points', 0);

        $this->assertSame(2, CircleCheckin::query()->where('user_id', $user->id)->count());
        $this->assertSame(1, CircleCheckin::query()->where('user_id', $user->id)->where('reward_points', '>', 0)->count());
        $this->assertSame(15, (int) UserAssetAccount::query()->where('user_id', $user->id)->value('points_available'));
    }

    public function test_check_in_without_sync_does_not_publish_circle_post(): void
    {
        $campus = $this->seedCampus();
        [$token, $user] = $this->phoneLoginWithCommunityConsent('13800139302');
        $circle = $this->makeCircle($campus);
        $this->withToken($token)->postJson("/api/v1/circles/{$circle->public_id}/join")->assertOk();

        $this->withToken($token)
            ->postJson("/api/v1/circles/{$circle->public_id}/checkin", [
                'content' => '今天只做英语阅读真题，先不分享到圈子里。',
                'sync_to_circle' => false,
            ])
            ->assertCreated()
            ->assertJsonPath('data.post_id', null);

        $this->assertSame(0, CommunityPost::query()->where('user_id', $user->id)->count());
        $this->assertNull(CircleCheckin::query()->where('user_id', $user->id)->value('synced_post_id'));
    }

    public function test_check_in_requires_circle_membership(): void
    {
        $campus = $this->seedCampus();
        [$token] = $this->phoneLoginWithCommunityConsent('13800139303');
        $circle = $this->makeCircle($campus);

        $this->withToken($token)->getJson("/api/v1/circles/{$circle->public_id}/checkin")
            ->assertForbidden()
            ->assertJsonPath('code', 'CIRCLE_MEMBERSHIP_REQUIRED');
        $this->withToken($token)
            ->postJson("/api/v1/circles/{$circle->public_id}/checkin", [
                'content' => '还没入圈就想打卡，这次应该被拒绝。',
                'sync_to_circle' => false,
            ])
            ->assertForbidden()
            ->assertJsonPath('code', 'CIRCLE_MEMBERSHIP_REQUIRED');
    }

    private function makeCircle(Campus $campus): Circle
    {
        return Circle::query()->create([
            'campus_id' => $campus->id,
            'name' => '考研上岸自习室',
            'description' => '一起自习、互相监督',
            'category' => 'study',
            'is_published' => true,
        ]);
    }

    private function seedCampus(): Campus
    {
        return Campus::query()->firstOrCreate(
            ['code' => 'test-campus'],
            [
                'name' => '测试大学',
                'status' => 'active',
                'catalog_type' => 'manual',
                'catalog_status' => 'manual',
            ],
        );
    }

    /** @return array{0:string,1:User} */
    private function phoneLoginWithCommunityConsent(string $phone): array
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'circle-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', ['phone' => $phone, 'verification_code' => '246810'], $headers)->assertOk();
        $token = $login->json('data.access_token');
        $user = User::query()->where('public_id', $login->json('data.user.id'))->firstOrFail();
        $this->bindTestCampus($user);
        foreach ($this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=community')->assertOk()->json('data') as $index => $document) {
            $this->withToken($token)->withHeaders(['Idempotency-Key' => "circle-consent-{$phone}-{$index}", 'X-Client-Platform' => 'h5-browser'])
                ->postJson('/api/v1/me/legal-consents', ['legal_document_version_id' => $document['id'], 'action' => 'accept', 'acknowledge_service_restriction' => false])
                ->assertCreated();
        }

        return [$token, $user];
    }
}
