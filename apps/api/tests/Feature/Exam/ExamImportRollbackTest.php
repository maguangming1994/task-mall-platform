<?php

namespace Tests\Feature\Exam;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Exam\Models\ExamImportBatch;
use App\Modules\Exam\Models\ExamPaperQuestion;
use App\Modules\Exam\Models\ExamQuestion;
use App\Modules\Legal\Http\Middleware\RequireLegalConsent;
use App\Modules\Operations\Models\FeatureFlag;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/**
 * 试题导入批次回滚：建立批次-试题关联，回滚删除未被引用的试题。
 */
class ExamImportRollbackTest extends TestCase
{
    use RefreshDatabase;

    private string $adminToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([ThrottleRequests::class, RequireLegalConsent::class]);
        $this->seed(DatabaseSeeder::class);
        $this->seed(RbacSeeder::class);
        FeatureFlag::query()->updateOrCreate(
            ['code' => 'module_exam'],
            ['name' => '培训考核', 'mode' => 'enabled', 'rollout_percentage' => 100, 'platform_modes' => ['h5' => 'enabled']],
        );
        $this->adminToken = $this->adminToken();
    }

    public function test_import_links_questions_to_batch_and_rollback_removes_them(): void
    {
        $csv = implode("\n", [
            '题型,题干,选项A,选项B,正确答案,解析,分类',
            '单选题,回滚测试题一,选项A,选项B,A,解析一,回滚分类',
            '判断题,回滚测试题二,,,正确,解析二,回滚分类',
            '单选题,回滚测试题三（无效）,选项A,选项B,Z,解析三,回滚分类',
        ]);

        $this->withToken($this->adminToken)
            ->post('/api/v1/admin/exam/questions/import', [
                'file' => UploadedFile::fake()->createWithContent('batch.csv', $csv),
                'dry_run' => false,
            ])
            ->assertOk();

        // 2 道有效题入库并关联到批次，1 道格式错误被跳过。
        $this->assertSame(2, ExamQuestion::query()->count());
        $batch = ExamImportBatch::query()->firstOrFail();
        $this->assertSame(2, ExamQuestion::query()->where('import_batch_id', $batch->id)->count());

        // 列表返回剩余试题数与未回滚状态。
        $item = $this->withToken($this->adminToken)
            ->getJson('/api/v1/admin/exam/import-batches')
            ->assertOk()
            ->json('data.items.0');
        $this->assertSame(2, $item['remaining']);
        $this->assertNull($item['rolled_back_at']);

        // 回滚：删除 2 道，无被引用阻塞。
        $result = $this->withToken($this->adminToken)
            ->postJson('/api/v1/admin/exam/import-batches/'.$batch->public_id.'/rollback')
            ->assertOk()
            ->json('data');
        $this->assertSame(2, $result['deleted']);
        $this->assertSame(0, $result['blocked']);
        $this->assertSame(0, $result['remaining']);
        $this->assertSame(0, ExamQuestion::query()->count());

        $refreshed = $this->withToken($this->adminToken)
            ->getJson('/api/v1/admin/exam/import-batches')
            ->assertOk()
            ->json('data.items.0');
        $this->assertSame(0, $refreshed['remaining']);
        $this->assertNotNull($refreshed['rolled_back_at']);

        // 再次回滚空批次应 422。
        $this->withToken($this->adminToken)
            ->postJson('/api/v1/admin/exam/import-batches/'.$batch->public_id.'/rollback')
            ->assertStatus(422);
    }

    public function test_rollback_keeps_questions_referenced_by_papers(): void
    {
        $csv = implode("\n", [
            '题型,题干,选项A,选项B,正确答案,解析,分类',
            '单选题,被试卷引用的题,选项A,选项B,A,解析一,回滚分类',
            '判断题,可被回滚的题,,,正确,解析二,回滚分类',
        ]);

        $this->withToken($this->adminToken)
            ->post('/api/v1/admin/exam/questions/import', [
                'file' => UploadedFile::fake()->createWithContent('batch.csv', $csv),
                'dry_run' => false,
            ])
            ->assertOk();

        $batch = ExamImportBatch::query()->firstOrFail();
        $questions = ExamQuestion::query()->where('import_batch_id', $batch->id)->orderBy('id')->get();
        $inPaper = $questions[0];
        $free = $questions[1];

        // 用第 1 道题组一张试卷。
        $this->withToken($this->adminToken)->postJson('/api/v1/admin/exam/papers', [
            'title' => '回滚保护试卷',
            'description' => null,
            'pass_score' => 60,
            'max_attempts' => 3,
            'duration_minutes' => 30,
            'status' => 'published',
            'questions' => [['id' => $inPaper->public_id, 'score' => 100]],
        ])->assertCreated();

        $result = $this->withToken($this->adminToken)
            ->postJson('/api/v1/admin/exam/import-batches/'.$batch->public_id.'/rollback')
            ->assertOk()
            ->json('data');

        // 仅删除未被引用的 1 道，被引用的 1 道保留。
        $this->assertSame(1, $result['deleted']);
        $this->assertSame(1, $result['blocked']);
        $this->assertSame(1, ExamQuestion::query()->count());
        $this->assertTrue(ExamQuestion::query()->whereKey($inPaper->id)->exists());
        $this->assertFalse(ExamQuestion::query()->whereKey($free->id)->exists());
        $this->assertSame(1, ExamPaperQuestion::query()->where('question_id', $inPaper->id)->count());

        // 列表显示剩余 1 道，已回滚标记已置位。
        $item = $this->withToken($this->adminToken)
            ->getJson('/api/v1/admin/exam/import-batches')
            ->assertOk()
            ->json('data.items.0');
        $this->assertSame(1, $item['remaining']);
        $this->assertNotNull($item['rolled_back_at']);
    }

    public function test_rollback_requires_question_manage_permission(): void
    {
        $csv = implode("\n", [
            '题型,题干,选项A,选项B,正确答案,解析,分类',
            '判断题,权限校验题,,,正确,解析,回滚分类',
        ]);
        $this->withToken($this->adminToken)
            ->post('/api/v1/admin/exam/questions/import', [
                'file' => UploadedFile::fake()->createWithContent('batch.csv', $csv),
                'dry_run' => false,
            ])
            ->assertOk();

        $batch = ExamImportBatch::query()->firstOrFail();

        // 仅 exam.view 权限（无 question_manage）的校区代理不能回滚。
        $agent = AdminUser::query()->create([
            'account' => 'rollback-view-only',
            'display_name' => '只读代理',
            'password' => 'StrongPassword123!',
            'status' => 'active',
        ]);
        $agent->roles()->attach(Role::query()->where('code', 'campus_agent')->value('id'));
        $agentToken = $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'rollback-view-only',
            'password' => 'StrongPassword123!',
        ])->assertOk()->json('data.access_token');

        $this->withToken($agentToken)
            ->postJson('/api/v1/admin/exam/import-batches/'.$batch->public_id.'/rollback')
            ->assertForbidden();
    }

    private function adminToken(): string
    {
        $admin = AdminUser::query()->create([
            'account' => 'rollback-admin',
            'display_name' => '导入回滚管理员',
            'password' => 'AdminPassword12345!',
        ]);
        $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));

        return $this->postJson('/api/v1/admin/auth/login', [
            'account' => 'rollback-admin',
            'password' => 'AdminPassword12345!',
        ])->assertOk()->json('data.access_token');
    }
}
