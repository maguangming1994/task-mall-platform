<?php

namespace App\Modules\Task\Services;

use App\Modules\Task\Exceptions\PublicDataProviderException;
use App\Modules\Task\Support\PublicDataMetric;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class XiaohongshuPublicDataCollector
{
    private const LONG_HOSTS = ['xiaohongshu.com', 'www.xiaohongshu.com'];

    private const SHORT_HOSTS = ['xhslink.com', 'www.xhslink.com'];

    public function enabled(): bool
    {
        return (bool) config('services.task_public_data.collector.enabled', false);
    }

    public function validateSubmissionUrl(string $url): void
    {
        try {
            $parts = $this->supportedParts($url);
            if (in_array($parts['host'], self::LONG_HOSTS, true) && $this->noteId($url) === null) {
                throw new PublicDataProviderException('小红书长链接中未找到有效的 24 位笔记 ID。');
            }
            if (in_array($parts['host'], self::SHORT_HOSTS, true) && trim((string) ($parts['path'] ?? ''), '/') === '') {
                throw new PublicDataProviderException('小红书短链接缺少跳转路径。');
            }
        } catch (PublicDataProviderException $exception) {
            throw ValidationException::withMessages(['public_data.url' => [$exception->getMessage()]]);
        }
    }

    /** @return array{normalized_url:string,note_id:string,metrics:array<string,int>,raw_metrics:array<string,mixed>} */
    public function collect(string $originalUrl): array
    {
        [$url, $html] = $this->fetchPublicPage($originalUrl);
        $noteId = $this->noteId($url) ?? $this->noteIdFromHtml($html);
        if ($noteId === null) {
            throw new PublicDataProviderException('跳转后仍未识别到小红书笔记 ID。');
        }
        [$metrics, $rawMetrics] = $this->metricsFromHtml($html, $noteId);
        if ($metrics === []) {
            throw new PublicDataProviderException('公开页面未提供可识别的互动数据，请使用截图来源人工核验。');
        }

        return [
            'normalized_url' => $this->normalizedUrl($url, $noteId),
            'note_id' => $noteId,
            'metrics' => $metrics,
            'raw_metrics' => $rawMetrics,
        ];
    }

    /** @return array{0:string,1:string} */
    private function fetchPublicPage(string $url): array
    {
        $current = $url;
        $maxRedirects = max(0, min(8, (int) config('services.task_public_data.collector.max_redirects', 4)));
        for ($redirect = 0; $redirect <= $maxRedirects; $redirect++) {
            $this->supportedParts($current);
            $response = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml',
            ])->accept('text/html')
                ->connectTimeout(5)
                ->timeout((int) config('services.task_public_data.collector.timeout_seconds', 15))
                ->withoutRedirecting()
                ->get($current);
            if ($response->redirect()) {
                $location = $response->header('Location');
                if ($location === '') {
                    throw new PublicDataProviderException('短链接跳转缺少目标地址。');
                }
                $current = $this->absoluteUrl($location, $current);

                continue;
            }
            if (! $response->successful()) {
                throw new PublicDataProviderException('公开页面访问失败（HTTP '.$response->status().'）。');
            }

            return [$current, $response->body()];
        }

        throw new PublicDataProviderException('短链接跳转次数超过安全上限。');
    }

    /** @return array<string,mixed> */
    private function supportedParts(string $url): array
    {
        $parts = parse_url(trim($url));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $port = $parts['port'] ?? null;
        if ($scheme !== 'https' || ! in_array($host, [...self::LONG_HOSTS, ...self::SHORT_HOSTS], true)
            || isset($parts['user']) || isset($parts['pass']) || ($port !== null && $port !== 443)) {
            throw new PublicDataProviderException('仅支持小红书 xiaohongshu.com 长链接或 xhslink.com 短链接（HTTPS）。');
        }
        $parts['host'] = $host;

        return $parts;
    }

    private function noteId(string $url): ?string
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?? '');
        if (preg_match('~/(?:explore|discovery/item)/([a-zA-Z0-9]{24})(?:/|$)~', $path, $matches)) {
            return strtolower($matches[1]);
        }

        return null;
    }

    private function noteIdFromHtml(string $html): ?string
    {
        if (preg_match('~(?:explore|discovery/item)/([a-zA-Z0-9]{24})~', $html, $matches)) {
            return strtolower($matches[1]);
        }

        return null;
    }

    private function normalizedUrl(string $url, string $noteId): string
    {
        parse_str((string) (parse_url($url, PHP_URL_QUERY) ?? ''), $query);
        $kept = array_intersect_key($query, array_flip(['xsec_token', 'xsec_source']));

        return 'https://www.xiaohongshu.com/explore/'.$noteId.($kept === [] ? '' : '?'.http_build_query($kept));
    }

    /** @return array{0:array<string,int>,1:array<string,mixed>} */
    private function metricsFromHtml(string $html, string $noteId): array
    {
        if (! preg_match('~window\.__INITIAL_STATE__\s*=\s*(.*?)</script>~s', $html, $matches)) {
            return [[], []];
        }
        $json = preg_replace('~\bundefined\b~', 'null', trim($matches[1])) ?? '';
        $json = rtrim(trim($json), ';');
        $state = json_decode($json, true);
        if (! is_array($state)) {
            return [[], []];
        }
        $detail = data_get($state, 'note.noteDetailMap.'.$noteId.'.note')
            ?? data_get($state, 'noteDetailMap.'.$noteId.'.note')
            ?? data_get($state, 'note.noteDetailMap.'.$noteId)
            ?? data_get($state, 'noteDetailMap.'.$noteId);
        $interact = is_array($detail) ? ($detail['interactInfo'] ?? []) : [];
        if (! is_array($interact)) {
            return [[], []];
        }
        $fields = [
            'like' => ['likedCount', 'likeCount'], 'comment' => ['commentCount'],
            'collect' => ['collectedCount', 'collectCount'], 'share' => ['sharedCount', 'shareCount'],
            'play' => ['playCount'], 'view' => ['viewCount'],
        ];
        $raw = [];
        foreach ($fields as $metric => $keys) {
            foreach ($keys as $key) {
                if (array_key_exists($key, $interact) && $interact[$key] !== null && $interact[$key] !== '') {
                    $raw[$metric] = $interact[$key];
                    break;
                }
            }
        }

        return [PublicDataMetric::normalize($raw), $raw];
    }

    private function absoluteUrl(string $location, string $current): string
    {
        if (str_starts_with($location, '//')) {
            return 'https:'.$location;
        }
        if (parse_url($location, PHP_URL_SCHEME) !== null) {
            return $location;
        }
        $parts = $this->supportedParts($current);
        $origin = 'https://'.$parts['host'];
        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }
        $base = dirname((string) ($parts['path'] ?? '/'));

        return $origin.rtrim(str_replace(DIRECTORY_SEPARATOR, '/', $base), '/').'/'.$location;
    }
}
