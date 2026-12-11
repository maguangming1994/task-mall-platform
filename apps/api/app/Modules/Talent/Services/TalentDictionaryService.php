<?php

namespace App\Modules\Talent\Services;

use App\Modules\Talent\Models\TalentLevel;
use App\Modules\Talent\Models\TalentPlatform;
use App\Modules\Talent\Models\TalentTaskCategory;
use App\Modules\Talent\Models\TalentType;

class TalentDictionaryService
{
    /**
     * @return list<array{code: string, name: string}>
     */
    public function platforms(): array
    {
        return TalentPlatform::query()
            ->where('enabled', true)
            ->orderBy('sort')
            ->orderBy('id')
            ->get(['code', 'name'])
            ->map(fn (TalentPlatform $platform) => ['code' => $platform->code, 'name' => $platform->name])
            ->values()
            ->all();
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public function types(): array
    {
        return TalentType::query()
            ->where('enabled', true)
            ->orderBy('sort')
            ->orderBy('id')
            ->get(['code', 'name'])
            ->map(fn (TalentType $type) => ['code' => $type->code, 'name' => $type->name])
            ->values()
            ->all();
    }

    /**
     * @return list<array{code: string, name: string, color: string|null, description: string|null}>
     */
    public function taskCategories(): array
    {
        return TalentTaskCategory::query()
            ->where('enabled', true)
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->map(fn (TalentTaskCategory $category) => [
                'code' => $category->code,
                'name' => $category->name,
                'color' => $category->color,
                'description' => $category->description,
            ])
            ->values()
            ->all();
    }

    /** @return list<string> */
    public function levelCodes(): array
    {
        return TalentLevel::query()->where('enabled', true)->orderBy('min_growth_score')->pluck('code')->all();
    }

    /** @return list<string> */
    public function taskCategoryCodes(): array
    {
        return TalentTaskCategory::query()->where('enabled', true)->pluck('code')->all();
    }

    /** @return array<string, string> */
    public function taskCategoryMap(): array
    {
        return TalentTaskCategory::query()->pluck('name', 'code')->all();
    }

    /**
     * @return list<string>
     */
    public function platformCodes(): array
    {
        return array_column($this->platforms(), 'code');
    }

    /**
     * @return list<string>
     */
    public function typeCodes(): array
    {
        return array_column($this->types(), 'code');
    }

    public function platformName(string $code): ?string
    {
        return TalentPlatform::query()->where('code', $code)->value('name');
    }

    /**
     * @return array<string, string>
     */
    public function platformMap(): array
    {
        return TalentPlatform::query()->pluck('name', 'code')->all();
    }

    /**
     * @return array<string, string>
     */
    public function typeMap(): array
    {
        return TalentType::query()->pluck('name', 'code')->all();
    }

    public function fingerprint(string $platformCode, string $accountId): string
    {
        return hash('sha256', strtolower(trim($platformCode)).'|'.strtolower(trim($accountId)));
    }
}
