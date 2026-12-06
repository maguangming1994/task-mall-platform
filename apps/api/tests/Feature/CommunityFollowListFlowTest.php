<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Community\Models\UserFollow;
use App\Modules\Operations\Models\FeatureFlag;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommunityFollowListFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        FeatureFlag::query()->where('code', 'module_follow')->update(['mode' => 'enabled', 'rollout_percentage' => 100]);
    }

    public function test_following_and_follower_lists_paginate_and_hide_blocked_users(): void
    {
        [$viewerToken, $viewer] = $this->phoneLoginWithConsents('13800139101');
        [, $target] = $this->phoneLoginWithConsents('13800139102');
        [, $other] = $this->phoneLoginWithConsents('13800139103');

        UserFollow::query()->create(['follower_id' => $viewer->id, 'following_id' => $target->id]);
        UserFollow::query()->create(['follower_id' => $viewer->id, 'following_id' => $other->id]);
        UserFollow::query()->create(['follower_id' => $other->id, 'following_id' => $viewer->id]);
        UserFollow::query()->create(['follower_id' => $target->id, 'following_id' => $viewer->id]);

        $this->withToken($viewerToken)
            ->getJson("/api/v1/community/users/{$viewer->public_id}/following?page=1&page_size=10")
            ->assertOk()
            ->assertJsonPath('data.type', 'following')
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.id', $other->public_id)
            ->assertJsonPath('data.items.1.id', $target->public_id)
            ->assertJsonPath('data.items.0.is_followed', true)
            ->assertJsonPath('data.items.0.is_self', false);

        $this->withToken($viewerToken)
            ->getJson("/api/v1/community/users/{$target->public_id}/followers?page=1&page_size=1")
            ->assertOk()
            ->assertJsonPath('data.type', 'followers')
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.pagination.has_more', false)
            ->assertJsonPath('data.items.0.id', $viewer->public_id)
            ->assertJsonPath('data.items.0.nickname', $viewer->nickname);

        // 拉黑后双方互不可见，且互相取关。
        $this->withToken($viewerToken)
            ->postJson("/api/v1/community/users/{$other->public_id}/block")
            ->assertOk();

        $this->withToken($viewerToken)
            ->getJson("/api/v1/community/users/{$viewer->public_id}/following?page=1&page_size=10")
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $target->public_id);

        $this->withToken($viewerToken)
            ->getJson("/api/v1/community/users/{$other->public_id}/followers?page=1&page_size=10")
            ->assertOk()
            ->assertJsonCount(0, 'data.items');
    }

    public function test_follow_lists_are_blocked_when_module_is_disabled(): void
    {
        [$viewerToken, $viewer] = $this->phoneLoginWithConsents('13800139111');
        FeatureFlag::query()->where('code', 'module_follow')->update([
            'mode' => 'disabled',
            'rollout_percentage' => 0,
            'platform_modes' => ['wechat-mini' => 'inherit', 'h5' => 'inherit'],
        ]);

        $this->withToken($viewerToken)
            ->getJson("/api/v1/community/users/{$viewer->public_id}/following")
            ->assertStatus(403);
    }

    /** @return array{0:string,1:User} */
    private function phoneLoginWithConsents(string $phone): array
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'follow-list-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', ['phone' => $phone, 'verification_code' => '246810'], $headers)->assertOk();
        $token = $login->json('data.access_token');
        $user = User::query()->where('public_id', $login->json('data.user.id'))->firstOrFail();
        $this->bindTestCampus($user);
        foreach (['community', 'account'] as $scope) {
            foreach ($this->withToken($token)->getJson("/api/v1/me/legal-consents/pending?scope={$scope}")->assertOk()->json('data') as $index => $document) {
                $this->withToken($token)->withHeaders(['Idempotency-Key' => "follow-list-consent-{$phone}-{$scope}-{$index}", 'X-Client-Platform' => 'h5-browser'])
                    ->postJson('/api/v1/me/legal-consents', ['legal_document_version_id' => $document['id'], 'action' => 'accept', 'acknowledge_service_restriction' => false])
                    ->assertCreated();
            }
        }

        return [$token, $user];
    }
}
