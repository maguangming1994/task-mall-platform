<?php

namespace Tests\Feature;

use App\Modules\AiLab\Exceptions\AiLabException;
use App\Modules\AiLab\Services\AiLabReplicaSourceService;
use App\Modules\AiLab\Support\AiLabErrorCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AiLabReplicaSourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_douyin_link_is_parsed_as_metadata_only(): void
    {
        config([
            'services.ai_lab.replica.platforms.douyin.api_base' => '',
            'services.ai_lab.replica.platforms.douyin.access_token' => '',
        ]);

        $source = app(AiLabReplicaSourceService::class)->resolveLink(
            'user',
            9001,
            9001,
            null,
            'https://www.douyin.com/video/7312345678901234567',
        );

        $this->assertSame('douyin', $source->platform);
        $this->assertSame('7312345678901234567', $source->platform_video_id);
        $this->assertSame('requires_upload', $source->media_status);
        $this->assertFalse($source->readyForAnalysis());
    }

    public function test_kuaishou_short_video_link_is_supported(): void
    {
        $source = app(AiLabReplicaSourceService::class)->resolveLink(
            'user',
            9002,
            9002,
            null,
            'https://www.kuaishou.com/short-video/3xabcdefg',
        );

        $this->assertSame('kuaishou', $source->platform);
        $this->assertSame('3xabcdefg', $source->platform_video_id);
    }

    public function test_unsupported_platform_is_rejected(): void
    {
        try {
            app(AiLabReplicaSourceService::class)->resolveLink('user', 9003, 9003, null, 'https://example.com/video/1');
            $this->fail('不支持的平台应被拒绝。');
        } catch (AiLabException $exception) {
            $this->assertSame(AiLabErrorCode::LINK_INVALID, $exception->errorCode);
        }
    }

    public function test_uploaded_reference_video_is_ready_for_analysis(): void
    {
        Storage::fake('local');
        config(['services.ai_lab.asset_disk' => 'local']);

        $path = tempnam(sys_get_temp_dir(), 'ai-lab-ref-');
        file_put_contents($path, "\x00\x00\x00\x20ftypisom\x00\x00\x02\x00isomiso2avc1mp41");
        $file = new UploadedFile($path, 'reference.mp4', 'video/mp4', null, true);

        try {
            $source = app(AiLabReplicaSourceService::class)->storeUpload('user', 9004, 9004, null, $file);

            $this->assertSame('upload', $source->platform);
            $this->assertSame('ready', $source->media_status);
            $this->assertTrue($source->readyForAnalysis());
            $this->assertNotNull($source->rights_confirmed_at);
            Storage::disk('local')->assertExists($source->storage_path);
        } finally {
            @unlink($path);
        }
    }
}
