<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Circle\Models\Circle;
use App\Modules\Circle\Models\CircleMember;
use App\Modules\Course\Models\Course;
use App\Modules\Course\Models\CourseEnrollment;
use App\Modules\Material\Models\Material;
use App\Modules\Operations\Models\FeatureFlag;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 圈子白名单：未绑校的口令圈成员可报名圈内课程、投喂资料，且不写入任何校区。
 */
class CircleChannelWhitelistTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        FeatureFlag::query()
            ->whereIn('code', ['module_course', 'module_material', 'module_material_post', 'module_community_post'])
            ->update(['mode' => 'enabled', 'rollout_percentage' => 100]);
    }

    public function test_circle_member_without_campus_can_enroll_course_and_post_material(): void
    {
        $circle = $this->createCodeCircle();
        [$token] = $this->phoneLoginUnboundAndConsent('13800139501');

        $this->withToken($token)->postJson('/api/v1/circles/join-by-code', ['code' => 'WHITELIST2026'])->assertOk();
        $this->assertSame(
            CircleMember::STATUS_ACTIVE,
            CircleMember::query()->where('circle_id', $circle->id)->value('status'),
        );

        $course = $this->createPlatformCourse();
        $circleHeaders = [
            'X-Circle-Id' => $circle->public_id,
            'Idempotency-Key' => 'circle-course-enroll-001',
        ];

        // 圈内成员 + 口令通道：无需绑校即可报名平台公开课程
        $this->withToken($token)->withHeaders($circleHeaders)
            ->postJson('/api/v1/courses/'.$course->public_id.'/enrollments', [])
            ->assertCreated()
            ->assertJsonPath('data.enrollment.status', CourseEnrollment::STATUS_ACTIVE);

        $enrollment = CourseEnrollment::query()->where('course_id', $course->id)->firstOrFail();
        $this->assertNull($enrollment->campus_id, '口令圈无校区时报名不应写入校区');
        $this->assertSame(CourseEnrollment::SOURCE_FREE, $enrollment->source);

        // 未携带圈子上下文：仍按校区规则拦截
        $this->withToken($token)->withHeaders([
            'X-Circle-Id' => '',
            'Idempotency-Key' => 'circle-course-enroll-002',
        ])
            ->postJson('/api/v1/courses/'.$course->public_id.'/enrollments', [])
            ->assertStatus(403)
            ->assertJsonPath('code', 'CAMPUS_NOT_BOUND');

        // 资料投喂：圈内成员无需绑校，资料以平台级（无校区）进入审核
        $this->withToken($token)->withHeaders(['X-Circle-Id' => $circle->public_id])
            ->postJson('/api/v1/materials', [
                'share_text' => '考研英语 真题合集 https://pan.baidu.com/s/1CircleMaterial 提取码：ab12',
                'agreement_accepted' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.material.status', 'pending');

        $material = Material::query()->where('share_url', 'https://pan.baidu.com/s/1CircleMaterial')->firstOrFail();
        $this->assertNull($material->campus_id, '口令圈投喂资料应为平台级资料');
        $this->assertSame($circle->id, $material->circle_id, '圈子壳内投喂资料应归属当前圈子');

        // 审核通过后可在圈内资料区看到
        $material->update(['status' => 'approved']);
        $this->withToken($token)
            ->withHeaders(['X-Circle-Id' => $circle->public_id])
            ->getJson("/api/v1/circles/{$circle->public_id}/materials")
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $material->public_id)
            ->assertJsonPath('data.items.0.is_circle_material', true);

        // 圈内发动态：未绑校成员带上圈子上下文即可直接发布到本圈
        $this->withToken($token)
            ->withHeaders(['X-Circle-Id' => $circle->public_id])
            ->postJson('/api/v1/community/posts', [
                'title' => '圈内第一条动态分享给大家',
                'content' => '大家好，这里是圈子壳内的发帖入口。以后圈里的学习资料、活动通知和经验分享都可以直接发在这里，欢迎大家一起交流。',
                'circle_ids' => [$circle->public_id],
            ])
            ->assertCreated();
        $this->assertDatabaseHas('community_post_circles', ['circle_id' => $circle->id]);

        // 未携带圈子上下文：资料投喂仍要求绑校
        $this->withToken($token)->withHeaders(['X-Circle-Id' => ''])->postJson('/api/v1/materials', [
            'share_text' => '线性代数 笔记 https://pan.baidu.com/s/1NoCircleMaterial 提取码：cd34',
            'agreement_accepted' => true,
        ])->assertStatus(403)->assertJsonPath('code', 'CAMPUS_NOT_BOUND');

        $fetch = '/api/v1/materials/'.$material->public_id.'/fetch';
        $this->flushHeaders();
        $this->travel(2)->minutes();
        [$reader] = $this->phoneLoginUnboundAndConsent('13800139502');
        $this->withToken($reader)->withHeaders(['X-Circle-Id' => ''])
            ->postJson($fetch)->assertNotFound();
        $this->withToken($reader)->postJson('/api/v1/circles/join-by-code', ['code' => 'WHITELIST2026'])->assertOk();
        $first = $this->withToken($reader)->withHeaders(['X-Circle-Id' => $circle->public_id, 'X-Entry-Channel' => 'circle'])
            ->postJson($fetch)->assertOk()
            ->assertJsonPath('data.share_url', $material->share_url)
            ->assertJsonPath('data.extract_code', 'ab12')
            ->assertJsonPath('data.already_owned', false);
        $this->withToken($reader)->postJson($fetch)->assertOk()
            ->assertJsonPath('data.already_owned', true)
            ->assertJsonPath('data.quota.total_remaining', $first->json('data.quota.total_remaining'));
        $this->assertSame(1, (int) $material->fresh()->fetch_count);
    }

    private function createCodeCircle(): Circle
    {
        return Circle::query()->create([
            'campus_id' => null,
            'access_mode' => Circle::ACCESS_CODE,
            'join_code' => 'WHITELIST2026',
            'name' => '跨校学习圈',
            'description' => '课程与资料共享',
            'category' => 'study',
            'is_published' => true,
        ]);
    }

    private function createPlatformCourse(): Course
    {
        $tutor = User::query()->create(['nickname' => '课程导师', 'status' => 'active']);

        return Course::query()->create([
            'campus_id' => null,
            'tutor_id' => $tutor->id,
            'type' => Course::TYPE_VIDEO,
            'title' => '圈子公开课',
            'visible_scope' => Course::VISIBLE_ALL,
            'status' => Course::STATUS_PUBLISHED,
            'access_type' => Course::ACCESS_FREE,
            'sale_type' => Course::SALE_FREE,
            'published_at' => now(),
        ]);
    }

    /**
     * 登录 + 完成账号法务同意，但不绑定校区。
     *
     * @return array{0: string, 1: User}
     */
    private function phoneLoginUnboundAndConsent(string $phone): array
    {
        $headers = ['X-Client-Platform' => 'h5-browser', 'X-Device-Id' => 'circle-whitelist-'.$phone];
        $this->postJson('/api/v1/auth/phone/verification-codes', ['phone' => $phone, 'purpose' => 'login'], $headers)->assertAccepted();
        $login = $this->postJson('/api/v1/auth/phone/login', ['phone' => $phone, 'verification_code' => '246810'], $headers)->assertOk();
        $token = $login->json('data.access_token');

        $pending = $this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope=account')->json('data');
        foreach ($pending as $index => $document) {
            $this->withToken($token)->withHeaders([
                'Idempotency-Key' => 'circle-whitelist-consent-'.$phone.'-'.$index,
                'X-Client-Platform' => 'h5-browser',
            ])->postJson('/api/v1/me/legal-consents', [
                'legal_document_version_id' => $document['id'],
                'action' => 'accept',
                'acknowledge_service_restriction' => false,
            ])->assertCreated();
        }
        foreach (['community', 'task'] as $scope) {
            $pending = $this->withToken($token)->getJson('/api/v1/me/legal-consents/pending?scope='.$scope)->json('data');
            foreach ($pending as $index => $document) {
                $this->withToken($token)->withHeaders([
                    'Idempotency-Key' => 'circle-whitelist-consent-'.$phone.'-'.$scope.'-'.$index,
                    'X-Client-Platform' => 'h5-browser',
                ])->postJson('/api/v1/me/legal-consents', [
                    'legal_document_version_id' => $document['id'],
                    'action' => 'accept',
                    'acknowledge_service_restriction' => false,
                ])->assertCreated();
            }
        }

        $user = User::query()->where('public_id', $login->json('data.user.id'))->firstOrFail();

        return [$token, $user];
    }
}
