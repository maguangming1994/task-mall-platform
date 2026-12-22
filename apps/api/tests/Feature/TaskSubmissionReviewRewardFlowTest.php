<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Assets\Models\CouponTemplate;
use App\Modules\Operations\Models\FeatureFlag;
use App\Modules\Talent\Models\TalentLevel;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Services\TalentLevelService;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskClaim;
use App\Modules\Task\Models\TaskRewardBudget;
use App\Modules\Task\Models\TaskRewardDelivery;
use App\Modules\Task\Models\TaskRiskCase;
use App\Modules\Task\Services\TaskClaimService;
use App\Modules\Task\Services\TaskRewardDeliveryService;
use App\Modules\Task\Services\TaskSubmissionService;
use App\Modules\Task\Services\TaskVerificationService;
use App\Modules\Upload\Models\UploadedFile;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Database\Seeders\TalentDictionarySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TaskSubmissionReviewRewardFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_required_custom_steps_are_validated_from_the_claim_snapshot(): void
    {
        $steps = [
            ['id' => 'answer', 'kind' => 'form_input', 'title' => '填写订单号', 'description' => '填写已完成订单号。', 'input_type' => 'text', 'required' => true],
            ['id' => 'proof', 'kind' => 'verification_image', 'title' => '上传订单截图', 'description' => '上传清晰订单截图。', 'input_type' => 'image', 'required' => true, 'min_files' => 1, 'max_files' => 2],
            ['id' => 'confirm', 'kind' => 'confirmation', 'title' => '确认信息真实', 'description' => '确认提交内容真实有效。', 'input_type' => 'none', 'required' => true],
        ];
        [, , $task] = $this->publishedTask('step-schema-submit', [['type' => 'points', 'points' => 10]], 'claim_and_submit', $steps);
        $user = $this->eligibleUser();
        $claim = app(TaskClaimService::class)->claim($user, $task, 'step-schema-claim');
        $file = $this->cleanFile($user, 'step-schema-file');
        $service = app(TaskSubmissionService::class);

        try {
            $service->submit($user, $claim, ['text' => '尝试绕过步骤校验', 'fields' => []], [$file->public_id], 'step-schema-invalid');
            $this->fail('Expected required step validation error.');
        } catch (ValidationException) {
            $submission = $service->submit($user, $claim, ['text' => '按步骤提交', 'fields' => [
                'steps' => ['answer' => 'ORDER-20260805'],
                'step_files' => ['proof' => [$file->public_id]],
                'completed_steps' => ['confirm' => true],
            ]], [$file->public_id], 'step-schema-valid');
        }

        $this->assertSame('submitted', $submission->status);
        $this->assertSame('ORDER-20260805', $submission->content_snapshot['fields']['steps']['answer']);
    }

    public function test_submit_withdraw_and_resubmit_are_idempotent_and_withdraw_does_not_restore_count(): void
    {
        [, , $task] = $this->publishedTask('manual-submit', [['type' => 'points', 'points' => 10]]);
        $user = $this->eligibleUser();
        $claim = app(TaskClaimService::class)->claim($user, $task, 'manual-submit-claim');
        $file = $this->cleanFile($user, 'manual-submit-file');
        $service = app(TaskSubmissionService::class);

        $first = $service->submit($user, $claim, ['text' => '第一次提交', 'fields' => []], [$file->public_id], 'manual-submit-first');
        $same = $service->submit($user, $claim, ['text' => '重复请求', 'fields' => []], [], 'manual-submit-first');
        $this->assertSame($first->public_id, $same->public_id);
        $service->withdraw($user, $first, '发现材料需要更正', 'manual-submit-withdraw');
        $second = $service->submit($user, $claim->fresh(), ['text' => '第二次提交', 'fields' => ['answer' => 'ok']], [], 'manual-submit-second');

        $this->assertSame(2, $second->submission_no);
        $this->assertSame(2, $claim->fresh()->submission_count);
        $this->assertSame('submitted', $claim->fresh()->status);
        $this->assertSame('under_review', $claim->fresh()->execution_status);
        $this->assertSame('queued', $claim->fresh()->review_status);
        $this->assertDatabaseCount('task_submissions', 2);
        $this->assertDatabaseHas('task_submissions', ['id' => $first->id, 'status' => 'withdrawn']);
        $service->withdraw($user, $second, '撤回后到期', 'manual-submit-withdraw-again');
        $claim->update(['completion_deadline_at' => now()->subMinute()]);
        $this->assertSame(1, app(TaskClaimService::class)->expireDue());
        $this->assertSame('expired', $claim->fresh()->status);
        $this->assertSame('released', $claim->fresh()->slot_status);
        $this->assertSame(0, app(TaskClaimService::class)->expireDue());
    }

    public function test_reviewer_can_preview_only_clean_files_attached_to_the_selected_submission(): void
    {
        Storage::fake('local');
        [$token, , $task] = $this->publishedTask('submission-file-preview', [['type' => 'points', 'points' => 10]]);
        $user = $this->eligibleUser();
        $claim = app(TaskClaimService::class)->claim($user, $task, 'submission-file-preview-claim');
        $file = $this->cleanFile($user, 'submission-file-preview-attached');
        $unrelated = $this->cleanFile($user, 'submission-file-preview-unrelated');
        Storage::disk('local')->put($file->quarantine_path, 'clean-image-content');
        Storage::disk('local')->put($unrelated->quarantine_path, 'unrelated-image-content');
        $submission = app(TaskSubmissionService::class)->submit($user, $claim, ['text' => '已提交审核凭证', 'fields' => []], [$file->public_id], 'submission-file-preview-submit');

        $this->withToken($token)
            ->get('/api/v1/admin/task-submissions/'.$submission->public_id.'/files/'.$file->public_id)
            ->assertOk()
            ->assertHeader('content-type', 'image/png')
            ->assertHeader('cache-control', 'no-store, private');

        $this->withToken($token)
            ->get('/api/v1/admin/task-submissions/'.$submission->public_id.'/files/'.$unrelated->public_id)
            ->assertNotFound();
    }

    public function test_unavailable_submission_media_can_be_retried_after_storage_recovers(): void
    {
        Storage::fake('local');
        [$token, , $task] = $this->publishedTask('media-retry', [['type' => 'points', 'points' => 10]]);
        $user = $this->eligibleUser();
        $claim = app(TaskClaimService::class)->claim($user, $task, 'media-retry-claim');
        $file = $this->cleanFile($user, 'media-retry');
        $submission = app(TaskSubmissionService::class)->submit($user, $claim, ['text' => '凭证', 'fields' => []], [$file->public_id], 'media-retry-submit');
        $url = '/api/v1/admin/task-submissions/'.$submission->public_id.'/files/'.$file->public_id;
        $this->withToken($token)->get($url)->assertStatus(503)->assertJsonPath('code', 'FILE_NOT_AVAILABLE');
        foreach (['webm' => 'video/webm', 'pdf' => 'application/pdf', 'txt' => 'text/plain'] as $ext => $mime) {
            $file->update(['original_name' => 'proof.'.$ext, 'extension' => $ext, 'detected_mime' => $mime]);
            $content = 'test-content-'.$ext;
            Storage::disk('local')->put($file->quarantine_path, $content);
            $response = $this->withToken($token)->get($url)->assertOk()->assertDownload('proof.'.$ext)
                ->assertHeader('cache-control', 'no-store, private');
            $this->assertStringStartsWith($mime, $response->headers->get('content-type'));
            $this->assertSame($content, $response->streamedContent());
        }
    }

    public function test_admin_can_export_all_submitted_orders_of_a_task_as_csv(): void
    {
        [$token, , $task] = $this->publishedTask('order-export', [['type' => 'points', 'points' => 10]]);
        $users = User::factory()->count(2)->create(['status' => 'active', 'phone_verified_at' => now()]);
        foreach ($users as $index => $user) {
            $claim = app(TaskClaimService::class)->claim($user, $task, 'order-export-claim-'.$index);
            app(TaskSubmissionService::class)->submit($user, $claim, ['text' => '订单导出提交 '.$index, 'fields' => []], [], 'order-export-submit-'.$index);
        }

        $response = $this->withToken($token)->get('/api/v1/admin/tasks/'.$task->public_id.'/orders/export');

        $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $content = $response->streamedContent();
        $rows = array_map('str_getcsv', array_values(array_filter(explode("\n", str_replace("\xEF\xBB\xBF", '', trim($content))))));
        $this->assertCount(3, $rows);
        $this->assertSame('订单号', $rows[0][0]);
        $this->assertNotContains('领取批次号', $rows[0]);
        $this->assertNotContains('平台账号', $rows[0]);
        $this->assertContains($task->public_id, array_column($rows, 1));
        // 导出列会随后台可选字段调整，按表头定位「用户昵称」列，避免写死列号。
        $nicknameColumn = array_search('用户昵称', $rows[0], true);
        $this->assertNotFalse($nicknameColumn);
        foreach ($users as $user) {
            $this->assertContains($user->nickname, array_column($rows, $nicknameColumn));
        }
    }

    public function test_order_export_can_select_submitted_fields_and_returns_signed_evidence_urls(): void
    {
        Storage::fake('local');
        $steps = [
            ['id' => 'xiaohongshu_link', 'kind' => 'form_input', 'title' => '小红书链接', 'description' => '填写小红书笔记链接。', 'input_type' => 'text', 'required' => true],
            ['id' => 'xiaohongshu_shot', 'kind' => 'verification_image', 'title' => '小红书截图', 'description' => '上传小红书笔记截图。', 'input_type' => 'image', 'required' => true, 'min_files' => 1, 'max_files' => 3],
        ];
        [$token, , $task] = $this->publishedTask('custom-order-export', [['type' => 'points', 'points' => 10]], 'claim_and_submit', $steps);
        $user = $this->eligibleUser();
        $claim = app(TaskClaimService::class)->claim($user, $task, 'custom-order-export-claim');
        $file = $this->cleanFile($user, 'custom-order-export-file');
        Storage::disk('local')->put($file->quarantine_path, 'xiaohongshu-screenshot-bytes');
        app(TaskSubmissionService::class)->submit($user, $claim, [
            'text' => '已完成小红书任务',
            'fields' => [
                'steps' => ['xiaohongshu_link' => 'https://www.xiaohongshu.com/explore/abc123'],
                'step_files' => ['xiaohongshu_shot' => [$file->public_id]],
                'completed_steps' => [],
            ],
        ], [$file->public_id], 'custom-order-export-submit');

        $options = $this->withToken($token)->getJson('/api/v1/admin/tasks/'.$task->public_id.'/orders/export-options')->assertOk();
        $submissionKeys = array_column($options->json('data.submission_fields'), 'key');
        $this->assertContains('step:xiaohongshu_link', $submissionKeys);
        $this->assertContains('step_files:xiaohongshu_shot', $submissionKeys);

        $fields = 'system:order_id,step:xiaohongshu_link,step_files:xiaohongshu_shot';
        $response = $this->withToken($token)->get('/api/v1/admin/tasks/'.$task->public_id.'/orders/export?fields='.urlencode($fields));
        $response->assertOk();
        $rows = array_map('str_getcsv', array_values(array_filter(explode("\n", str_replace("\xEF\xBB\xBF", '', trim($response->streamedContent()))))));
        $this->assertSame(['订单号', '小红书链接', '小红书截图（截图/附件）'], $rows[0]);
        $this->assertSame($claim->public_id, $rows[1][0]);
        $this->assertSame('https://www.xiaohongshu.com/explore/abc123', $rows[1][1]);
        $this->assertMatchesRegularExpression('~https?://\S+~', $rows[1][2]);

        $url = $rows[1][2];
        $path = (string) parse_url($url, PHP_URL_PATH);
        $query = (string) parse_url($url, PHP_URL_QUERY);
        $fileResponse = $this->get($path.'?'.$query);
        $fileResponse->assertOk();
        $this->assertSame('xiaohongshu-screenshot-bytes', $fileResponse->streamedContent());
    }

    public function test_opening_a_submission_starts_review_and_the_reviewing_queue_keeps_it_visible(): void
    {
        [$token, , $task] = $this->publishedTask('start-review-queue', [['type' => 'points', 'points' => 10]]);
        $user = $this->eligibleUser();
        $claim = app(TaskClaimService::class)->claim($user, $task, 'start-review-queue-claim');
        $submission = app(TaskSubmissionService::class)->submit($user, $claim, ['text' => '等待审核', 'fields' => []], [], 'start-review-queue-submit');

        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'start-review-queue-open'])
            ->postJson('/api/v1/admin/task-submissions/'.$submission->public_id.'/start-review')
            ->assertOk()
            ->assertJsonPath('data.status', 'reviewing');

        $this->assertSame('reviewing', $claim->fresh()->status);
        $this->assertSame('under_review', $claim->fresh()->execution_status);
        $this->assertSame('reviewing', $claim->fresh()->review_status);
        $this->assertDatabaseHas('notifications', ['user_id' => $user->id, 'scene_code' => 'task_review_started']);
        $this->withToken($token)->getJson('/api/v1/admin/task-submissions?status=reviewing')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $submission->public_id)
            ->assertJsonPath('data.items.0.status', 'reviewing')
            ->assertJsonPath('data.items.0.execution_status', 'under_review')
            ->assertJsonPath('data.items.0.execution_status_label', '审核中')
            ->assertJsonPath('data.items.0.review_status', 'reviewing')
            ->assertJsonPath('data.items.0.review_status_label', '审核中');

        $this->withToken($token)->getJson('/api/v1/admin/task-submissions?execution_status=under_review&review_status=reviewing')
            ->assertOk()
            ->assertJsonCount(1, 'data.items');
    }

    public function test_start_review_response_includes_task_snapshot_steps_for_admin_audit_dialog(): void
    {
        // F3 回归：后台审核弹窗在 start-review 后直接执行 target.task_steps.map(...)，
        // 单条动作响应必须与列表项一致携带 task_steps / task_title，否则前端抛 TypeError。
        $steps = [
            ['id' => 'answer', 'kind' => 'form_input', 'title' => '填写订单号', 'input_type' => 'text', 'required' => false],
            ['id' => 'proof', 'kind' => 'verification_image', 'title' => '上传截图', 'input_type' => 'image', 'required' => false],
        ];
        [$token, , $task] = $this->publishedTask('snapshot-context', [['type' => 'points', 'points' => 10]], 'claim_and_submit', $steps);
        $user = $this->eligibleUser();
        $claim = app(TaskClaimService::class)->claim($user, $task, 'snapshot-context-claim');
        $submission = app(TaskSubmissionService::class)->submit($user, $claim, ['text' => '提交审核', 'fields' => []], [], 'snapshot-context-submit');

        $response = $this->withToken($token)->withHeaders(['Idempotency-Key' => 'snapshot-context-start'])
            ->postJson('/api/v1/admin/task-submissions/'.$submission->public_id.'/start-review')
            ->assertOk();
        $data = $response->json('data');
        $expectedTitle = $claim->fresh()->task_snapshot['title'];
        $this->assertSame($expectedTitle, $data['task_title'] ?? null);
        $this->assertSame('answer', $data['task_steps'][0]['id'] ?? null);
        $this->assertSame('填写订单号', $data['task_steps'][0]['title'] ?? null);
        $this->assertSame('proof', $data['task_steps'][1]['id'] ?? null);
        $this->assertFalse($data['talent_only'] ?? true);
    }

    public function test_review_lock_can_be_released_and_transferred_only_by_its_owner(): void
    {
        [$ownerToken, $owner, $task] = $this->publishedTask('review-lock', [['type' => 'points', 'points' => 10]]);
        [$otherToken, $other] = $this->admin('review-lock-other');
        $user = $this->eligibleUser();
        $claim = app(TaskClaimService::class)->claim($user, $task, 'review-lock-claim');
        $submission = app(TaskSubmissionService::class)->submit($user, $claim, ['text' => '等待审核', 'fields' => []], [], 'review-lock-submit');

        $this->withToken($ownerToken)->withHeaders(['Idempotency-Key' => 'review-lock-owner-start'])
            ->postJson('/api/v1/admin/task-submissions/'.$submission->public_id.'/start-review')
            ->assertOk()->assertJsonPath('data.reviewer.id', $owner->public_id);

        $this->withToken($otherToken)->withHeaders(['Idempotency-Key' => 'review-lock-other-start'])
            ->postJson('/api/v1/admin/task-submissions/'.$submission->public_id.'/start-review')
            ->assertUnprocessable();

        $this->withToken($ownerToken)->withHeaders(['Idempotency-Key' => 'review-lock-transfer'])
            ->postJson('/api/v1/admin/task-submissions/'.$submission->public_id.'/transfer-review', [
                'target_admin_id' => $other->public_id, 'reason' => '交由当班审核员继续处理。',
            ])->assertOk()->assertJsonPath('data.reviewer.id', $other->public_id);

        $this->withToken($otherToken)->withHeaders(['Idempotency-Key' => 'review-lock-release'])
            ->postJson('/api/v1/admin/task-submissions/'.$submission->public_id.'/release-review', ['reason' => '暂时释放到公共审核队列。'])
            ->assertOk()->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.reviewer', null);
    }

    public function test_step_review_rejects_only_failed_steps_and_resubmission_reuses_approved_material(): void
    {
        $steps = [
            ['id' => 'answer', 'kind' => 'form_input', 'title' => '填写订单号', 'description' => '填写订单号。', 'input_type' => 'text', 'required' => true],
            ['id' => 'proof', 'kind' => 'verification_image', 'title' => '上传订单截图', 'description' => '上传截图。', 'input_type' => 'image', 'required' => true, 'min_files' => 1, 'max_files' => 2],
            ['id' => 'confirm', 'kind' => 'confirmation', 'title' => '确认真实', 'description' => '确认材料真实。', 'input_type' => 'none', 'required' => true],
        ];
        [$token, , $task] = $this->publishedTask('step-partial-revision', [['type' => 'points', 'points' => 10]], 'claim_and_submit', $steps);
        $user = $this->eligibleUser();
        $claim = app(TaskClaimService::class)->claim($user, $task, 'step-partial-claim');
        $oldProof = $this->cleanFile($user, 'step-partial-old-proof');
        $first = app(TaskSubmissionService::class)->submit($user, $claim, ['text' => '首次提交', 'fields' => [
            'steps' => ['answer' => 'ORDER-001'], 'step_files' => ['proof' => [$oldProof->public_id]], 'completed_steps' => ['confirm' => true],
        ]], [$oldProof->public_id], 'step-partial-first');

        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'step-partial-start'])
            ->postJson('/api/v1/admin/task-submissions/'.$first->public_id.'/start-review')->assertOk();
        // The former quick-review form submitted a note without a reason code.
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'step-partial-missing-code'])
            ->postJson('/api/v1/admin/task-submissions/'.$first->public_id.'/review', [
                'decision' => 'reject', 'reason_code' => null, 'note' => '请补交',
                'step_results' => [['step_id' => 'proof', 'decision' => 'reject', 'note' => '请补交']],
            ])->assertUnprocessable();
        $this->assertSame('reviewing', $first->fresh()->status);
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'step-partial-reject'])
            ->postJson('/api/v1/admin/task-submissions/'.$first->public_id.'/review', [
                'decision' => 'reject', 'reason_code' => 'evidence_unclear', 'note' => '订单截图不清晰，请补交。',
                'step_results' => [
                    ['step_id' => 'answer', 'decision' => 'approve'],
                    ['step_id' => 'proof', 'decision' => 'reject', 'reason_code' => 'evidence_unclear', 'note' => '截图不清晰。'],
                    ['step_id' => 'confirm', 'decision' => 'approve'],
                ],
            ])->assertOk()->assertJsonPath('data.revision_step_ids.0', 'proof')
            ->assertJsonFragment(['step_id' => 'proof', 'decision' => 'reject', 'reason_code' => 'evidence_unclear']);

        $presentedClaim = app(TaskClaimService::class)->presentClaim($claim->fresh());
        $this->assertSame('resubmit_failed_steps', $presentedClaim['workflow']['primary_action']['code']);
        $this->assertSame('补交未通过步骤', $presentedClaim['workflow']['primary_action']['label']);
        $this->assertSame(['proof'], $presentedClaim['workflow']['editable_step_ids']);
        $this->assertSame(['answer', 'confirm'], $presentedClaim['workflow']['locked_step_ids']);
        $this->assertTrue($presentedClaim['workflow']['revision_only']);
        $this->assertSame('proof', $presentedClaim['last_review']['step_results'][1]['step_id']);

        $newProof = $this->cleanFile($user, 'step-partial-new-proof');
        $second = app(TaskSubmissionService::class)->submit($user, $claim->fresh(), ['text' => '只补交失败截图', 'fields' => [
            'step_files' => ['proof' => [$newProof->public_id]],
        ]], [$newProof->public_id], 'step-partial-second');

        $this->assertSame($first->id, $second->supersedes_submission_id);
        $this->withToken($token)->getJson('/api/v1/admin/task-audit?queue=revision&keyword='.$second->public_id)
            ->assertOk()->assertJsonPath('data.counts.revision', 1)
            ->assertJsonPath('data.items.0.id', $second->public_id);
        $this->withToken($token)->getJson('/api/v1/admin/task-audit/'.$second->public_id)
            ->assertOk()->assertJsonPath('data.previous.id', $first->public_id)
            ->assertJsonPath('data.context.is_latest', true)
            ->assertJsonPath('data.context.revision_window', true)
            ->assertJsonPath('data.context.submissions_left', 1)
            ->assertJsonPath('data.current.revision_step_ids.0', 'proof');
        $this->assertSame(['proof'], $second->revision_step_ids);
        $this->assertSame('ORDER-001', $second->content_snapshot['fields']['steps']['answer']);
        $this->assertTrue($second->content_snapshot['fields']['completed_steps']['confirm']);
        $this->assertSame([$newProof->public_id], $second->content_snapshot['fields']['step_files']['proof']);
        $this->assertSame([$newProof->public_id], $second->file_public_ids);
        $service = app(TaskSubmissionService::class);
        $service->withdraw($user, $second, '更正补交截图', 'step-partial-withdraw');
        $this->assertSame('rejected', $claim->fresh()->status);
        $this->assertSame(['proof'], app(TaskClaimService::class)->presentClaim($claim->fresh())['workflow']['editable_step_ids']);
        // 兼容升级前已撤回的补交单，普通过期流程不得抢先结束申诉窗口。
        $claim->update(['status' => 'withdrawn', 'completion_deadline_at' => now()->subMinute()]);
        $this->assertSame(0, app(TaskClaimService::class)->expireDue());
        $this->assertContains('appeal', app(TaskClaimService::class)->presentClaim($claim->fresh())['workflow']['allowed_actions']);
        $claim->update(['completion_deadline_at' => now()->addHour()]);
        $finalProof = $this->cleanFile($user, 'step-partial-final-proof');
        $second = $service->submit($user, $claim->fresh(), ['text' => '补交更正截图', 'fields' => [
            'step_files' => ['proof' => [$finalProof->public_id]],
        ]], [$finalProof->public_id], 'step-partial-third');
        $this->assertSame(3, $second->submission_no);
        $this->assertSame($first->id, $second->supersedes_submission_id);
        $this->assertSame('ORDER-001', $second->content_snapshot['fields']['steps']['answer']);
        $this->assertDatabaseCount('task_step_reviews', 3);
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'step-partial-outside'])
            ->postJson('/api/v1/admin/task-submissions/'.$second->public_id.'/review', [
                'decision' => 'approve', 'step_results' => [['step_id' => 'answer', 'decision' => 'approve']],
            ])->assertUnprocessable();
        $this->assertSame('submitted', $second->fresh()->status);
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'step-partial-final'])
            ->postJson('/api/v1/admin/task-submissions/'.$second->public_id.'/review', [
                'decision' => 'approve', 'step_results' => [['step_id' => 'proof', 'decision' => 'approve']],
            ])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertDatabaseCount('task_step_reviews', 4);

        $this->withToken($token)->getJson('/api/v1/admin/task-review-reasons')
            ->assertOk()->assertJsonFragment(['code' => 'evidence_unclear', 'label' => '证明材料不清晰']);
    }

    public function test_partial_reward_repair_respects_retry_time_and_checks_amount_before_credit(): void
    {
        [$token, , $task] = $this->publishedTask('partial-repair', [
            ['type' => 'points', 'points' => 20], ['type' => 'wallet_balance', 'balance_amount' => 150],
        ]);
        $user = $this->eligibleUser();
        $claim = app(TaskClaimService::class)->claim($user, $task, 'partial-repair-claim');
        $claim->update(['status' => 'approved']);
        $service = app(TaskRewardDeliveryService::class);
        $service->prepare($claim);
        $points = $claim->rewardDeliveries()->where('asset_type', 'points')->sole();
        $claim->rewardDeliveries()->where('asset_type', 'wallet_cash')->delete();
        $points->update(['amount' => 21]);
        $this->assertSame('failed', $service->attempt($points)->status);
        $this->assertDatabaseCount('point_transactions', 0);
        $this->withToken($token)->getJson('/api/v1/admin/task-reward-monitor?queue=missing')
            ->assertOk()->assertJsonPath('data.total', 1);
        $this->assertSame(1, $service->retryDue());
        $this->assertSame(1, $points->fresh()->attempt_count);
        $this->assertSame('partially_delivered', $claim->fresh()->reward_status);
        $this->assertSame(0, $service->retryDue());
        $points->update(['amount' => 20, 'next_retry_at' => now()->subMinute()]);
        $this->assertSame(1, $service->retryDue());
        $this->assertSame('delivered', $claim->fresh()->reward_status);
        $this->assertDatabaseCount('point_transactions', 1);
        $this->assertSame(0, $service->retryDue());
    }

    public function test_approval_delivers_every_reward_and_settles_reservations_and_budgets_once(): void
    {
        [, $admin, $task] = $this->publishedTask('manual-approve', [
            ['type' => 'points', 'points' => 20], ['type' => 'wallet_balance', 'balance_amount' => 150],
        ]);
        $user = $this->eligibleUser();
        $claim = app(TaskClaimService::class)->claim($user, $task, 'manual-approve-claim');
        $submission = app(TaskSubmissionService::class)->submit($user, $claim, ['text' => '材料完整', 'fields' => []], [], 'manual-approve-submit');

        $reviewed = app(TaskSubmissionService::class)->review($admin, $submission, 'approve', null, '审核通过', 'manual-approve-review');
        app(TaskSubmissionService::class)->review($admin, $submission, 'approve', null, '重复审核', 'manual-approve-review');

        $this->assertSame('approved', $reviewed->status);
        $this->assertSame('approved', $claim->fresh()->status);
        $this->assertSame('completed', $claim->fresh()->execution_status);
        $this->assertSame('approved', $claim->fresh()->review_status);
        $this->assertSame('consumed', $claim->fresh()->slot_status);
        $this->assertSame('delivered', $claim->fresh()->reward_status);
        $this->assertDatabaseCount('task_reviews', 1);
        $this->assertDatabaseCount('task_reward_deliveries', 2);
        $this->assertSame(['delivered'], TaskRewardDelivery::query()->pluck('status')->unique()->all());
        $this->assertSame([0, 0], TaskRewardBudget::query()->where('task_id', $task->id)->orderBy('id')->pluck('reserved_amount')->all());
        $this->assertSame([20, 150], TaskRewardBudget::query()->where('task_id', $task->id)->orderBy('id')->pluck('issued_amount')->all());
        $this->assertSame(20, $user->assetAccount()->firstOrFail()->points_available);
        $this->assertSame(150, $user->assetAccount()->firstOrFail()->wallet_available_cents);

        // 重复审核只产生一笔积分和一笔钱包流水，分别核对变动及入账后余额。
        $points = DB::table('point_transactions')->where('user_id', $user->id)->where('source_code', 'task_reward')->sole();
        $this->assertSame($claim->public_id, $points->source_business_id);
        $this->assertSame([20, 20, 0], [$points->change_available, $points->available_after, $points->change_frozen]);
        $wallet = DB::table('wallet_transactions')->where('user_id', $user->id)->where('transaction_type', 'task_reward')->sole();
        $this->assertSame([150, 150, 0], [$wallet->change_available_cents, $wallet->available_after_cents, $wallet->change_frozen_cents]);
        $this->assertSame(0, DB::table('notifications')->where('user_id', $user->id)->where('scene_code', 'task_review_started')->count());
        $rewardBody = (string) DB::table('notifications')->where('user_id', $user->id)->where('scene_code', 'task_reward_delivered')->value('body');
        $this->assertStringContainsString('积分 20', $rewardBody);
        $this->assertStringContainsString('余额 ¥1.50', $rewardBody);
    }

    public function test_rejection_requires_reason_and_allows_resubmission_within_limit(): void
    {
        [, $admin, $task] = $this->publishedTask('manual-reject', [['type' => 'points', 'points' => 10]]);
        $user = $this->eligibleUser();
        $claim = app(TaskClaimService::class)->claim($user, $task, 'manual-reject-claim');
        $service = app(TaskSubmissionService::class);
        $submission = $service->submit($user, $claim, ['text' => '证据不清晰', 'fields' => []], [], 'manual-reject-submit');
        try {
            $service->review($admin, $submission, 'reject', null, null, 'manual-reject-invalid');
            $this->fail('Expected reject reason validation error.');
        } catch (ValidationException) {
            $service->review($admin, $submission, 'reject', 'evidence_unclear', '截图内容无法识别，请重新提交。', 'manual-reject-review');
        }

        $this->assertSame('rejected', $claim->fresh()->status);
        $this->assertSame('revision_required', $claim->fresh()->execution_status);
        $this->assertSame('needs_revision', $claim->fresh()->review_status);
        $resubmission = $service->submit($user, $claim->fresh(), ['text' => '已补充清晰截图说明', 'fields' => []], [], 'manual-reject-resubmit');
        $this->assertSame(2, $resubmission->submission_no);
        $this->assertSame('submitted', $claim->fresh()->status);
    }

    public function test_trusted_automatic_event_is_idempotent_and_auto_enrolls_then_approves(): void
    {
        [, , $task] = $this->publishedTask('automatic-event', [['type' => 'points', 'points' => 30]], 'auto_enroll');
        $user = $this->eligibleUser();
        $service = app(TaskVerificationService::class);

        $event = $service->consume($user, $task, 'first_task_completed', 'task-engine', 'automatic-event-001', true, ['task_count' => 1]);
        $same = $service->consume($user, $task, 'first_task_completed', 'task-engine', 'automatic-event-001', true, ['task_count' => 99]);

        $this->assertSame($event->public_id, $same->public_id);
        $this->assertDatabaseCount('task_verification_events', 1);
        $this->assertDatabaseCount('task_claims', 1);
        $claim = TaskClaim::query()->firstOrFail();
        $this->assertSame('approved', $claim->status);
        $this->assertNotNull($claim->progress_started_at);
        $this->assertSame('delivered', $claim->reward_status);
        $this->assertSame(30, $user->assetAccount()->firstOrFail()->points_available);
        $this->assertSame(0, DB::table('notifications')->where('user_id', $user->id)->where('scene_code', 'task_claimed')->count());
        $this->assertDatabaseHas('notifications', ['user_id' => $user->id, 'scene_code' => 'task_completed']);
        $this->assertDatabaseHas('notifications', ['user_id' => $user->id, 'scene_code' => 'task_reward_delivered']);
    }

    public function test_first_execution_progress_emits_one_stage_notification(): void
    {
        [, , $task] = $this->publishedTask('execution-progress', [['type' => 'points', 'points' => 10]]);
        $user = $this->eligibleUser();
        $claim = app(TaskClaimService::class)->claim($user, $task, 'execution-progress-claim');

        $claim->update(['execution_status' => 'in_progress', 'progress_current' => 1, 'progress_target' => 3, 'progress_started_at' => now()]);
        $claim->update(['progress_current' => 2, 'last_progress_at' => now()]);

        $this->assertSame(1, DB::table('notifications')->where('user_id', $user->id)->where('scene_code', 'task_progress_started')->count());
        $this->assertStringContainsString('1 / 3', (string) DB::table('notifications')->where('user_id', $user->id)->where('scene_code', 'task_progress_started')->value('body'));
    }

    public function test_failed_coupon_component_does_not_revoke_approval_and_can_be_retried(): void
    {
        [$token, $admin] = $this->admin('coupon-retry');
        $template = CouponTemplate::query()->create([
            'name' => '任务券', 'cash_discount_cents' => 500, 'points_discount' => 0, 'minimum_cash_cents' => 1000,
            'minimum_points' => 0, 'valid_days' => 30, 'total_quantity' => 10, 'status' => 'active', 'created_by_admin_id' => $admin->id,
            'idempotency_key_hash' => hash('sha256', 'coupon-retry-template'),
        ]);
        $pool = $this->pool($token, 'coupon-retry-pool', 'coupon', 10, $template->public_id);
        $pointsPool = $this->pool($token, 'mixed-retry-points', 'points', 100);
        $task = $this->createAndPublish($token, 'coupon-retry', [['type' => 'points', 'points' => 10], ['type' => 'coupon', 'coupon_template_id' => $template->public_id, 'quantity' => 2]], [$pointsPool['id'], $pool['id']], 'claim_and_submit');
        $this->assertSame(10, TaskRewardBudget::query()->where('task_id', $task->id)->where('locked_amount', 10)->sole()->locked_amount);
        $user = $this->eligibleUser();
        $claim = app(TaskClaimService::class)->claim($user, $task, 'coupon-retry-claim');
        $submission = app(TaskSubmissionService::class)->submit($user, $claim, ['text' => '领取优惠券', 'fields' => []], [], 'coupon-retry-submit');

        $template->update(['status' => 'inactive']);
        app(TaskSubmissionService::class)->review($admin, $submission, 'approve', null, '审核通过', 'coupon-retry-review');
        $this->assertSame('approved', $claim->fresh()->status);
        $this->assertSame('partially_delivered', $claim->fresh()->reward_status);
        $this->assertDatabaseHas('task_reward_deliveries', ['status' => 'failed']);

        $delivery = TaskRewardDelivery::query()->where('asset_type', 'coupon')->sole();
        $this->withToken($token)->getJson('/api/v1/admin/task-reward-deliveries?status=failed')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $delivery->public_id)
            ->assertJsonPath('data.items.0.status', 'failed')
            ->assertJsonPath('data.items.0.attempt_count', 1)
            ->assertJsonPath('data.pagination.total', 1);

        $this->assertSame(10, $user->assetAccount()->sole()->points_available);
        $template->update(['status' => 'active']);
        $case = TaskRiskCase::query()->create([
            'task_id' => $task->id, 'task_claim_id' => $claim->id, 'source' => 'submission_rule',
            'risk_level' => 'high', 'reward_frozen' => true, 'response_due_at' => now()->addHour(),
        ]);
        $this->withToken($token)->getJson('/api/v1/admin/task-reward-monitor?queue=failed')
            ->assertOk()->assertJsonPath('data.items.0.can_retry', false)
            ->assertJsonPath('data.items.0.retry_blocked_reason', '奖励已冻结');
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'coupon-retry-frozen-admin'])
            ->postJson('/api/v1/admin/task-reward-deliveries/'.$delivery->public_id.'/retry', ['reason' => '核验冻结中的人工补发。'])
            ->assertUnprocessable();
        $delivery->update(['next_retry_at' => now()->subMinute()]);
        $service = app(TaskRewardDeliveryService::class);
        $this->assertSame(0, $service->retryDue());
        $service->attempt($delivery);
        $this->assertSame(1, $delivery->fresh()->attempt_count);
        $this->assertDatabaseCount('user_coupons', 0);
        $case->update(['status' => 'resolved', 'reward_frozen' => false]);
        $this->withToken($token)->getJson('/api/v1/admin/task-reward-monitor?queue=failed')
            ->assertOk()->assertJsonPath('data.items.0.can_retry', true);
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'coupon-stale'])
            ->postJson('/api/v1/admin/task-reward-deliveries/'.$delivery->public_id.'/retry', ['reason' => '旧页面', 'expected_attempts' => 0])
            ->assertUnprocessable();
        $this->assertDatabaseCount('task_reward_delivery_attempts', 0);
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'coupon-retry-manual-admin'])
            ->postJson('/api/v1/admin/task-reward-deliveries/'.$delivery->public_id.'/retry', ['reason' => '优惠券模板已重新启用，执行人工补发。', 'expected_attempts' => 1])
            ->assertStatus(202)
            ->assertJsonPath('data.status', 'delivered');
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'coupon-retry-manual-admin'])
            ->postJson('/api/v1/admin/task-reward-deliveries/'.$delivery->public_id.'/retry', ['reason' => '重放请求', 'expected_attempts' => 1])
            ->assertStatus(202)->assertJsonPath('data.status', 'delivered');
        $this->assertDatabaseCount('task_reward_delivery_attempts', 1);
        $this->assertSame('delivered', $claim->fresh()->reward_status);
        $this->assertSame(10, $user->assetAccount()->sole()->points_available);
        $this->assertDatabaseCount('point_transactions', 1);
        $this->assertDatabaseCount('user_coupons', 2);
        $this->assertDatabaseHas('task_reward_deliveries', ['status' => 'delivered', 'amount' => 2]);
        $this->assertDatabaseHas('task_reward_budgets', ['task_id' => $task->id, 'issued_amount' => 2, 'locked_amount' => 10]);
    }

    public function test_task_reviewer_reviews_tasks_and_talent_applications_with_a_separate_talent_queue(): void
    {
        [$reviewerToken, $reviewer] = $this->admin('talent-audit-reviewer', 'task_reviewer');
        $this->assertContains('task.review', $reviewer->permissionCodes());
        $this->assertContains('talent.view', $reviewer->permissionCodes());
        $this->assertContains('talent.review', $reviewer->permissionCodes());

        // 任务审核员可以进入达人入驻审核页
        $this->withToken($reviewerToken)->getJson('/api/v1/admin/talent/applications')->assertOk();

        [, , $normalTask] = $this->publishedTask('talent-audit-normal', [['type' => 'points', 'points' => 10]]);
        [, , $talentTask] = $this->publishedTask('talent-audit-talent', [['type' => 'points', 'points' => 10]], 'claim_and_submit', [], true);
        // 达人专属任务领取受 module_talent 门禁约束。
        FeatureFlag::query()->where('code', 'module_talent')->update(['mode' => 'enabled', 'rollout_percentage' => 100]);
        $talent = $this->eligibleUser();
        $talent->forceFill(['is_talent' => true])->save();
        $service = app(TaskClaimService::class);

        $normalClaim = $service->claim($talent, $normalTask, 'talent-audit-normal-claim');
        app(TaskSubmissionService::class)->submit($talent, $normalClaim, ['text' => '普通任务提交', 'fields' => []], [], 'talent-audit-normal-submit');
        $talentClaim = $service->claim($talent, $talentTask, 'talent-audit-talent-claim');
        app(TaskSubmissionService::class)->submit($talent, $talentClaim, ['text' => '达人任务提交', 'fields' => []], [], 'talent-audit-talent-submit');

        // 达人任务审核队列只返回 talent_only=true 的任务提交
        $this->withToken($reviewerToken)->getJson('/api/v1/admin/task-submissions?status=submitted&talent_only=1')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.talent_only', true)
            ->assertJsonPath('data.items.0.task_title', '第14批任务-talent-audit-talent');

        $normalUrl = '/api/v1/admin/task-submissions?status=submitted&talent_only=0';
        $this->withToken($reviewerToken)->getJson($normalUrl)->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.talent_only', false);
        $snapshot = $normalClaim->task_snapshot;
        unset($snapshot['talent_only']);
        $normalClaim->forceFill(['task_snapshot' => $snapshot])->save();
        $this->withToken($reviewerToken)->getJson($normalUrl)->assertOk()->assertJsonCount(1, 'data.items');

        // 管理总览不指定类型，保留全部提交
        $this->withToken($reviewerToken)->getJson('/api/v1/admin/task-submissions?status=submitted')
            ->assertOk()
            ->assertJsonCount(2, 'data.items');
    }

    public function test_approved_submission_credits_talent_growth_once_and_never_downgrades_level(): void
    {
        $this->seed(TalentDictionarySeeder::class);
        FeatureFlag::query()->where('code', 'module_talent')->update(['mode' => 'enabled', 'rollout_percentage' => 100]);
        [, $admin, $task] = $this->publishedTask('talent-growth-credit', [['type' => 'points', 'points' => 10]], 'claim_and_submit', [], true, 'fun');
        $user = $this->eligibleUser();
        $user->forceFill(['is_talent' => true])->save();
        $profile = TalentProfile::query()->create([
            'user_id' => $user->id, 'source' => 'application', 'display_name' => '成长测试达人',
            'gender' => 'unknown', 'primary_platform_code' => 'douyin', 'status' => TalentProfile::STATUS_ACTIVE,
            'level_code' => 'L2', 'growth_score' => 0,
        ]);
        $claim = app(TaskClaimService::class)->claim($user, $task, 'talent-growth-credit-claim');
        $submission = app(TaskSubmissionService::class)->submit($user, $claim, [
            'text' => '作品已发布', 'fields' => [], 'play_count' => 62000, 'view_count' => 81000,
        ], [], 'talent-growth-credit-submit');

        // 审核时可修正播放量：10 万播放计 150 分，8.1 万浏览计 64 分，接单 1 次计 30 分。
        app(TaskSubmissionService::class)->review($admin, $submission, 'approve', null, '审核通过', 'talent-growth-credit-review', [], 100000, 81000);

        $profile->refresh();
        $this->assertSame(244, $profile->growth_score);
        $this->assertSame(1, $profile->accepted_task_count);
        $this->assertSame(100000, $profile->total_play_count);
        $this->assertSame(81000, $profile->total_view_count);
        // 原等级 L2 高于积分对应等级，只升不降。
        $this->assertSame('L2', $profile->level_code);
        $this->assertDatabaseCount('talent_growth_logs', 1);
        $this->assertDatabaseHas('talent_growth_logs', [
            'talent_profile_id' => $profile->id, 'source_type' => 'task_claim', 'source_id' => $claim->id, 'score_delta' => 244,
        ]);

        // 重复入账被幂等拦截。
        app(TalentLevelService::class)->creditForClaim($claim->fresh(), $submission->fresh());
        $this->assertDatabaseCount('talent_growth_logs', 1);

        // 每日结算按已通过任务校准，结果保持一致。
        app(TalentLevelService::class)->reconcile($profile);
        $this->assertSame(244, $profile->fresh()->growth_score);
        $this->assertSame('L2', $profile->fresh()->level_code);
    }

    public function test_reconcile_recovers_missed_growth_credit_after_approval(): void
    {
        $this->seed(TalentDictionarySeeder::class);
        FeatureFlag::query()->where('code', 'module_talent')->update(['mode' => 'enabled', 'rollout_percentage' => 100]);
        [, $admin, $task] = $this->publishedTask('talent-growth-reconcile', [['type' => 'points', 'points' => 10]], 'claim_and_submit', [], true, 'fun');
        $user = $this->eligibleUser();
        $user->forceFill(['is_talent' => true])->save();
        $profile = TalentProfile::query()->create([
            'user_id' => $user->id, 'source' => 'application', 'display_name' => '对账测试达人',
            'gender' => 'unknown', 'primary_platform_code' => 'douyin', 'status' => TalentProfile::STATUS_ACTIVE,
            'level_code' => 'L1', 'growth_score' => 0,
        ]);
        $claim = app(TaskClaimService::class)->claim($user, $task, 'talent-growth-reconcile-claim');
        $submission = app(TaskSubmissionService::class)->submit($user, $claim, [
            'text' => '作品已发布', 'fields' => [], 'play_count' => 10000, 'view_count' => 10000,
        ], [], 'talent-growth-reconcile-submit');
        app(TaskSubmissionService::class)->review($admin, $submission, 'approve', null, '审核通过', 'talent-growth-reconcile-review', [], 10000, 10000);

        // 接单 30 + 播放(1 万) 15 + 浏览(1 万) 8 = 53。
        $profile->refresh();
        $this->assertSame(53, $profile->growth_score);
        $this->assertDatabaseCount('talent_growth_logs', 1);

        // 模拟瞬时故障：审核已提交但成长积分入账丢失（日志与累计数据未写入）。
        DB::table('talent_growth_logs')->where('source_type', 'task_claim')->where('source_id', $claim->id)->delete();
        $profile->forceFill(['growth_score' => 0, 'accepted_task_count' => 0, 'total_play_count' => 0, 'total_view_count' => 0])->save();

        $credited = app(TalentLevelService::class)->reconcileDue(100);
        $this->assertSame(1, $credited);
        $this->assertDatabaseCount('talent_growth_logs', 1);
        $profile->refresh();
        $this->assertSame(53, $profile->growth_score);
        $this->assertSame(1, $profile->accepted_task_count);

        // 再次对账幂等，不重复入账。
        $this->assertSame(0, app(TalentLevelService::class)->reconcileDue(100));
        $this->assertDatabaseCount('talent_growth_logs', 1);
    }

    public function test_talent_categories_are_configurable_and_gate_the_task_hall_filter(): void
    {
        $this->seed(TalentDictionarySeeder::class);
        FeatureFlag::query()->where('code', 'module_talent')->update(['mode' => 'enabled', 'rollout_percentage' => 100]);
        [$token] = $this->admin('talent-category-admin');
        $this->publishedTask('talent-category-filter', [['type' => 'points', 'points' => 10]], 'claim_and_submit', [], true, 'fun');

        // 大厅与达人任务已分流：达人专属任务只走达人中心，不再混入大厅列表。
        $this->flushHeaders();
        $this->getJson('/api/v1/tasks?talent_category=fun')->assertOk()->assertJsonCount(0, 'data.items');

        $talent = $this->eligibleUser();
        $talent->forceFill(['is_talent' => true])->save();
        TalentProfile::query()->create([
            'user_id' => $talent->id, 'source' => 'application', 'display_name' => '类目测试达人',
            'gender' => 'unknown', 'primary_platform_code' => 'douyin', 'status' => TalentProfile::STATUS_ACTIVE,
            'level_code' => 'L1', 'growth_score' => 0,
        ]);
        $exclusive = app(TaskClaimService::class)->talentExclusiveTasks($talent->fresh());
        $this->assertCount(1, $exclusive);
        $this->assertSame('fun', $exclusive[0]['talent_category_code']);
        $this->assertSame('趣味类', $exclusive[0]['talent_category_name']);

        $this->getJson('/api/v1/tasks?talent_category=talk')->assertOk()->assertJsonCount(0, 'data.items');

        // 后台可新增类目，并在字典接口即时生效。
        $created = $this->withToken($token)->withHeaders(['Idempotency-Key' => 'talent-category-create'])
            ->postJson('/api/v1/admin/talent/task-categories', [
                'code' => 'vlog', 'name' => 'Vlog 类', 'color' => 'blue', 'description' => '日常 Vlog 记录', 'sort' => 8, 'enabled' => true,
            ])->assertCreated()->assertJsonPath('data.category.code', 'vlog');
        $meta = $this->withToken($token)->getJson('/api/v1/admin/talent/meta')->assertOk()->json('data');
        $this->assertContains('vlog', array_column($meta['task_categories'], 'code'));

        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'talent-category-disable'])
            ->putJson('/api/v1/admin/talent/task-categories/'.$created->json('data.category.id'), [
                'code' => 'vlog', 'name' => 'Vlog 类', 'color' => 'blue', 'description' => '日常 Vlog 记录', 'sort' => 8, 'enabled' => false,
            ])->assertOk()->assertJsonPath('data.category.enabled', false);
        $meta = $this->withToken($token)->getJson('/api/v1/admin/talent/meta')->assertOk()->json('data');
        $this->assertNotContains('vlog', array_column($meta['task_categories'], 'code'));

        // 等级规则接口返回初始化好的五级体系。
        $this->withToken($token)->getJson('/api/v1/admin/talent/levels')->assertOk()
            ->assertJsonCount(5, 'data.items')
            ->assertJsonPath('data.items.0.code', 'L1')
            ->assertJsonPath('data.items.4.min_growth_score', 5000);
    }

    public function test_non_talent_submission_ignores_play_and_view_measurements(): void
    {
        $this->seed(TalentDictionarySeeder::class);
        [, $admin, $task] = $this->publishedTask('non-talent-measurements', [['type' => 'points', 'points' => 10]]);
        $user = $this->eligibleUser();
        $profile = TalentProfile::query()->create([
            'user_id' => $user->id, 'source' => 'application', 'display_name' => '普通任务达人',
            'gender' => 'unknown', 'primary_platform_code' => 'douyin', 'status' => TalentProfile::STATUS_ACTIVE,
        ]);
        $claim = app(TaskClaimService::class)->claim($user, $task, 'non-talent-measurements-claim');
        $submission = app(TaskSubmissionService::class)->submit($user, $claim, [
            'text' => '普通任务提交', 'fields' => [], 'play_count' => 99999999, 'view_count' => 99999999,
        ], [], 'non-talent-measurements-submit');

        $this->assertSame(0, (int) $submission->play_count);
        $this->assertSame(0, (int) $submission->view_count);
        app(TaskSubmissionService::class)->review($admin, $submission, 'approve', null, '审核通过', 'non-talent-measurements-review', [], 88888888, 88888888);

        $profile->refresh();
        $this->assertSame(30, $profile->growth_score);
        $this->assertSame(0, $profile->total_play_count);
        $this->assertSame(0, $profile->total_view_count);
    }

    public function test_disabling_a_level_does_not_downgrade_existing_talents(): void
    {
        $this->seed(TalentDictionarySeeder::class);
        $user = $this->eligibleUser();
        $profile = TalentProfile::query()->create([
            'user_id' => $user->id, 'source' => 'application', 'display_name' => '停用等级达人',
            'gender' => 'unknown', 'primary_platform_code' => 'douyin', 'status' => TalentProfile::STATUS_ACTIVE,
            'level_code' => 'L4', 'growth_score' => 3500,
        ]);
        TalentLevel::query()->where('code', 'L4')->update(['enabled' => false]);

        $service = app(TalentLevelService::class);
        $service->reconcile($profile);
        $this->assertSame('L4', $profile->fresh()->level_code);

        $presented = $service->presentForProfile($profile->fresh());
        $this->assertSame('L4', $presented['code']);
        $this->assertSame('内容达人', $presented['name']);
        $this->assertContains('L4', array_column($presented['levels'], 'code'));
    }

    /** @return array{string,AdminUser,Task} */
    private function publishedTask(string $key, array $rewards, string $mode = 'claim_and_submit', array $steps = [], bool $talentOnly = false, ?string $talentCategory = null): array
    {
        [$token, $admin] = $this->admin($key);
        $poolIds = [];
        foreach ($rewards as $index => $reward) {
            $type = $reward['type'] === 'wallet_balance' ? 'wallet_cash' : $reward['type'];
            $poolIds[] = $this->pool($token, $key.'-pool-'.$index, $type, 10000)['id'];
        }

        return [$token, $admin, $this->createAndPublish($token, $key, $rewards, $poolIds, $mode, $steps, $talentOnly, $talentCategory)];
    }

    private function createAndPublish(string $token, string $key, array $rewards, array $poolIds, string $mode, array $steps = [], bool $talentOnly = false, ?string $talentCategory = null): Task
    {
        $bindings = array_map(fn (string $poolId, int $index): array => ['reward_sequence' => $index + 1, 'budget_pool_id' => $poolId], $poolIds, array_keys($poolIds));
        $created = $this->withToken($token)->withHeaders(['Idempotency-Key' => $key.'-task-create'])->postJson('/api/v1/admin/tasks', [
            'visibility' => 'public', 'category' => 'campaign', 'task_type' => 'one_time', 'participation_mode' => $mode,
            'verification_mode' => $mode === 'claim_and_submit' ? 'manual' : 'automatic', 'title' => '第14批任务-'.$key,
            'description' => '验证提交、审核、核验和奖励发放闭环。', 'tags' => ['第14批'], 'talent_only' => $talentOnly, 'talent_category_code' => $talentCategory, 'rewards' => $rewards,
            'reward_budgets' => $bindings, 'reward_quota_total' => 5, 'completion_window_hours' => 24, 'submission_limit' => 3,
            'review_deadline_hours' => 48, 'appeal_deadline_days' => 7, 'appeal_limit' => 1,
            'steps' => $steps,
            'claim_starts_at' => now()->subMinute()->toIso8601String(), 'claim_ends_at' => now()->addDays(5)->toIso8601String(),
            'submit_ends_at' => now()->addDays(7)->toIso8601String(), 'rules' => [],
        ])->assertCreated();
        $this->withToken($token)->withHeaders(['Idempotency-Key' => $key.'-task-publish'])->postJson('/api/v1/admin/tasks/'.$created->json('data.id').'/status', [
            'action' => 'publish', 'reason' => '发布第14批专项测试任务。',
        ])->assertOk()->assertJsonPath('data.status', 'published');

        return Task::query()->where('public_id', $created->json('data.id'))->firstOrFail();
    }

    /** @return array<string,mixed> */
    private function pool(string $token, string $key, string $type, int $amount, ?string $couponTemplateId = null): array
    {
        $body = ['name' => $key, 'asset_type' => $type, 'total_amount' => $amount, 'reason' => '初始化专项测试预算池。'];
        if ($couponTemplateId !== null) {
            $body['coupon_template_id'] = $couponTemplateId;
        }

        return $this->withToken($token)->withHeaders(['Idempotency-Key' => $key.'-budget-key'])->postJson('/api/v1/admin/reward-budget-pools', $body)->assertCreated()->json('data');
    }

    /** @return array{string,AdminUser} */
    private function admin(string $account, string $role = 'super_admin'): array
    {
        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingDefinitionSeeder::class);
        $admin = AdminUser::query()->create(['account' => $account, 'display_name' => $account, 'password' => 'AdminPassword12345!']);
        $admin->roles()->attach(Role::query()->where('code', $role)->value('id'));
        $token = $this->postJson('/api/v1/admin/auth/login', ['account' => $account, 'password' => 'AdminPassword12345!'])->assertOk()->json('data.access_token');

        return [$token, $admin];
    }

    private function eligibleUser(): User
    {
        return User::factory()->create(['status' => 'active', 'phone_verified_at' => now()]);
    }

    private function cleanFile(User $user, string $key): UploadedFile
    {
        return UploadedFile::query()->create([
            'owner_user_id' => $user->id, 'purpose' => 'task_submission', 'original_name' => 'evidence.png', 'extension' => 'png',
            'declared_mime' => 'image/png', 'detected_mime' => 'image/png', 'declared_size' => 100, 'actual_size' => 100,
            'sha256' => hash('sha256', $key), 'disk' => 'local', 'quarantine_path' => 'tests/'.$key.'.png', 'status' => 'clean',
            'idempotency_key_hash' => hash('sha256', $key), 'ticket_expires_at' => now()->addHour(), 'scanned_at' => now(),
        ]);
    }
}
