<?php

namespace App\Modules\CardKey\Services;

use Illuminate\Support\Facades\Crypt;

/**
 * 卡密内容加密、去重指纹与脱敏展示。
 */
class CardKeyCipher
{
    /** @param array<string,string> $fields */
    public function encrypt(array $fields): string
    {
        return Crypt::encryptString(json_encode($fields, JSON_UNESCAPED_UNICODE));
    }

    /** @return array<string,string> */
    public function decrypt(string $payload): array
    {
        try {
            $decoded = json_decode(Crypt::decryptString($payload), true);
        } catch (\Throwable) {
            return [];
        }
        if (! is_array($decoded)) {
            return [];
        }

        return array_map(static fn (mixed $value): string => trim((string) $value), $decoded);
    }

    /** @param array<string,string> $fields */
    public function fingerprint(array $fields): string
    {
        $normalized = array_map(static fn (mixed $value): string => trim((string) $value), $fields);

        return hash('sha256', json_encode($normalized, JSON_UNESCAPED_UNICODE));
    }

    /** 后台与列表默认脱敏展示：保留首尾字符，中间以 * 代替。 */
    public function mask(string $value): string
    {
        $value = trim($value);
        $length = mb_strlen($value);
        if ($length === 0) {
            return '';
        }
        if ($length <= 2) {
            return str_repeat('*', $length);
        }
        if ($length <= 4) {
            return mb_substr($value, 0, 1).str_repeat('*', $length - 2).mb_substr($value, -1);
        }

        return mb_substr($value, 0, 2).'****'.mb_substr($value, -2);
    }

    /**
     * 列表预览：首个字段脱敏 + 其余字段数量，避免整条卡密出现在列表页。
     *
     * @param  array<string,string>  $fields
     */
    public function preview(array $fields): string
    {
        $first = reset($fields);
        if ($first === false || $first === '') {
            return '';
        }
        $extra = count($fields) - 1;

        return $this->mask((string) $first).($extra > 0 ? ' 等'.$extra.'项' : '');
    }
}
