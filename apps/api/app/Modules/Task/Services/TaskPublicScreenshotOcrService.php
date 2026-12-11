<?php

namespace App\Modules\Task\Services;

use App\Modules\Task\Exceptions\PublicDataProviderException;
use App\Modules\Task\Support\PublicDataMetric;
use App\Modules\Upload\Models\UploadedFile;
use App\Modules\Upload\Services\ControlledUploadDiskResolver;
use Illuminate\Support\Facades\Http;

class TaskPublicScreenshotOcrService
{
    public function __construct(private readonly ControlledUploadDiskResolver $disks) {}

    public function enabled(): bool
    {
        $config = (array) config('services.task_public_data.ocr', []);

        return (bool) ($config['enabled'] ?? false)
            && trim((string) ($config['base_url'] ?? '')) !== ''
            && trim((string) ($config['api_key'] ?? '')) !== ''
            && trim((string) ($config['model'] ?? '')) !== '';
    }

    /** @return array{text:string,metrics:array<string,int>,raw_metrics:array<string,mixed>} */
    public function recognize(UploadedFile $file): array
    {
        if (! str_starts_with((string) $file->detected_mime, 'image/')) {
            throw new PublicDataProviderException('公开数据截图不是可识别的图片。');
        }
        $bytes = $this->disks->disk($file->disk)->get($file->quarantine_path);
        if (! is_string($bytes) || $bytes === '') {
            throw new PublicDataProviderException('无法读取公开数据截图原图。');
        }
        $config = (array) config('services.task_public_data.ocr', []);
        $response = Http::withToken((string) $config['api_key'])
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout((int) ($config['timeout_seconds'] ?? 45))
            ->post(rtrim((string) $config['base_url'], '/').'/chat/completions', [
                'model' => (string) $config['model'],
                'temperature' => 0,
                'max_tokens' => 3000,
                'messages' => [[
                    'role' => 'user',
                    'content' => [
                        ['type' => 'text', 'text' => $this->prompt()],
                        ['type' => 'image_url', 'image_url' => ['url' => 'data:'.($file->detected_mime ?: 'image/png').';base64,'.base64_encode($bytes)]],
                    ],
                ]],
            ]);
        if (! $response->successful()) {
            throw new PublicDataProviderException('OCR 服务返回 HTTP '.$response->status().'。');
        }
        $content = $response->json('choices.0.message.content');
        if (! is_string($content) || trim($content) === '') {
            throw new PublicDataProviderException('OCR 服务未返回识别内容。');
        }
        $decoded = $this->decodeJson($content);
        $raw = is_array($decoded['metrics'] ?? null) ? $decoded['metrics'] : [];
        $raw = array_filter($raw, fn ($value): bool => $value === null || is_scalar($value));
        $text = trim((string) ($decoded['ocr_text'] ?? $decoded['text'] ?? ''));

        return [
            'text' => $text,
            'metrics' => PublicDataMetric::normalize($raw),
            'raw_metrics' => $raw,
        ];
    }

    /** @return array<string,mixed> */
    private function decodeJson(string $content): array
    {
        $content = trim(preg_replace('/^```(?:json)?\s*|\s*```$/', '', trim($content)) ?? $content);
        $start = strpos($content, '{');
        $end = strrpos($content, '}');
        if ($start !== false && $end !== false && $end >= $start) {
            $content = substr($content, $start, $end - $start + 1);
        }
        $decoded = json_decode($content, true);
        if (! is_array($decoded)) {
            throw new PublicDataProviderException('OCR 返回内容不是有效的结构化结果。');
        }

        return $decoded;
    }

    private function prompt(): string
    {
        return <<<'PROMPT'
请识别这张小红书公开页面截图。只记录截图中实际可见的数据，不得猜测、推算或用 0 代替缺失值。
返回纯 JSON，不要 Markdown：{"ocr_text":"完整识别原文","metrics":{"like":null,"comment":null,"collect":null,"share":null,"play":null,"view":null}}。
依次对应点赞、评论、收藏、分享、播放、浏览。数字可保留截图中的原始形式（如 1.2万）；未显示或看不清的字段必须为 null。ocr_text 保留可见文字与数字，不要添加解释。
PROMPT;
    }
}
