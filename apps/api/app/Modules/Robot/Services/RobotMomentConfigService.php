<?php

namespace App\Modules\Robot\Services;

use App\Modules\Robot\Models\RobotMomentConfig;
use App\Modules\Task\Models\Task;
use App\Modules\Task\Models\TaskVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RobotMomentConfigService
{
    public function __construct(
        private readonly RobotForwardConfigService $forward,
        private readonly RobotForwardContentService $content,
    ) {}

    /** @param array<string, mixed> $data */
    public function normalize(array $data): array
    {
        $template = $data['template_config'] ?? [];
        $targets = collect($data['moment_targets'] ?? [])
            ->map(fn (array $target): array => [
                'target_id' => $this->nullableString($target['target_id'] ?? null) ?? strtolower((string) Str::ulid()),
                'device_id' => trim((string) ($target['device_id'] ?? '')),
                'device_name' => $this->nullableString($target['device_name'] ?? null),
                'wxid' => trim((string) ($target['wxid'] ?? '')),
                'account_name' => $this->nullableString($target['account_name'] ?? null),
            ])
            ->filter(fn (array $target): bool => $target['device_id'] !== '' && $target['wxid'] !== '')
            ->unique('wxid')
            ->values()
            ->all();

        return [
            'name' => trim((string) $data['name']),
            'description' => $this->nullableString($data['description'] ?? null),
            'enabled' => (bool) ($data['enabled'] ?? true),
            'filter_rules' => $this->forward->normalizeFilter($data['filter_rules'] ?? []),
            'template_config' => [
                ...$this->forward->normalizeTemplate($template),
                'image_limit' => max(0, min(9, (int) ($template['image_limit'] ?? 9))),
            ],
            'moment_targets' => $targets,
        ];
    }

    /** @return array<string, mixed> */
    public function present(RobotMomentConfig $config): array
    {
        $filter = $this->forward->normalizeFilter($config->filter_rules ?? []);
        $template = [
            ...$this->forward->normalizeTemplate($config->template_config ?? []),
            'image_limit' => max(0, min(9, (int) ($config->template_config['image_limit'] ?? 9))),
        ];

        return [
            'id' => $config->public_id,
            'name' => $config->name,
            'description' => $config->description,
            'enabled' => $config->enabled,
            'filter_rules' => $filter,
            'template_config' => $template,
            'moment_targets' => array_values($config->moment_targets ?? []),
            'last_forwarded_at' => $config->last_forwarded_at?->toIso8601String(),
            'created_at' => $config->created_at?->toIso8601String(),
            'updated_at' => $config->updated_at?->toIso8601String(),
        ];
    }

    /** @param Collection<int, mixed> $items */
    public function render(RobotMomentConfig $config, Collection $items): string
    {
        return $this->forward->renderItems($config->filter_rules ?? [], $config->template_config ?? [], $items);
    }

    /** @param array<string, mixed> $filter @param array<string, mixed> $templateConfig */
    public function renderPreview(array $filter, array $templateConfig, Collection $items): string
    {
        return $this->forward->renderItems($filter, $templateConfig, $items);
    }

    /** @param array<string, mixed> $filter */
    public function matchingQuery(array $filter): Builder
    {
        return $this->forward->matchingPostsQuery($filter);
    }

    /**
     * 取内容封面图作为朋友圈配图：任务用 cover_image_url，帖子用发布版本的图片附件。
     *
     * @param  Collection<int, mixed>  $items
     * @return array<int, string>
     */
    public function coverImages(Collection $items, int $limit = 9): array
    {
        $limit = max(0, min(9, $limit));
        if ($limit === 0) {
            return [];
        }

        $urls = [];
        foreach ($items as $item) {
            foreach ($this->imagesOf($item) as $url) {
                $url = trim((string) $url);
                if ($url === '') {
                    continue;
                }
                $urls[$url] = $url;
                if (count($urls) >= $limit) {
                    return array_values($urls);
                }
            }
        }

        return array_values($urls);
    }

    /** @return array<int, string> */
    private function imagesOf(mixed $item): array
    {
        if ($item instanceof Task) {
            $version = TaskVersion::query()
                ->where('task_id', $item->id)
                ->where('version_no', $item->published_version_no)
                ->first();
            $snapshot = is_array($version?->content) ? $version->content : [];

            return filled($snapshot['cover_image_url'] ?? null) ? [(string) $snapshot['cover_image_url']] : [];
        }

        if (! is_object($item) || ! isset($item->id, $item->published_version_no)) {
            return [];
        }
        if (($item->visibility ?? 'public') === 'followers') {
            // 关注者可见的帖子图片需要签名，XP 无法拉取，避免把 404 图片发到朋友圈。
            return [];
        }

        $fileIds = DB::table('community_attachments as attachment')
            ->join('community_post_versions as version', 'version.id', '=', 'attachment.community_post_version_id')
            ->join('uploaded_files as file', 'file.id', '=', 'attachment.uploaded_file_id')
            ->where('version.community_post_id', $item->id)
            ->where('version.version_no', $item->published_version_no)
            ->where('attachment.file_type', 'image')
            ->where('file.status', 'clean')
            ->orderBy('attachment.sort_order')
            ->pluck('file.public_id')
            ->all();

        $base = rtrim((string) config('app.url'), '/');

        return array_map(fn (string $fileId): string => $base.'/api/v1/community/media/'.$fileId, $fileIds);
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
