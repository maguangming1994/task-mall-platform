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

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($code, $date, $campus): ?PosterTemplate {
            foreach ($this->scopeConditions($campus) as $conditions) {
                $pool = $this->poolQuery($code, $conditions)->get();
                $template = $this->pick($pool, $date);
                if ($template !== null) {
                    return $template;
                }
            }

            return null;
        });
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
