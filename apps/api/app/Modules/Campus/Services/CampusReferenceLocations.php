<?php

namespace App\Modules\Campus\Services;

use App\Modules\Campus\Models\Campus;
use RuntimeException;

class CampusReferenceLocations
{
    /** @var array<string, array<string,mixed>>|null */
    private ?array $schools = null;

    /** @return array<int, array{name:string,address:string,district:string,latitude:float,longitude:float}> */
    public function forCampus(Campus $campus): array
    {
        if (! filled($campus->official_school_code)) {
            return [];
        }
        $item = $this->schools()[$campus->official_school_code ?? ''] ?? null;
        if ($item === null || $campus->catalog_status === 'unlisted') {
            return [];
        }
        if ($item['name'] === $campus->name && $item['province'] === $campus->province
            && $item['city'] === $campus->city) {
            return $item['points'];
        }

        return $this->branchPoints($campus, $item);
    }

    /**
     * 分校区（如「南昌大学（青山湖校区）」）与母体学校同名不同址，
     * 只接受名称中的校区后缀与参考点完全一致、且地址属于该校区所在城市的 POI。
     * 不做模糊匹配，缺参考点的分校区仍回落到同城候选。
     *
     * @param  array<string,mixed>  $item
     * @return array<int, array{name:string,address:string,district:string,latitude:float,longitude:float}>
     */
    private function branchPoints(Campus $campus, array $item): array
    {
        if ($item['province'] !== $campus->province) {
            return [];
        }

        $school = self::normalizeName($item['name']);
        $name = self::normalizeName($campus->name);
        if (! str_starts_with($name, $school.'(') || ! str_ends_with($name, ')')) {
            return [];
        }

        $label = str_replace(' ', '', substr($name, strlen($school) + 1, -1));
        if ($label === '') {
            return [];
        }

        $city = trim(str_replace('市', '', (string) $campus->city));
        $points = [];
        foreach ($item['points'] as $point) {
            $pointName = self::normalizeName($point['name']);
            if ($pointName !== $name && $pointName !== $school.'('.$label.')') {
                continue;
            }
            if ($city !== '' && ! str_contains((string) $point['address'], $city)) {
                continue;
            }
            $points[] = $point;
        }

        return $points;
    }

    private static function normalizeName(string $value): string
    {
        return str_replace(['（', '）', ' '], ['(', ')', ''], trim($value));
    }

    /** @return array<string,array<string,mixed>> */
    private function schools(): array
    {
        if ($this->schools !== null) {
            return $this->schools;
        }
        $contents = file_get_contents(database_path('data/campus_reference_locations.json'));
        $payload = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
        if (($payload['metadata']['version'] ?? null) !== 1
            || ($payload['metadata']['coordinate_system'] ?? null) !== 'WGS84'
            || ! is_array($payload['items'] ?? null)
            || count($payload['items']) !== ($payload['metadata']['school_count'] ?? null)) {
            throw new RuntimeException('学校参考坐标数据结构无效。');
        }
        $schools = [];
        foreach ($payload['items'] as $item) {
            $code = $item['official_school_code'] ?? '';
            if (! is_string($code) || ! preg_match('/^\d{10}$/D', $code) || isset($schools[$code])
                || ! is_string($item['name'] ?? null) || ! is_string($item['province'] ?? null)
                || ! array_key_exists('city', $item) || ! is_array($item['points'] ?? null) || $item['points'] === []) {
                throw new RuntimeException('学校参考坐标包含无效或重复的学校。');
            }
            foreach ($item['points'] as $point) {
                if (! is_numeric($point['latitude'] ?? null) || $point['latitude'] < 18 || $point['latitude'] > 54
                    || ! is_numeric($point['longitude'] ?? null) || $point['longitude'] < 73 || $point['longitude'] > 135
                    || ! is_string($point['name'] ?? null) || ! is_string($point['address'] ?? null)
                    || ! is_string($point['district'] ?? null)) {
                    throw new RuntimeException('学校参考坐标包含无效校址。');
                }
            }
            $schools[$code] = $item;
        }

        return $this->schools = $schools;
    }
}
