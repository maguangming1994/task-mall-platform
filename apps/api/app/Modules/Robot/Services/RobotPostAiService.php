<?php

namespace App\Modules\Robot\Services;

use App\Modules\Campus\Models\Campus;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Robot\Models\RobotPostBot;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/** 发帖机器人 AI 内容生成：一次请求生成多条帖子候选，供自动发帖与帖子池导入共用。 */
class RobotPostAiService
{
    public const MAX_COUNT = 10;

    public function configured(): bool
    {
        $config = (array) config('services.robot_ai', []);

        return trim((string) ($config['base_url'] ?? '')) !== ''
            && trim((string) ($config['api_key'] ?? '')) !== ''
            && trim((string) ($config['model'] ?? '')) !== '';
    }

    /**
     * @return list<array{title: string, content: string}>
     *
     * @throws RuntimeException AI 未配置、请求失败或输出不可用时抛出，消息可直接展示给管理员。
     */
    public function generate(RobotPostBot $bot, int $count = 1, ?string $instruction = null): array
    {
        if (! $this->configured()) {
            throw new RuntimeException('未配置 AI 服务（ROBOT_AI_BASE_URL / ROBOT_AI_API_KEY / ROBOT_AI_MODEL）。');
        }

        $count = max(1, min(self::MAX_COUNT, $count));
        $config = (array) config('services.robot_ai');
        $baseUrl = rtrim((string) $config['base_url'], '/');
        $campus = Campus::query()->find($bot->campus_id);
        $category = CommunityPost::CATEGORIES[$bot->category_code] ?? $bot->category_code;
        $extra = trim((string) ($instruction ?? '')) !== '' ? trim((string) $instruction) : trim((string) $bot->ai_prompt);
        $requirement = $extra !== '' ? '额外要求：'.$extra.' ' : '';

        $prompt = '你是校园社区运营助手，为「'.($campus?->name ?? '校园').'」生成 '.$count.' 条「'.$category.'」类帖子。'
            .$requirement
            .'要求：内容自然真实、贴近校园生活、有互动感，避免广告、联系方式与敏感话题；'
            .'标题不超过 30 字，正文 80-200 字；每条角度不同，不要重复。'
            .'只输出 JSON：{"items":[{"title":"标题","content":"正文"}]}';

        try {
            $response = Http::withToken((string) $config['api_key'])->timeout(45)->post($baseUrl.'/chat/completions', [
                'model' => (string) $config['model'],
                'messages' => [['role' => 'user', 'content' => $prompt]],
                'temperature' => 0.9,
            ]);
        } catch (Throwable $exception) {
            throw new RuntimeException('AI 请求失败：'.mb_substr($exception->getMessage(), 0, 400));
        }

        if (! $response->successful()) {
            throw new RuntimeException('AI 返回异常：HTTP '.$response->status());
        }

        $items = $this->parse((string) data_get($response->json(), 'choices.0.message.content', ''), $count);
        if ($items === []) {
            throw new RuntimeException('AI 未返回可用的标题与正文，请重试。');
        }

        return $items;
    }

    /**
     * 兼容 {"items":[...]} 与单条 {"title":..,"content":..} 两种输出。
     *
     * @return list<array{title: string, content: string}>
     */
    private function parse(string $text, int $count): array
    {
        if (preg_match('/\{.*\}/s', $text, $matches) !== 1) {
            return [];
        }

        $decoded = json_decode($matches[0], true);
        if (! is_array($decoded)) {
            return [];
        }

        $raw = is_array($decoded['items'] ?? null)
            ? $decoded['items']
            : (isset($decoded['title'], $decoded['content']) ? [$decoded] : []);

        $items = [];
        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }
            $title = trim((string) ($item['title'] ?? ''));
            $content = trim((string) ($item['content'] ?? ''));
            if ($title === '' || $content === '') {
                continue;
            }
            $items[] = [
                'title' => mb_substr($title, 0, 100),
                'content' => mb_substr($content, 0, 5000),
            ];
            if (count($items) >= $count) {
                break;
            }
        }

        return $items;
    }
}
