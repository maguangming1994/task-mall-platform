<?php

namespace App\Modules\Robot\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Ai\Exceptions\AiNotConfiguredException;
use App\Modules\Ai\Services\AiGateway;
use App\Modules\Ai\Support\AiScene;
use App\Modules\Campus\Models\Campus;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Robot\Models\RobotPostBot;
use App\Modules\Robot\Models\RobotPostTemplate;
use RuntimeException;

/** 发帖机器人 AI 内容生成：一次请求生成多条帖子候选，供自动发帖与帖子池导入共用。 */
class RobotPostAiService
{
    public const MAX_COUNT = 10;

    private const PROMPT_VERSION = 'robot_post_v2';

    /** 逐条分配的角度池，避免同一批内容扎堆在实训、图书馆等单一主题。 */
    private const ANGLES = [
        '食堂、校园餐饮或外卖',
        '图书馆、自习室或学习空间',
        '选课、上课、作业或考试复习',
        '宿舍生活与室友相处',
        '社团、学生会或校园活动',
        '运动、体测或夜跑',
        '校园交通、通勤或周边出行',
        '快递、校园卡、报修等校园办事',
        '二手闲置、生活用品或省钱经验',
        '学习工具、笔记或时间管理',
        '校园风景、天气或季节变化',
        '专业课程、实训或实习的真实感受',
    ];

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
    public function generate(RobotPostBot $bot, int $count = 1, ?string $instruction = null, array $avoidTitles = [], ?int $rotationSeed = null): array
    {
        if (! $this->configured()) {
            throw new AiNotConfiguredException('未配置 AI 服务（AI_BASE_URL / AI_API_KEY / AI_MODEL）。');
        }

        $count = max(1, min(self::MAX_COUNT, $count));
        $campus = Campus::query()->find($bot->campus_id);
        $category = CommunityPost::CATEGORIES[$bot->category_code] ?? $bot->category_code;
        $extra = trim((string) ($instruction ?? '')) !== '' ? trim((string) $instruction) : trim((string) $bot->ai_prompt);
        $requirement = $extra !== '' ? "额外要求（优先满足）：{$extra}\n" : '';
        $avoidTitles = $this->collectAvoidTitles($bot, $avoidTitles);
        $avoidHint = $avoidTitles !== []
            ? '【已有内容】禁止重复或改写以下标题，也不要与它们选题过于接近：'.implode('；', array_slice($avoidTitles, 0, 30))."。\n"
            : '';

        $prompt = '请为「'.($campus?->name ?? '校园').'」的「'.$category.'」板块写 '.$count.' 条帖子。'
            .$requirement
            ."【逐条角度】每条只围绕一个角度，按顺序写，不得合并或偏题；即使只生成 1 条，也要写下面分配到的角度，不要习惯性写成实训、实习主题：\n"
            .$this->angleLines($this->angleOffset($bot, $rotationSeed), $count)
            ."【真实严谨】\n"
            ."1. 只写普通学生日常会遇到、能验证的内容；不编造校区楼栋、店铺、老师姓名、政策、排名等无法核实的信息，也不要精确到分钟的时间或精确价格，需要举例时用“大概”“左右”等模糊说法。\n"
            ."2. 不写广告、联系方式、二维码和敏感话题，不贬低学校、老师或同学。\n"
            ."3. 语气克制自然，可以口语化，但不要夸张煽情，也不要每条都强行感叹或求评论。\n"
            .'4. 内容符合板块定位：'.$this->categoryStyle($bot->category_code)."\n"
            ."【差异化】\n"
            ."1. 各条的标题、开头句、结尾句和结构必须明显不同，禁止套用同一模板。\n"
            ."2. 禁止使用“亲测有效”“血泪版”“必看”“姐妹们”“评论区聊一个”等网络套话或号召语。\n"
            ."3. 除非额外要求明确指定，实训、实习、兼职等单一主题最多出现一条，必须覆盖多个不同校园场景。\n"
            ."4. 标题 8-24 字；正文 60-220 字，各条长短错落。\n"
            .$avoidHint
            .'只输出 JSON：{"items":[{"title":"标题","content":"正文"}]}';

        $actor = request()->user();
        $decoded = $this->ai->json(AiScene::ROBOT_POST_GENERATE, [
            ['role' => 'system', 'content' => '你是校园社区里的普通学生，不是运营或营销人员。你写的内容真实、克制、有信息量，从不编造无法核实的细节，也不使用模板化文案和运营腔。只输出 JSON。'],
            ['role' => 'user', 'content' => $prompt],
        ], [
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

    /** 角度按机器人、日期、小时和当日已发数量轮换，保证同一天连续发帖也不会都落在同一主题。 */
    private function angleOffset(RobotPostBot $bot, ?int $rotationSeed): int
    {
        $total = count(self::ANGLES);
        if ($total === 0) {
            return 0;
        }
        $seed = $rotationSeed ?? ((int) ($bot->posted_today ?? 0) + (int) now()->format('z') + now()->hour);

        return (($seed * 5) + (int) ($bot->id ?? 0)) % $total;
    }

    private function angleLines(int $offset, int $count): string
    {
        $total = count(self::ANGLES);
        $lines = [];
        for ($index = 0; $index < $count; $index++) {
            $lines[] = ($index + 1).'. '.self::ANGLES[($offset + $index) % $total];
        }

        return implode("\n", $lines)."\n";
    }

    private function categoryStyle(string $categoryCode): string
    {
        return match ($categoryCode) {
            'guide' => '以实用攻略为主，给出具体步骤或建议，不要写成纯提问。',
            'question' => '以真诚、具体的提问求助为主，不要自问自答。',
            'showcase' => '分享自己的成果或阶段进展，说清过程和结果，不要写成教程。',
            default => '以个人真实经历和感受为主，讲清楚发生了什么、怎么做的、有什么收获。',
        };
    }

    /**
     * 合并帖子池已有标题与该机器人作者最近发布过的标题，作为本次生成的避让清单。
     *
     * @param  list<string>  $avoidTitles
     * @return list<string>
     */
    private function collectAvoidTitles(RobotPostBot $bot, array $avoidTitles): array
    {
        $titles = $avoidTitles;
        if ($bot->id !== null) {
            $titles = array_merge($titles, RobotPostTemplate::query()
                ->where('robot_post_bot_id', $bot->id)
                ->orderByDesc('id')
                ->pluck('title')
                ->all());
        }
        if ($bot->author_user_id !== null) {
            $titles = array_merge($titles, CommunityPost::query()
                ->where('user_id', $bot->author_user_id)
                ->orderByDesc('id')
                ->limit(50)
                ->pluck('title')
                ->all());
        }

        $seen = [];
        $unique = [];
        foreach ($titles as $title) {
            $title = trim((string) $title);
            $key = $this->titleKey($title);
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $unique[] = $title;
        }

        // 帖子池可能长期累积，本地近似比对只保留最近 300 条，避免上下文和耗时无上限增长。
        return count($unique) > 300 ? array_slice($unique, 0, 300) : $unique;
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

        $seenTitles = [];
        foreach ($avoidTitles as $avoidTitle) {
            $key = $this->titleKey((string) $avoidTitle);
            if ($key !== '') {
                $seenTitles[] = $key;
            }
        }
        /** @var list<array{key: string, tail: string}> $seenContents */
        $seenContents = [];

        $items = [];
        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }
            $title = trim((string) ($item['title'] ?? ''));
            $content = trim((string) ($item['content'] ?? ''));
            $titleKey = $this->titleKey($title);
            if ($title === '' || $content === '' || $this->nearDuplicateTitle($titleKey, $seenTitles)) {
                continue;
            }
            if ($this->nearDuplicateContent($content, $seenContents)) {
                continue;
            }
            $seenTitles[] = $titleKey;
            $seenContents[] = ['key' => $this->contentKey($content), 'tail' => $this->trailingSentence($content)];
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

    /** @param list<string> $seen */
    private function nearDuplicateTitle(string $key, array $seen): bool
    {
        foreach ($seen as $existing) {
            if ($existing === $key) {
                return true;
            }
            $min = min(mb_strlen($key), mb_strlen($existing));
            if ($min < 4) {
                continue;
            }
            if ($min >= 6 && (str_contains($key, $existing) || str_contains($existing, $key))) {
                return true;
            }
            if ($this->jaccard($this->grams($key, 2), $this->grams($existing, 2)) >= 0.7) {
                return true;
            }
            if ($this->lcsSimilarity($key, $existing) >= 0.62) {
                return true;
            }
        }

        return false;
    }

    /** @param list<array{key: string, tail: string}> $seen */
    private function nearDuplicateContent(string $content, array $seen): bool
    {
        $key = $this->contentKey($content);
        if (mb_strlen($key) < 30) {
            return false;
        }
        $tail = $this->trailingSentence($content);
        foreach ($seen as $existing) {
            if ($tail !== '' && $tail === $existing['tail']) {
                return true;
            }
            if ($this->jaccard($this->grams($key, 3), $this->grams($existing['key'], 3)) >= 0.6) {
                return true;
            }
        }

        return false;
    }

    /** 标题去重键：忽略大小写、空白与标点差异。 */
    private function titleKey(string $title): string
    {
        return $this->contentKey($title);
    }

    private function contentKey(string $content): string
    {
        return (string) preg_replace('/[\s\x{3000}\p{P}\p{S}]+/u', '', mb_strtolower(trim($content)));
    }

    /** 取最后一句有效句子作为结尾模板，用于识别“评论区聊一个”式重复收尾。 */
    private function trailingSentence(string $content): string
    {
        $parts = preg_split('/[。！？!?；;\n\r]+/u', $content) ?: [];
        for ($index = count($parts) - 1; $index >= 0; $index--) {
            $sentence = $this->contentKey($parts[$index]);
            if (mb_strlen($sentence) >= 8) {
                return $sentence;
            }
        }

        return '';
    }

    /** @return array<string, true> */
    private function grams(string $text, int $size): array
    {
        $chars = mb_str_split($text);
        $length = count($chars);
        if ($length === 0) {
            return [];
        }
        if ($length < $size) {
            return [$text => true];
        }

        $grams = [];
        for ($index = 0; $index <= $length - $size; $index++) {
            $grams[implode('', array_slice($chars, $index, $size))] = true;
        }

        return $grams;
    }

    /** @param array<string, true> $a @param array<string, true> $b */
    private function jaccard(array $a, array $b): float
    {
        $intersection = count(array_intersect_key($a, $b));
        $union = count($a) + count($b) - $intersection;

        return $union > 0 ? $intersection / $union : 0.0;
    }

    /** 最长公共子序列相似度：能识别只改一两个字或加后缀的近似标题。 */
    private function lcsSimilarity(string $a, string $b): float
    {
        $total = mb_strlen($a) + mb_strlen($b);
        if ($total === 0) {
            return 0.0;
        }

        $aChars = mb_str_split($a);
        $bChars = mb_str_split($b);
        $previous = array_fill(0, count($bChars) + 1, 0);
        foreach ($aChars as $aChar) {
            $current = [0];
            foreach ($bChars as $index => $bChar) {
                $current[$index + 1] = $aChar === $bChar
                    ? $previous[$index] + 1
                    : max($previous[$index + 1], $current[$index]);
            }
            $previous = $current;
        }

        return 2 * $previous[count($bChars)] / $total;
    }
}
