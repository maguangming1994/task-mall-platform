<?php

namespace App\Modules\Poster\Services;

use App\Modules\Campus\Models\Campus;
use App\Modules\Poster\Models\PosterTemplate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class PosterTemplateService
{
    private const CACHE_TTL = 120;

    /**
     * 按学校 → 区县/市/省 → 平台全局的顺序解析模板。
     * 每层先取日期规则命中的最高优先级模板，再取该归属的默认模板。
     */
    public function resolve(string $code, ?\DateTimeInterface $date = null, ?int $campusId = null): ?PosterTemplate
    {
        $date = $date ?? Carbon::now();
        $campus = $campusId !== null
            ? Campus::query()->select(['id', 'province', 'city', 'district'])->find($campusId)
            : null;
        $version = (string) Cache::get($this->versionKey($code), '1');
        $cacheKey = 'poster-template:resolve:'.$code.':'.$version.':'.($campusId ?? 'global').':'.$date->format('Y-m-d');

        $cached = Cache::get($cacheKey);
        if (is_array($cached) && ! isset($cached['__incomplete_class'])) {
            return $this->rebuildFromArray($cached);
        }

        $template = $this->resolveFresh($code, $date, $campus);
        if ($template === null) {
            Cache::put($cacheKey, null, self::CACHE_TTL);

            return null;
        }

        $data = $template->getAttributes();
        Cache::put($cacheKey, $data, self::CACHE_TTL);

        return $template;
    }

    /**
     * 将模板渲染成前端用户可用的数组，替换其中的变量占位符。
     * 支持的占位符：{campus_name}、{campus_short}（去后缀短名）。
     */
    public function renderForPublic(PosterTemplate $template, ?int $campusId = null): array
    {
        $vars = $this->resolveVars($campusId);
        $data = $template->toPublicArray();

        foreach (['banner_config', 'body_config', 'qrcode_config'] as $key) {
            if (isset($data[$key]) && is_array($data[$key])) {
                $data[$key] = $this->replaceRecursive($data[$key], $vars);
            }
        }

        return $data;
    }

    /** @return array<string, string> */
    private function resolveVars(?int $campusId): array
    {
        if ($campusId === null) {
            return ['campus_name' => '', 'campus_short' => ''];
        }
        $campus = Campus::query()->select(['id', 'name'])->find($campusId);
        if ($campus === null) {
            return ['campus_name' => '', 'campus_short' => ''];
        }

        $name = trim((string) $campus->name);
        $short = $name;
        $suffixes = ['职业技术学院', '高等专科学校', '职业学院', '工业大学', '科技大学',
            '理工大学', '师范大学', '财经大学', '政法大学', '医科大学', '中医药大学',
            '农业大学', '海洋大学', '民族大学', '外国语大学', '语言大学', '传媒大学',
            '体育大学', '艺术学院', '美术学院', '音乐学院', '电影学院', '大学', '学院',
            '学校', '职业', '专科', '高等', '院校', '校区'];
        foreach ($suffixes as $suf) {
            if (str_ends_with($short, $suf) && strlen($short) > strlen($suf) + 1) {
                $short = substr($short, 0, -strlen($suf));
                break;
            }
        }
        if (mb_strlen($short) > 6) {
            $short = mb_substr($short, 0, 4);
        }

        return ['campus_name' => $name, 'campus_short' => $short];
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, string>  $vars
     * @return array<string, mixed>
     */
    private function replaceRecursive(array $config, array $vars): array
    {
        $out = [];
        foreach ($config as $key => $value) {
            if (is_string($value)) {
                $out[$key] = strtr($value, [
                    '{campus_name}' => $vars['campus_name'],
                    '{campus_short}' => $vars['campus_short'],
                ]);
            } elseif (is_array($value)) {
                $out[$key] = $this->replaceRecursive($value, $vars);
            } else {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /** 用原始属性数组重建 Eloquent Model，绕过 file cache 反序列化 __PHP_Incomplete_Class。 */
    private function rebuildFromArray(array $data): PosterTemplate
    {
        $instance = new PosterTemplate;
        $instance->setRawAttributes($data, true);
        $instance->syncOriginal();

        return $instance;
    }

    private function resolveFresh(string $code, Carbon $date, ?Campus $campus): ?PosterTemplate
    {
        foreach ($this->scopeConditions($campus) as $conditions) {
            $pool = $this->poolQuery($code, $conditions)->get();
            $template = $this->pick($pool, $date);
            if ($template !== null) {
                return $template;
            }
        }

        return null;
    }

    /** 通过版本号让该业务场景下所有学校、区域和日期的已解析缓存立即失效。 */
    public function forgetResolved(string $code): void
    {
        Cache::forever($this->versionKey($code), (string) Str::ulid());
    }

    /** @return array<int, array<string, int|string|null>> */
    private function scopeConditions(?Campus $campus): array
    {
        $global = [
            'campus_id' => null,
            'region_level' => null,
            'region_province' => null,
            'region_city' => null,
            'region_district' => null,
        ];
        if ($campus === null) {
            return [$global];
        }

        $scopes = [[
            'campus_id' => (int) $campus->id,
            'region_level' => null,
            'region_province' => null,
            'region_city' => null,
            'region_district' => null,
        ]];

        if (filled($campus->province) && filled($campus->city) && filled($campus->district)) {
            $scopes[] = [
                'campus_id' => null,
                'region_level' => 'district',
                'region_province' => $campus->province,
                'region_city' => $campus->city,
                'region_district' => $campus->district,
            ];
        }
        if (filled($campus->province) && filled($campus->city)) {
            $scopes[] = [
                'campus_id' => null,
                'region_level' => 'city',
                'region_province' => $campus->province,
                'region_city' => $campus->city,
                'region_district' => null,
            ];
        }
        if (filled($campus->province)) {
            $scopes[] = [
                'campus_id' => null,
                'region_level' => 'province',
                'region_province' => $campus->province,
                'region_city' => null,
                'region_district' => null,
            ];
        }
        $scopes[] = $global;

        return $scopes;
    }

    /** @param array<string, int|string|null> $conditions */
    private function poolQuery(string $code, array $conditions): Builder
    {
        $query = PosterTemplate::query()
            ->where('code', $code)
            ->where('is_active', true)
            ->orderByDesc('priority')
            ->orderBy('id');
        foreach ($conditions as $column => $value) {
            $value === null ? $query->whereNull($column) : $query->where($column, $value);
        }

        return $query;
    }

    /** @param Collection<int, PosterTemplate> $pool */
    private function pick(Collection $pool, \DateTimeInterface $date): ?PosterTemplate
    {
        foreach ($pool as $template) {
            if ($template->date_rule !== null && $template->matchesDate($date)) {
                return $template;
            }
        }

        $default = $pool->first(fn (PosterTemplate $template): bool => $template->is_default);

        // 保留原有兜底行为：未显式配置默认模板时取该归属的第一条。
        return $default ?? $pool->first();
    }

    private function versionKey(string $code): string
    {
        return 'poster-template:version:'.$code;
    }
}
