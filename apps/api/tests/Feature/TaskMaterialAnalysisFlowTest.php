<?php

namespace Tests\Feature;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Task\Models\TaskMaterialAnalysisJob;
use App\Modules\Task\Models\TaskMaterialBatch;
use App\Modules\Task\Models\TaskMaterialSet;
use App\Modules\Task\Services\TaskMaterialAnalysisService;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use ZipArchive;

class TaskMaterialAnalysisFlowTest extends TestCase
{
    use RefreshDatabase;

    private bool $seeded = false;

    public function test_upload_images_are_classified_then_paired_into_material_sets(): void
    {
        $token = $this->adminToken('material-analysis-admin');
        $voice = ['门头', '门头', '门头', '菜单', '菜单', '菜单'];
        $this->fakeVision($voice);

        $response = $this->withToken($token)->post('/api/v1/admin/task-material-analysis', [
            'mode' => 'upload',
            'name' => '门店素材分析',
            'files' => $this->fakeImages(6),
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.job.total_images', 6)
            ->assertJsonPath('data.job.analyzed_images', 0);
        $jobId = $response->json('data.job.id');

        // 前端分批调用，直到待分类为空。
        $service = app(TaskMaterialAnalysisService::class);
        $job = TaskMaterialAnalysisJob::query()->where('public_id', $jobId)->firstOrFail();
        $service->classifyNext($job, $this->admin());
        $presented = $service->present($service->classifyNext($job->fresh(), $this->admin()));

        $this->assertSame(6, $presented['analyzed_images']);
        $this->assertSame('analyzed', $presented['status']);
        $this->assertSame(3, $presented['required_sets']);
        $this->assertSame(['门头' => 3, '菜单' => 3], collect($presented['suggested_slots'])->pluck('count', 'label')->all());

        $apply = $this->withToken($token)->postJson("/api/v1/admin/task-material-analysis/{$jobId}/apply", [
            'name' => '门店素材包',
            'release_policy' => 'usage_based',
            'slots' => [['label' => '门头'], ['label' => '菜单']],
        ])->assertCreated()
            ->assertJsonPath('data.batch.set_count', 3)
            ->assertJsonPath('data.batch.valid_set_count', 3);

        $batchId = $apply->json('data.batch.id');
        $batch = TaskMaterialBatch::query()->where('public_id', $batchId)->firstOrFail();
        $this->assertSame(['门头', '菜单'], collect($batch->slot_definitions)->pluck('label')->all());
        $this->assertSame(3, TaskMaterialSet::query()->count());
        $this->assertSame('applied', TaskMaterialAnalysisJob::query()->where('public_id', $jobId)->value('status'));
    }

    public function test_zip_import_skips_non_images_and_reports_duplicates(): void
    {
        $token = $this->adminToken('material-analysis-zip');
        $zipPath = $this->makeZip([
            '门店/门头1.png' => $this->png(48, 48, 10),
            '门店/门头2.png' => $this->png(52, 52, 24),
            '门店/说明.txt' => '文字说明文件',
            '门店/重复.png' => $this->png(48, 48, 10),
        ]);

        $response = $this->withToken($token)->post('/api/v1/admin/task-material-analysis', [
            'mode' => 'zip',
            'name' => '压缩包素材',
            'file' => new UploadedFile($zipPath, 'materials.zip', 'application/zip', null, true),
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.job.total_images', 2)
            ->assertJsonPath('data.duplicates', 1);
    }

    public function test_netdisk_link_failure_falls_back_with_actionable_message(): void
    {
        $token = $this->adminToken('material-analysis-fail');
        Http::fake(['api.alipan.com/*' => Http::response(['message' => 'share link expired'], 403)]);

        $this->withToken($token)->post('/api/v1/admin/task-material-analysis', [
            'mode' => 'netdisk',
            'name' => '网盘素材',
            'source_url' => 'https://www.alipan.com/s/abcdef123456',
            'extract_code' => 'abcd',
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_FAILED');

        $job = TaskMaterialAnalysisJob::query()->latest('id')->firstOrFail();
        $this->assertSame('failed', $job->status);
        $this->assertStringContainsString('压缩包', (string) $job->error_message);
    }

    public function test_netdisk_link_downloads_folder_images(): void
    {
        $token = $this->adminToken('material-analysis-netdisk');
        Http::fake([
            'api.alipan.com/v2/share_link/get_share_token' => Http::response(['share_token' => 'share-token']),
            'api.alipan.com/adrive/v3/file/list' => Http::sequence()
                ->push(['items' => [
                    ['file_id' => 'folder-1', 'name' => '门店照片', 'type' => 'folder'],
                    ['file_id' => 'file-1', 'name' => '门头.jpg', 'type' => 'file', 'size' => 2048],
                ]])
                ->push(['items' => [
                    ['file_id' => 'file-2', 'name' => '菜单.png', 'type' => 'file', 'size' => 2048],
                ]]),
            'api.alipan.com/v2/file/get_share_link_download_url' => Http::response(['url' => 'https://cdn.aliyundrive.com/mock.jpg']),
            'cdn.aliyundrive.com/*' => Http::sequence()
                ->push($this->png(60, 60, 8), 200, ['Content-Type' => 'image/png'])
                ->push($this->png(64, 64, 21), 200, ['Content-Type' => 'image/png']),
        ]);

        $this->withToken($token)->post('/api/v1/admin/task-material-analysis', [
            'mode' => 'netdisk',
            'name' => '阿里云盘素材',
            'source_url' => 'https://www.alipan.com/s/abcdef123456',
            'extract_code' => 'abcd',
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.job.total_images', 2)
            ->assertJsonPath('data.job.source_type', 'netdisk');

        // 回归保护：share_token 必须走 x-share-token 请求头，否则真实接口返回 401。
        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/adrive/v3/file/list')
            && $request->hasHeader('x-share-token', 'share-token'));
    }

    public function test_slot_count_mismatch_reports_surplus_and_pairs_minimum_sets(): void
    {
        $token = $this->adminToken('material-analysis-mismatch');
        // 3 张门头、2 张菜单：只能配出 2 组，门头多出 1 张。
        $this->fakeVision(['门头', '门头', '门头', '菜单', '菜单']);

        $response = $this->withToken($token)->post('/api/v1/admin/task-material-analysis', [
            'mode' => 'upload',
            'name' => '数量不齐素材',
            'files' => $this->fakeImages(5),
        ], ['Accept' => 'application/json'])->assertCreated();
        $jobId = $response->json('data.job.id');

        $service = app(TaskMaterialAnalysisService::class);
        $job = TaskMaterialAnalysisJob::query()->where('public_id', $jobId)->firstOrFail();
        $service->classifyNext($job, $this->admin());
        $presented = $service->present($job->fresh());

        $this->assertSame(2, $presented['required_sets']);
        $surplus = collect($presented['suggested_slots'])->firstWhere('label', '门头')['surplus'];
        $this->assertSame(1, $surplus);

        $this->withToken($token)->postJson("/api/v1/admin/task-material-analysis/{$jobId}/apply", [
            'name' => '数量不齐素材包',
            'slots' => [['label' => '门头'], ['label' => '菜单']],
        ])->assertCreated()->assertJsonPath('data.batch.set_count', 2);
    }

    /** @param array<int,string> $labels 按分类顺序返回的标签 */
    private function fakeVision(array $labels): void
    {
        config([
            'services.ai.providers.primary' => ['base_url' => 'https://ai.test', 'api_key' => 'test-key', 'model' => 'vision-model'],
            // 显式清空视觉专用 env，避免本机 .env 里的 AI_VISION_* 影响测试走向。
            'services.ai.vision' => ['base_url' => '', 'api_key' => '', 'model' => ''],
            'services.ai.scenes.material_classify.enabled' => true,
            'services.ai.scenes.material_classify.daily_calls' => 0,
        ]);
        $sequence = Http::sequence();
        foreach ($labels as $label) {
            $sequence->push(['choices' => [['message' => ['content' => json_encode(['label' => $label, 'confidence' => 0.9, 'reason' => '测试分类'], JSON_UNESCAPED_UNICODE)]]], 'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5]]);
        }
        Http::fake(['https://ai.test/*' => $sequence]);
    }

    /** @return array<int,UploadedFile> */
    private function fakeImages(int $count): array
    {
        $files = [];
        for ($index = 1; $index <= $count; $index++) {
            $files[] = UploadedFile::fake()->image("material-{$index}.png", 40 + $index, 40 + $index);
        }

        return $files;
    }

    /** @param array<string,string> $entries 相对路径 => 文件内容 */
    private function makeZip(array $entries): string
    {
        $path = tempnam(sys_get_temp_dir(), 'material-zip-').'.zip';
        $archive = new ZipArchive;
        $archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($entries as $name => $content) {
            $archive->addFromString($name, $content);
        }
        $archive->close();

        return $path;
    }

    private function png(int $width, int $height, int $seed): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, $seed * 3 % 256, $seed * 5 % 256, $seed * 7 % 256));
        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }

    private function admin(): AdminUser
    {
        return AdminUser::query()->where('account', 'material-analysis-admin')->first()
            ?? AdminUser::query()->firstOrFail();
    }

    private function adminToken(string $account): string
    {
        if (! $this->seeded) {
            $this->seed(RbacSeeder::class);
            $this->seed(SystemSettingDefinitionSeeder::class);
            $this->seeded = true;
        }
        $admin = AdminUser::query()->where('account', $account)->first();
        if ($admin === null) {
            $admin = AdminUser::query()->create(['account' => $account, 'display_name' => $account, 'password' => 'AdminPassword12345!']);
            $admin->roles()->attach(Role::query()->where('code', 'super_admin')->value('id'));
        }

        return $this->postJson('/api/v1/admin/auth/login', ['account' => $account, 'password' => 'AdminPassword12345!'])->assertOk()->json('data.access_token');
    }
}
