<?php

namespace App\Modules\Campus\Services;

use App\Modules\Campus\Models\Campus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use JsonException;
use RuntimeException;

class CampusBranchSyncService
{
    public const SNAPSHOT_GLOB = 'china_university_branch_campuses_*.json';

    /** @return array{total:int,new:int,changed:int,unchanged:int,dry_run:bool,version:string} */
    public function sync(bool $dryRun = false, ?string $path = null): array
    {
        /** @var array<string, array<string, mixed>> $records */
        $records = [];
        $version = '';
        foreach ($this->snapshots($path ?? database_path('data')) as $snapshot) {
            $version = max($version, (string) $snapshot['metadata']['as_of']);
            foreach ($snapshot['campuses'] as $record) {
                if (isset($records[$record['code']])) {
                    throw new RuntimeException('分校区数据存在重复编码：'.$record['code']);
                }
                $records[$record['code']] = $record;
            }
        }
        $records = array_values($records);

        $parentCodes = collect($records)->pluck('official_school_code')->unique()->values();
        $parents = Campus::query()
            ->whereIn('official_school_code', $parentCodes->all())
            ->get(['official_school_code', 'education_level', 'emblem_asset_id', 'emblem_url', 'logo_asset_id', 'logo_url'])
            ->keyBy('official_school_code');
        $missingParents = $parentCodes->reject(fn (string $code) => $parents->has($code))->values();
        if ($missingParents->isNotEmpty()) {
            throw new RuntimeException('以下母体学校尚未同步到校区表，请先执行 campuses:sync-directory：'.$missingParents->implode('、'));
        }

        $existing = Campus::query()->whereIn('code', collect($records)->pluck('code')->all())->get()->keyBy('code');
        $conflicts = $existing->filter(fn (Campus $campus) => $campus->official_school_code !== null);
        if ($conflicts->isNotEmpty()) {
            throw new RuntimeException('以下编码已被官方目录学校占用，请调整分校区编码：'.$conflicts->keys()->implode('、'));
        }

        $new = 0;
        $changed = 0;
        $unchanged = 0;
        foreach ($records as $record) {
            $campus = $existing->get($record['code']);
            if (! $campus instanceof Campus) {
                $new++;

                continue;
            }
            if ($this->hasChanged($campus, $record)) {
                $changed++;
            } else {
                $unchanged++;
            }
        }

        $result = [
            'total' => count($records),
            'new' => $new,
            'changed' => $changed,
            'unchanged' => $unchanged,
            'dry_run' => $dryRun,
            'version' => $version,
        ];
        if ($dryRun) {
            return $result;
        }

        $now = now();
        DB::transaction(function () use ($records, $existing, $parents, $now): void {
            foreach ($records as $record) {
                $campus = $existing->get($record['code']);
                $attributes = $this->attributes($record) + ['updated_at' => $now];

                if ($campus instanceof Campus) {
                    if ($this->hasChanged($campus, $record)) {
                        $campus->update($attributes);
                    }
                    $this->inheritParentBranding($campus, $parents->get($record['official_school_code']));

                    continue;
                }

                $parent = $parents->get($record['official_school_code']);
                $campus = Campus::query()->create($attributes + [
                    'public_id' => (string) Str::ulid(),
                    'code' => $record['code'],
                    'education_level' => $parent?->education_level,
                    'status' => 'active',
                    'sort_order' => 5000,
                    'created_at' => $now,
                ]);
                $this->inheritParentBranding($campus, $parent);
            }
        });

        return $result;
    }

    /** @param array<string, mixed> $record */
    private function attributes(array $record): array
    {
        return [
            'name' => $record['name'],
            'province' => $record['province'],
            'city' => $record['city'],
            'district' => $record['district'],
            'address' => $record['address'],
            'catalog_type' => 'manual',
            'catalog_status' => 'manual',
            'catalog_source_url' => $record['source_url'],
            'official_note' => $this->note($record),
        ];
    }

