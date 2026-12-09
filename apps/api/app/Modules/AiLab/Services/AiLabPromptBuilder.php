<?php

namespace App\Modules\AiLab\Services;

use App\Modules\AiLab\Exceptions\AiLabException;
use App\Modules\AiLab\Support\AiLabErrorCode;

class AiLabPromptBuilder
{
    private const BLOCKED_TERMS = [
        '加微信', '微信号', '代写', '刷单', '刷好评', '校园贷', '贷款',
        '赌博', '博彩', '返现', '日结', '包过', '最便宜', '第一', '国家级',
    ];

    /** @param array<string, mixed> $variables */
    public function render(string $template, array $variables): string
    {
        $replacements = [];
        foreach ($variables as $key => $value) {
            if (is_scalar($value)) {
                $replacements['{'.$key.'}'] = (string) $value;
            }
        }

        $rendered = strtr($template, $replacements);
        $rendered = trim(preg_replace('/\s+/u', ' ', $rendered) ?? $rendered);

        $max = (int) config('services.ai_lab.limits.max_prompt_chars', 1500);
        if (mb_strlen($rendered) > $max) {
            $rendered = mb_substr($rendered, 0, $max);
        }

        return $rendered;
    }

    /** @return list<string> 命中的本地敏感词 */
    public function scan(string $text): array
    {
        $hits = [];
        foreach (self::BLOCKED_TERMS as $term) {
            if ($term !== '' && mb_stripos($text, $term) !== false) {
                $hits[] = $term;
            }
        }

        return $hits;
    }

    public function assertSafeInput(string $text): void
    {
        $hits = $this->scan($text);
        if ($hits !== []) {
            throw new AiLabException(
                AiLabErrorCode::CONTENT_BLOCKED,
                '输入包含暂不支持的表述：'.implode('、', $hits),
                422,
                ['hits' => $hits],
            );
        }
    }
}
