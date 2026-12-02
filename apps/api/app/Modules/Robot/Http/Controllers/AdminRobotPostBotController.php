<?php

namespace App\Modules\Robot\Http\Controllers;

use App\Common\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Campus\Models\Campus;
use App\Modules\Community\Models\CommunityPost;
use App\Modules\Robot\Http\Controllers\Concerns\RestrictsRobotCampusAccess;
use App\Modules\Robot\Models\RobotPostBot;
use App\Modules\Robot\Models\RobotPostTemplate;
use App\Modules\Robot\Services\RobotPostAiService;
use App\Modules\Robot\Services\RobotPostBotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class AdminRobotPostBotController extends Controller
{
    use RestrictsRobotCampusAccess;

    public function __construct(private readonly RobotPostBotService $service) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['keyword' => ['nullable', 'string', 'max:100']]);
        $query = RobotPostBot::query()->orderByDesc('id');
        if ($this->isCampusAgent($request)) {
            $query->whereIn('campus_id', $this->agentCampusIds($request)->all());
        }
        if (! empty($data['keyword'])) {
            $query->where('name', 'like', '%'.$data['keyword'].'%');
        }

        return response()->json(['code' => 'OK', 'message' => 'success', 'data' => [
            'items' => $query->get()->map(fn (RobotPostBot $bot): array => $this->service->present($bot)),
        ]]);
    }

    public function show(Request $request, RobotPostBot $bot): JsonResponse
    {
        $this->guardBotAccess($request, $bot);

        return $this->showBot($bot);
    }

    public function store(Request $request): JsonResponse
    {
        $payload = $this->validatePayload($request);
        $bot = RobotPostBot::query()->create($payload + [
            'created_by_admin_id' => $request->user()->id,
            'updated_by_admin_id' => $request->user()->id,
        ]);

        return $this->showBot($bot);
    }

    public function update(Request $request, RobotPostBot $bot): JsonResponse
    {
        $this->guardBotAccess($request, $bot);
        $bot->update($this->validatePayload($request) + ['updated_by_admin_id' => $request->user()->id]);

        return $this->showBot($bot->fresh());
    }

    /** 复制发帖机器人：沿用配置与帖子池，副本默认停用并重置发布计数。 */
    public function duplicate(Request $request, RobotPostBot $bot, AuditLogger $audit): JsonResponse
    {
        $this->guardBotAccess($request, $bot);
        $data = $request->validate([
            'name' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            $name = $this->copyName($bot->name);
        }

        $copy = DB::transaction(function () use ($bot, $name, $admin): RobotPostBot {
            $copy = RobotPostBot::query()->create([
                'name' => $name,
                'enabled' => false,
                'campus_id' => $bot->campus_id,
                'category_code' => $bot->category_code,
                'content_source' => $bot->content_source,
                'author_user_id' => $bot->author_user_id,
                'posts_per_day' => $bot->posts_per_day,
                'posts_per_run' => $bot->posts_per_run,
                'active_weekdays' => $bot->active_weekdays,
                'active_start' => $bot->active_start,
                'active_end' => $bot->active_end,
                'min_gap_minutes' => $bot->min_gap_minutes,
                'history_min_likes' => $bot->history_min_likes,
                'ai_prompt' => $bot->ai_prompt,
                'posted_today' => 0,
                'posted_date' => null,
                'last_posted_at' => null,
                'last_error' => null,
                'created_by_admin_id' => $admin->id,
                'updated_by_admin_id' => $admin->id,
            ]);

            foreach ($bot->templates()->orderBy('sort')->orderBy('id')->get() as $template) {
                $copy->templates()->create([
                    'title' => $template->title,
                    'content' => $template->content,
                    'enabled' => $template->enabled,
                    'sort' => $template->sort,
                    'used_at' => null,
                ]);
            }

            return $copy;
        });

        $presented = $this->service->present($copy->fresh());
        $audit->record(
            $admin,
            'robot.post_bot.duplicate',
            'robot_post_bot',
            $copy->public_id,
            $this->service->present($bot),
            $presented,
            '管理员复制发帖机器人，源机器人：'.$bot->public_id.'。',
        );

        return ApiResponse::success($presented, 201, '发帖机器人已复制，副本默认停用，请确认后再启用。');
    }

    private function copyName(string $sourceName): string
    {
        $suffix = ' · 副本';
        $base = mb_substr($sourceName, 0, max(1, 100 - mb_strlen($suffix)));
        $name = $base.$suffix;
        $index = 2;
        while (RobotPostBot::query()->where('name', $name)->exists() && $index <= 99) {
            $tail = $suffix.' '.$index;
            $name = mb_substr($sourceName, 0, max(1, 100 - mb_strlen($tail))).$tail;
            $index++;
        }

        return $name;
    }

    public function status(Request $request, RobotPostBot $bot): JsonResponse
    {
        $this->guardBotAccess($request, $bot);
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $bot->update(['enabled' => $data['enabled'], 'updated_by_admin_id' => $request->user()->id]);

        return $this->showBot($bot->fresh());
    }

    public function destroy(Request $request, RobotPostBot $bot): JsonResponse
    {
        $this->guardBotAccess($request, $bot);
        $bot->delete();

        return response()->json(['code' => 'OK', 'message' => 'success', 'data' => ['deleted' => true]]);
    }

    public function publishNow(Request $request, RobotPostBot $bot): JsonResponse
    {
        $this->guardBotAccess($request, $bot);
        $post = $this->service->publishNow($bot, $request->user());

        return response()->json(['code' => 'OK', 'message' => 'success', 'data' => [
            'post_id' => $post->public_id,
            'title' => $post->title,
            'status' => $post->status,
        ]]);
    }

    public function templates(Request $request, RobotPostBot $bot): JsonResponse
    {
        $this->guardBotAccess($request, $bot);

        return response()->json(['code' => 'OK', 'message' => 'success', 'data' => [
            'items' => $bot->templates()->orderBy('sort')->orderBy('id')->get()
                ->map(fn (RobotPostTemplate $template): array => $this->templatePayload($template))
                ->values(),
        ]]);
    }

    public function storeTemplate(Request $request, RobotPostBot $bot): JsonResponse
    {
        $this->guardBotAccess($request, $bot);
        $data = $this->validateTemplate($request);
        $template = $bot->templates()->create($data + ['sort' => $data['sort'] ?? 0]);

        return $this->template($template);
    }

    public function updateTemplate(Request $request, RobotPostBot $bot, RobotPostTemplate $template): JsonResponse
    {
        $this->guardBotAccess($request, $bot);
        abort_unless($template->robot_post_bot_id === $bot->id, 404);
        $template->update($this->validateTemplate($request));

        return $this->template($template->fresh());
    }

    public function destroyTemplate(Request $request, RobotPostBot $bot, RobotPostTemplate $template): JsonResponse
    {
        $this->guardBotAccess($request, $bot);
        abort_unless($template->robot_post_bot_id === $bot->id, 404);
        $template->delete();

        return response()->json(['code' => 'OK', 'message' => 'success', 'data' => ['deleted' => true]]);
    }

    /** AI 生成帖子池候选内容，只返回预览，不落库。 */
    public function generateTemplates(
        Request $request,
        RobotPostBot $bot,
        RobotPostAiService $ai,
        AuditLogger $audit,
    ): JsonResponse {
        $this->guardBotAccess($request, $bot);
        $data = $request->validate([
            'count' => ['sometimes', 'integer', 'min:1', 'max:'.RobotPostAiService::MAX_COUNT],
            'instruction' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        try {
            $items = $ai->generate($bot, (int) ($data['count'] ?? 5), $data['instruction'] ?? null);
        } catch (Throwable $exception) {
            return ApiResponse::error('ROBOT_AI_GENERATE_FAILED', mb_substr($exception->getMessage(), 0, 500), 422);
        }

        /** @var AdminUser $admin */
        $admin = $request->user();
        $audit->record($admin, 'robot.post_template.ai_generate', 'robot_post_bot', $bot->public_id, null, [
            'count' => count($items),
            'instruction' => $data['instruction'] ?? null,
        ], '管理员使用 AI 生成帖子池候选内容。');

        return ApiResponse::success(['items' => $items]);
    }

    /** 批量导入 AI 生成的候选内容到帖子池。 */
    public function storeTemplatesBulk(
        Request $request,
        RobotPostBot $bot,
        AuditLogger $audit,
    ): JsonResponse {
        $this->guardBotAccess($request, $bot);
        $data = $request->validate([
            'items' => ['required', 'array', 'list', 'min:1', 'max:20'],
            'items.*.title' => ['required', 'string', 'min:2', 'max:100'],
            'items.*.content' => ['required', 'string', 'min:10', 'max:5000'],
        ]);

        // 帖子池内按标题去重，避免重复导入 AI 生成的相同内容。
        $seen = [];
        foreach ($bot->templates()->pluck('title') as $title) {
            $seen[$this->titleKey((string) $title)] = true;
        }

        $items = [];
        foreach ($data['items'] as $item) {
            $title = trim((string) $item['title']);
            $key = $this->titleKey($title);
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $items[] = ['title' => $title, 'content' => trim((string) $item['content'])];
        }

        if ($items === []) {
            return ApiResponse::error('ROBOT_AI_TEMPLATES_DUPLICATED', '这些标题已存在于帖子池中，未导入重复内容。', 422);
        }

        $records = DB::transaction(fn (): array => collect($items)
            ->map(fn (array $item): RobotPostTemplate => $bot->templates()->create([
                'title' => $item['title'],
                'content' => $item['content'],
                'enabled' => true,
                'sort' => 0,
            ]))
            ->all());

        /** @var AdminUser $admin */
        $admin = $request->user();
        $audit->record($admin, 'robot.post_template.bulk_create', 'robot_post_bot', $bot->public_id, null, [
            'count' => count($records),
        ], '管理员批量导入 AI 生成的帖子池内容。');

        return ApiResponse::success([
            'items' => array_map(fn (RobotPostTemplate $template): array => $this->templatePayload($template), $records),
        ], 201);
    }

    /** 标题去重键：忽略大小写与空白差异。 */
    private function titleKey(string $title): string
    {
        return (string) preg_replace('/[\s\x{3000}]+/u', '', mb_strtolower(trim($title)));
    }

    private function showBot(RobotPostBot $bot): JsonResponse
    {
        return response()->json(['code' => 'OK', 'message' => 'success', 'data' => $this->service->present($bot->fresh())]);
    }

    private function template(RobotPostTemplate $template): JsonResponse
    {
        return response()->json(['code' => 'OK', 'message' => 'success', 'data' => $this->templatePayload($template)]);
    }

    /** @return array<string, mixed> */
    private function templatePayload(RobotPostTemplate $template): array
    {
        return [
            'id' => $template->public_id,
            'title' => $template->title,
            'content' => $template->content,
            'enabled' => $template->enabled,
            'sort' => $template->sort,
            'used_at' => $template->used_at?->toIso8601String(),
            'updated_at' => $template->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function validatePayload(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'enabled' => ['sometimes', 'boolean'],
            'campus_id' => ['required', 'string', 'max:64'],
            'category_code' => ['required', Rule::in(array_keys(CommunityPost::CATEGORIES))],
            'content_source' => ['required', Rule::in(['pool', 'history', 'ai'])],
            'posts_per_day' => ['required', 'integer', 'min:1', 'max:10000'],
            'posts_per_run' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'active_weekdays' => ['sometimes', 'array', 'max:7'],
            'active_weekdays.*' => ['integer', 'between:1,7', 'distinct'],
            'active_start' => ['required', 'date_format:H:i'],
            'active_end' => ['required', 'date_format:H:i'],
            'min_gap_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'history_min_likes' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'ai_prompt' => ['nullable', 'string', 'max:1000'],
        ]);
        $campus = Campus::query()->where('public_id', $data['campus_id'])->where('status', 'active')->first();
        if ($campus === null) {
            throw ValidationException::withMessages(['campus_id' => '所选学校无效或已停用。']);
        }
        if ($this->isCampusAgent($request) && ! $this->agentCampusIds($request)->contains($campus->id)) {
            throw ValidationException::withMessages(['campus_id' => '学校代理只能管理自己负责学校的发帖机器人。']);
        }
        $data['campus_id'] = $campus->id;
        $data['posts_per_run'] = $data['posts_per_run'] ?? 1;
        $data['active_weekdays'] = $data['active_weekdays'] ?? [1, 2, 3, 4, 5, 6, 7];
        $data['history_min_likes'] = $data['history_min_likes'] ?? 0;
        $data['enabled'] = $data['enabled'] ?? false;

        return $data;
    }

    /** @return array<string, mixed> */
    private function validateTemplate(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:100'],
            'content' => ['required', 'string', 'min:10', 'max:5000'],
            'enabled' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:9999'],
        ]);
    }
}