    /**
     * 分校区没有独立校徽，空校徽时继承母体学校的品牌图，避免前端退化为文字占位。
     * 只填补空值，不覆盖管理员手工配置的校徽。
     */
    private function inheritParentBranding(Campus $campus, ?Campus $parent): bool
    {
        if (! $parent instanceof Campus) {
            return false;
        }

        $updates = [];
        if (blank($campus->emblem_asset_id) && blank($campus->emblem_url) && (! blank($parent->emblem_asset_id) || ! blank($parent->emblem_url))) {
            $updates['emblem_asset_id'] = $parent->emblem_asset_id;
            $updates['emblem_url'] = $parent->emblem_url;
        }
        if (blank($campus->logo_asset_id) && blank($campus->logo_url) && (! blank($parent->logo_asset_id) || ! blank($parent->logo_url))) {
            $updates['logo_asset_id'] = $parent->logo_asset_id;
            $updates['logo_url'] = $parent->logo_url;
        }
        if ($updates === []) {
            return false;
        }

        $campus->update($updates);

        return true;
    }

    /** @param array<string, mixed> $record */
    private function hasChanged(Campus $campus, array $record): bool
    {
        foreach ($this->attributes($record) as $field => $value) {
            if ($campus->getAttribute($field) !== $value) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $record */
    private function note(array $record): string
    {
        return mb_substr('分校区；母体学校：'.$record['school_name'].'（'.$record['official_school_code'].'）', 0, 255);
    }

    /** @return array<int, array<string, mixed>> */
    private function snapshots(string $path): array
    {
        if (is_dir($path)) {
            $files = glob(rtrim($path, '/\\').DIRECTORY_SEPARATOR.self::SNAPSHOT_GLOB) ?: [];
            sort($files);
            if ($files === []) {
                throw new RuntimeException('未找到分校区数据文件：'.$path);
            }

            return array_map(fn (string $file) => $this->snapshot($file), $files);
        }

        return [$this->snapshot($path)];
    }

    /** @return array<string, mixed> */
    private function snapshot(string $path): array
    {
        $contents = @file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('分校区数据文件不存在：'.$path);
        }

        try {
            $snapshot = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('分校区数据文件无法解析：'.basename($path), previous: $exception);
        }

        if (! is_array($snapshot) || ! isset($snapshot['metadata'], $snapshot['campuses']) || ! is_array($snapshot['campuses'])) {
            throw new RuntimeException('分校区数据结构无效：'.basename($path));
        }
        if (! is_string($snapshot['metadata']['as_of'] ?? null)) {
            throw new RuntimeException('分校区数据缺少版本信息：'.basename($path));
        }

        $codes = [];
        foreach ($snapshot['campuses'] as $index => $record) {
            $this->validateRecord($record, $index + 1);
            if (isset($codes[$record['code']])) {
                throw new RuntimeException('分校区数据存在重复编码：'.$record['code']);
            }
            $codes[$record['code']] = true;
        }

        $expected = (int) ($snapshot['metadata']['coverage']['branches'] ?? -1);
        if ($expected !== count($snapshot['campuses'])) {
            throw new RuntimeException('分校区数据条数与元数据不一致：'.basename($path));
        }

        return $snapshot;
    }

    private function validateRecord(mixed $record, int $line): void
    {
        if (! is_array($record)) {
            throw new RuntimeException("分校区第 {$line} 条记录无效。");
        }

        $code = $record['code'] ?? null;
        $schoolCode = $record['official_school_code'] ?? null;
        if (
            ! is_string($code) || preg_match('/^[a-z0-9][a-z0-9-]*$/', $code) !== 1 || strlen($code) > 64
            || ! is_string($schoolCode) || preg_match('/^\d{10}$/', $schoolCode) !== 1
            || ! is_string($record['name'] ?? null) || $record['name'] === '' || mb_strlen($record['name']) > 120
            || ! is_string($record['province'] ?? null) || $record['province'] === '' || mb_strlen($record['province']) > 60
            || ! is_string($record['city'] ?? null) || $record['city'] === '' || mb_strlen($record['city']) > 60
            || ! is_string($record['source_url'] ?? null) || preg_match('#^https?://#', $record['source_url']) !== 1
        ) {
            throw new RuntimeException("分校区第 {$line} 条记录字段校验失败。");
        }

        foreach (['district' => 60, 'address' => 255] as $field => $maxLength) {
            $value = $record[$field] ?? null;
            if ($value !== null && (! is_string($value) || mb_strlen($value) > $maxLength)) {
                throw new RuntimeException("分校区第 {$line} 条记录的 {$field} 字段无效。");
            }
        }
    }
}
