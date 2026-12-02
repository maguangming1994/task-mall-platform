<?php

namespace App\Modules\Robot\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Ai\Exceptions\AiNotConfiguredException;
use App\Modules\Ai\Services\AiGateway;
use App\Modules\Ai\Support\AiScene;
use App\Modules\Campus\Models\Campus;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Robot\Models\RobotPostBot;
use RuntimeException;

/** 发帖机器人 AI 内容生成：一次请求生成多条帖子候选，供自动发帖与帖子池导入共用。 */
class RobotPostAiService
{
    public const MAX_COUNT = 10;

    private const PROMPT_VERSION = 'robot_post_v1';

    public function __construct(private readonly AiGateway $ai) {}

    public function configured(): bool
    {
        return $this->ai->enabled(AiScene::ROBOT_POST_GENERATE);
    }

    /**
     * @return list<array{title: string, content: string}>
     *
     * @throws RuntimeException AI 未配置、请求失败或输出不可用时抛出，消息可直接展示给管理员。
     */
    public function generate(RobotPostBot $bot, int $count = 1, ?string $instruction = null, array $avoidTitles = []): array
    {
        if (! $this->configured()) {
            throw new AiNotConfiguredException('未配置 AI 服务（AI_BASE_URL / AI_API_KEY / AI_MODEL）。');
        }

        $count = max(1, min(self::MAX_COUNT, $count));
        $campus = Campus::query()->find($bot->campus_id);
        $category = CommunityPost::CATEGORIES[$bot->category_code] ?? $bot->category_code;
        $extra = trim((string) ($instruction ?? '')) !== '' ? trim((string) $instruction) : trim((string) $bot->ai_prompt);
        $requirement = $extra !== '' ? '额外要求：'.$extra.' ' : '';
        $avoid = array_slice(array_values(array_filter(array_map(
            static fn ($title): string => trim((string) $title),
            $avoidTitles,
        ), static fn (string $title): bool => $title !== '')), 0, 20);
        $avoidHint = $avoid !== [] ? '以下标题已经发布过，禁止重复或改写近似标题：'.implode('；', $avoid).'。' : '';

        $prompt = '你是校园社区运营助手，为「'.($campus?->name ?? '校园').'」生成 '.$count.' 条「'.$category.'」类帖子。'
            .$requirement
            .'要求：内容自然真实、贴近校园生活、有互动感，避免广告、联系方式与敏感话题；'
            .'标题不超过 30 字，正文 80-200 字；每条角度不同，不要重复。'
            .$avoidHint
            .'只输出 JSON：{"items":[{"title":"标题","content":"正文"}]}';

        $actor = request()->user();
        $decoded = $this->ai->json(AiScene::ROBOT_POST_GENERATE, [['role' => 'user', 'content' => $prompt]], [
            'admin_user_id' => $actor instanceof AdminUser ? $actor->id : null,
            'subject_type' => 'robot_post_bot',
            'subject_id' => $bot->public_id,
            'prompt_version' => self::PROMPT_VERSION,
        ]);

        $items = $this->normalize($decoded, $count, $avoidTitles);
        if ($items === []) {
            throw new RuntimeException('AI 未返回可用且不重复的标题与正文，请调整机器人提示词或稍后重试。');
        }

        return $items;
    }

    /**
     * 兼容 {"items":[...]} 与单条 {"title":..,"content":..} 两种输出。
     *
     * @param  array<string,mixed>  $decoded
     * @return list<array{title: string, content: string}>
     */
    private function normalize(array $decoded, int $count, array $avoidTitles = []): array
    {
        $raw = is_array($decoded['items'] ?? null)
            ? $decoded['items']
            : (isset($decoded['title'], $decoded['content']) ? [$decoded] : []);

        $seen = [];
        foreach ($avoidTitles as $avoidTitle) {
            $key = $this->titleKey((string) $avoidTitle);
            if ($key !== '') {
                $seen[$key] = true;
            }
        }

        $items = [];
        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }
            $title = trim((string) ($item['title'] ?? ''));
            $content = trim((string) ($item['content'] ?? ''));
            $key = $this->titleKey($title);
            if ($title === '' || $content === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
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

    /** 标题去重键：忽略大小写与空白差异。 */
    private function titleKey(string $title): string
    {
        return (string) preg_replace('/[\s\x{3000}]+/u', '', mb_strtolower(trim($title)));
    }
}
