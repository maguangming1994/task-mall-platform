<?php

namespace App\Modules\AiLab\Services;

use App\Modules\AiLab\Exceptions\AiLabException;
use App\Modules\AiLab\Models\AiLabReferenceSource;
use App\Modules\AiLab\Support\AiLabErrorCode;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class AiLabReplicaSourceService
{
    /** @return array{platform: string, video_id: string} */
    public function detect(string $url): array
    {
        $parts = parse_url(trim($url));
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $host = preg_replace('/^www\./i', '', $host) ?? $host;

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new AiLabException(AiLabErrorCode::LINK_INVALID, '链接格式不正确。', 422);
        }

        $platform = match (true) {
            $host === 'douyin.com', $host === 'v.douyin.com' => 'douyin',
            $host === 'kuaishou.com', $host === 'v.kuaishou.com' => 'kuaishou',
            default => null,
        };

        if ($platform === null) {
            throw new AiLabException(AiLabErrorCode::LINK_INVALID, '目前仅支持抖音和快手链接。', 422);
        }

        $videoId = $this->extractVideoId($platform, $url);
        if ($videoId === null && str_starts_with($host, 'v.')) {
            $url = $this->followShortLink($url);
            $videoId = $this->extractVideoId($platform, $url);
        }

        if ($videoId === null) {
            throw new AiLabException(AiLabErrorCode::LINK_INVALID, '无法识别视频 ID，请改用上传视频。', 422);
        }

        return ['platform' => $platform, 'video_id' => $videoId, 'url' => $url];
    }

    public function resolveLink(
        string $scopeType,
        int $scopeId,
        ?int $ownerUserId,
        ?int $storeId,
        string $url,
    ): AiLabReferenceSource {
        $detected = $this->detect($url);
        $metadata = $this->fetchMetadata($detected['platform'], $detected['video_id']);

        return AiLabReferenceSource::query()->create([
            'scope_type' => $scopeType,
            'scope_id' => $scopeId,
            'owner_user_id' => $ownerUserId,
            'store_id' => $storeId,
            'platform' => $detected['platform'],
            'source_url' => $detected['url'],
            'platform_video_id' => $detected['video_id'],
            'title' => $metadata['title'] ?? null,
            'author_name' => $metadata['author_name'] ?? null,
            'cover_url' => $metadata['cover_url'] ?? null,
            'duration_seconds' => $metadata['duration_seconds'] ?? null,
            'metadata_json' => $metadata,
            'media_status' => AiLabReferenceSource::STATUS_REQUIRES_UPLOAD,
            'fetch_status' => $metadata === null ? 'metadata_only' : 'metadata_ready',
        ]);
    }

    public function storeUpload(
        string $scopeType,
        int $scopeId,
        ?int $ownerUserId,
        ?int $storeId,
        UploadedFile $file,
    ): AiLabReferenceSource {
        $maxBytes = (int) config('services.ai_lab.replica.limits.max_bytes', 104_857_600);
        if ($file->getSize() > $maxBytes) {
            throw new AiLabException(AiLabErrorCode::INVALID_INPUT, '视频超过大小上限。', 422);
        }

        $mime = (string) $file->getMimeType();
        if (! in_array($mime, ['video/mp4', 'video/quicktime'], true)) {
            throw new AiLabException(AiLabErrorCode::INVALID_INPUT, '仅支持 MP4 或 MOV 视频。', 422);
        }

        $publicId = (string) Str::ulid();
        $extension = $mime === 'video/quicktime' ? 'mov' : 'mp4';
        $disk = (string) config('services.ai_lab.asset_disk', 'local');
        $path = sprintf('ai-lab/reference/%s/%d/%s.%s', $scopeType, $scopeId, $publicId, $extension);
        Storage::disk($disk)->put($path, $file->get());

        return AiLabReferenceSource::query()->create([
            'public_id' => $publicId,
            'scope_type' => $scopeType,
            'scope_id' => $scopeId,
            'owner_user_id' => $ownerUserId,
            'store_id' => $storeId,
            'platform' => 'upload',
            'title' => $file->getClientOriginalName(),
            'media_status' => AiLabReferenceSource::STATUS_READY,
            'storage_disk' => $disk,
            'storage_path' => $path,
            'mime_type' => $mime,
            'size_bytes' => (int) $file->getSize(),
            'rights_confirmed_at' => now(),
            'fetch_status' => 'ready',
        ]);
    }

    /** @return Collection<int, AiLabReferenceSource> */
    public function listForScope(string $scopeType, int $scopeId, int $limit = 20)
    {
        return AiLabReferenceSource::query()
            ->where('scope_type', $scopeType)
            ->where('scope_id', $scopeId)
            ->orderByDesc('id')
            ->limit(min(50, max(1, $limit)))
            ->get();
    }

    public function present(AiLabReferenceSource $source): array
    {
        return [
            'id' => $source->public_id,
            'platform' => $source->platform,
            'source_url' => $source->source_url,
            'platform_video_id' => $source->platform_video_id,
            'title' => $source->title,
            'author_name' => $source->author_name,
            'cover_url' => $source->cover_url,
            'duration_seconds' => $source->duration_seconds,
            'media_status' => $source->media_status,
            'fetch_status' => $source->fetch_status,
            'rights_confirmed' => $source->rights_confirmed_at !== null,
            'can_analyze' => $source->readyForAnalysis(),
            'created_at' => $source->created_at?->toIso8601String(),
        ];
    }

    private function extractVideoId(string $platform, string $url): ?string
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?? '');
        $query = (string) (parse_url($url, PHP_URL_QUERY) ?? '');

        if ($platform === 'douyin') {
            foreach (['~/video/(\d+)~', '~/note/(\d+)~', '~#/video/(\d+)~'] as $pattern) {
                if (preg_match($pattern, $path, $matches) === 1) {
                    return $matches[1];
                }
            }
            parse_str($query, $params);
            foreach (['modal_id', 'aweme_id'] as $key) {
                if (isset($params[$key]) && preg_match('/^\d+$/', (string) $params[$key]) === 1) {
                    return (string) $params[$key];
                }
            }

            return null;
        }

        if (preg_match('#/(?:short-video|fw/photo)/([A-Za-z0-9_-]+)#', $path, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    private function followShortLink(string $url): string
    {
        $current = $url;
        for ($i = 0; $i < 4; $i++) {
            try {
                $response = Http::timeout(8)->withoutRedirecting()->head($current);
            } catch (Throwable) {
                break;
            }

            $location = $response->header('Location');
            if ($response->status() < 300 || $response->status() >= 400 || $location === '') {
                break;
            }

            if (str_starts_with($location, '/')) {
                $parts = parse_url($current);
                $location = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').$location;
            }

            $host = strtolower((string) parse_url($location, PHP_URL_HOST));
            $host = preg_replace('/^www\./i', '', $host) ?? $host;
            if (! in_array($host, ['douyin.com', 'v.douyin.com', 'kuaishou.com', 'v.kuaishou.com'], true)) {
                break;
            }

            $current = $location;
        }

        return $current;
    }

    /** @return array<string, mixed>|null */
    private function fetchMetadata(string $platform, string $videoId): ?array
    {
        $base = (string) config("services.ai_lab.replica.platforms.{$platform}.api_base", '');
        $token = (string) config("services.ai_lab.replica.platforms.{$platform}.access_token", '');
        if ($base === '' || $token === '') {
            return null;
        }

        try {
            $response = Http::timeout(10)
                ->withToken($token)
                ->get(rtrim($base, '/').'/video/'.rawurlencode($videoId));
        } catch (Throwable) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $payload = $response->json();
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;
        if (! is_array($data)) {
            return null;
        }

        return [
            'title' => $data['title'] ?? $data['desc'] ?? null,
            'author_name' => $data['author_name'] ?? ($data['author']['name'] ?? ($data['author']['nickname'] ?? null)),
            'cover_url' => $data['cover_url'] ?? ($data['cover'] ?? null),
            'duration_seconds' => isset($data['duration_seconds'])
                ? (int) $data['duration_seconds']
                : (isset($data['duration']) ? (int) $data['duration'] : null),
        ];
    }
}
