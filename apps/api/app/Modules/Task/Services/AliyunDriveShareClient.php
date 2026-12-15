<?php

namespace App\Modules\Task\Services;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * 阿里云盘分享链接读取（门头/菜单/收银等素材图片）。
 *
 * 说明：阿里云盘没有面向第三方的稳定匿名下载接口，这里复用其网页版分享接口；
 * 一旦遇到风控、限速、链接失效或提取码错误，会抛出可读的中文错误并提示改用
 * 压缩包或批量上传，避免整个分析流程卡死。
 */
class AliyunDriveShareClient
{
    public const API_BASE = 'https://api.alipan.com';

    /** 登录态接口走 aliyundrive 主机（实测 v4/batch 只在该主机可用）。 */
    private const AUTH_API_BASE = 'https://api.aliyundrive.com';

    /** 转存：POST /adrive/v4/batch，requests[0].url = /file/copy（2026-12 抓包实测）。 */
    private const SAVE_SHARE_PATH = '/adrive/v4/batch';

    private const DOWNLOAD_URL_PATH = '/v2/file/get_download_url';

    private const TRASH_PATH = '/v2/recyclebin/trash';

    public function __construct(private readonly AliyunDriveAccountService $accounts) {}

    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'bmp'];

    private const MAX_FOLDERS = 60;

    private const MAX_IMAGE_BYTES = 20971520;

    /** 分片下载的最大并发连接数：实测单连接约 128KB/s，并发越高越接近链路带宽上限。 */
    private const MAX_DOWNLOAD_CONNECTIONS = 16;

    /**
     * 超过该大小的文件才走分片并发下载，小图单连接即可。
     * 注意片数是 min(MAX_DOWNLOAD_CONNECTIONS, size/本值) 决定的：
     * 2MB 时 12MB 图只切 6 片，把上限压住；降到 1MB 才能真的用满 12~16 路。
     */
    private const CHUNK_DOWNLOAD_MIN_BYTES = 1048576;

    /** @return array<int,array{name:string,path:string}> */
    public function fetchImages(string $shareUrl, ?string $code, int $limit): array
    {
        $runStart = MaterialAnalysisTiming::runStart(['share_url' => $shareUrl, 'limit' => $limit]);

        $step = microtime(true);
        $shareId = $this->extractShareId($shareUrl);
        MaterialAnalysisTiming::mark('01 解析分享ID', $step, ['share_id' => $shareId]);
        if ($shareId === null) {
            throw ValidationException::withMessages(['source_url' => ['只支持阿里云盘分享链接，形如 https://www.alipan.com/s/xxxxxx。']]);
        }

        $step = microtime(true);
        $shareToken = $this->shareToken($shareId, $code);
        MaterialAnalysisTiming::mark('02 获取分享凭证', $step);

        $step = microtime(true);
        $items = $this->collectImageItems($shareId, $shareToken, $limit);
        MaterialAnalysisTiming::mark('03 目录扫描汇总', $step, ['images' => count($items)]);
        if ($items === []) {
            throw ValidationException::withMessages(['source_url' => ['该分享里没有找到可用的图片（支持 JPG / PNG / WebP），请确认文件夹内容后改用压缩包上传。']]);
        }

        // 先走匿名下载；该通道已被阿里云盘关闭时，用已授权的个人账号转存下载。
        $step = microtime(true);
        $files = $this->downloadAnonymous($items, $shareId, $shareToken, $limit);
        MaterialAnalysisTiming::mark('04 匿名下载汇总', $step, ['success' => count($files), 'total' => count($items)]);
        if ($files === [] && $this->accounts->connected()) {
            $step = microtime(true);
            $files = $this->downloadViaAccount($items, $shareId, $shareToken, $limit);
            MaterialAnalysisTiming::mark('05 登录态下载汇总', $step, ['success' => count($files)]);
        }
        if ($files === []) {
            $hint = $this->accounts->connected()
                ? '登录态转存下载也未成功（token 可能过期或接口变动），请重新绑定网盘账号，或改用 ZIP / 批量上传。'
                : '阿里云盘已关闭未登录的下载接口。可在后台「网盘账号」绑定一个阿里云盘账号后重试，或改用 ZIP / 批量上传。';

            throw ValidationException::withMessages(['source_url' => ['分享目录读取成功（检测到 '.count($items).' 张图片），但未能取到原图：'.$hint]]);
        }

        MaterialAnalysisTiming::mark('06 网盘抓取汇总', $runStart, ['files' => count($files)]);

        // DEBUG: 列出所有文件的 name 和 path_exists
        MaterialAnalysisTiming::mark('06 抓取文件清单', microtime(true), array_map(
            fn (array $f): array => ['name' => $f['name'] ?? null, 'path' => $f['path'] ?? null, 'exists' => isset($f['path']) && is_file($f['path'])],
            $files,
        ));

        return $files;
    }

    /** @return array<int,array<string,mixed>> */
    private function collectImageItems(string $shareId, string $shareToken, int $limit): array
    {
        $collected = [];
        $visited = 0;
        $queue = ['root'];
        while ($queue !== [] && $visited < self::MAX_FOLDERS && count($collected) < $limit) {
            $parentId = array_shift($queue);
            $visited++;
            $listStart = microtime(true);
            $listed = $this->listFolder($shareId, $shareToken, $parentId);
            MaterialAnalysisTiming::mark('03 列目录', $listStart, ['parent' => $parentId, 'items' => count($listed)]);
            foreach ($listed as $item) {
                if (($item['type'] ?? '') === 'folder') {
                    if (isset($item['file_id'])) {
                        $queue[] = (string) $item['file_id'];
                    }

                    continue;
                }
                $name = (string) ($item['name'] ?? '');
                if (! $this->isImage($name) || ! isset($item['file_id'])) {
                    continue;
                }
                if ((int) ($item['size'] ?? 0) > self::MAX_IMAGE_BYTES) {
                    continue;
                }
                $collected[] = $item;
                if (count($collected) >= $limit) {
                    break;
                }
            }
        }

        return $collected;
    }

    /** @param array<int,array<string,mixed>> $items @return array<int,array{name:string,path:string}> */
    private function downloadAnonymous(array $items, string $shareId, string $shareToken, int $limit): array
    {
        $files = [];
        foreach ($items as $item) {
            $itemStart = microtime(true);
            $path = $this->download((string) $item['file_id'], $shareId, $shareToken, (string) ($item['download_url'] ?? ''), isset($item['size']) ? (int) $item['size'] : null);
            MaterialAnalysisTiming::mark('04 匿名单张', $itemStart, ['name' => $item['name'] ?? null, 'ok' => $path !== null]);
            if ($path === null) {
                continue;
            }
            $files[] = ['name' => (string) $item['name'], 'path' => $path];
            if (count($files) >= $limit) {
                break;
            }
        }

        return $files;
    }

    /**
     * 登录态方案：分享文件转存到授权账号 → 取下载地址 → 下载 → 删除中转副本。
     *
     * @param  array<int,array<string,mixed>>  $items
     * @return array<int,array{name:string,path:string}>
     */
    private function downloadViaAccount(array $items, string $shareId, string $shareToken, int $limit): array
    {
        $driveId = $this->accounts->driveId();
        if ($driveId === null) {
            return [];
        }

        $files = [];
        foreach ($items as $item) {
            $itemStart = microtime(true);
            $savedId = null;
            try {
                $step = microtime(true);
                $token = $this->accounts->accessToken();
                MaterialAnalysisTiming::mark('05 取授权token', $step, ['name' => $item['name'] ?? null]);
                if ($token === null) {
                    return $files;
                }
                $step = microtime(true);
                $saved = $this->authRequest(self::SAVE_SHARE_PATH, $token, [
                    'requests' => [[
                        'id' => '0', 'method' => 'POST', 'url' => '/file/copy',
                        'headers' => ['Content-Type' => 'application/json'],
                        'body' => [
                            'file_id' => (string) $item['file_id'],
                            'share_id' => $shareId,
                            'to_drive_id' => $driveId,
                            'to_parent_file_id' => 'root',
                            'auto_rename' => true,
                        ],
                    ]],
                    'resource' => 'file',
                ], ['x-share-token' => $shareToken]);
                $savedId = (string) ($saved->json('responses.0.body.file_id') ?? $saved->json('responses.0.body.new_file_id') ?? '');
                MaterialAnalysisTiming::mark('05 转存', $step, ['name' => $item['name'] ?? null, 'status' => $saved->status(), 'ok' => $savedId !== '']);
                if (! $saved->successful() || $savedId === '') {
                    Log::warning('阿里云盘转存失败', ['name' => $item['name'] ?? null, 'status' => $saved->status(), 'body' => mb_substr($saved->body(), 0, 200)]);

                    continue;
                }

                $step = microtime(true);
                $download = $this->authRequest(self::DOWNLOAD_URL_PATH, $token, [
                    'drive_id' => $driveId,
                    'file_id' => $savedId,
                ]);
                $url = trim((string) ($download->json('url') ?? ''));
                MaterialAnalysisTiming::mark('05 取下载地址', $step, ['status' => $download->status(), 'has_url' => $url !== '']);
                if (! $download->successful() || $url === '' || ! $this->allowedDownloadHost($url)) {
                    continue;
                }
                $step = microtime(true);
                $path = $this->fetchToFile($url, isset($item['size']) ? (int) $item['size'] : null);
                MaterialAnalysisTiming::mark('05 下载原图', $step, ['name' => $item['name'] ?? null, 'bytes' => $path === null ? 0 : (int) @filesize($path)]);
                if ($path !== null) {
                    $files[] = ['name' => (string) $item['name'], 'path' => $path];
                }
            } catch (Throwable $exception) {
                // 单张失败不阻断整批，记录原因便于排查限频/权限问题。
                Log::warning('阿里云盘登录态下载异常', ['name' => $item['name'] ?? null, 'error' => mb_substr($exception->getMessage(), 0, 200)]);

                continue;
            } finally {
                if ($savedId !== null && $savedId !== '') {
                    $step = microtime(true);
                    $this->trashQuietly($driveId, $savedId);
                    MaterialAnalysisTiming::mark('05 删中转副本', $step);
                }
                MaterialAnalysisTiming::mark('05 单张合计', $itemStart, ['name' => $item['name'] ?? null]);
                // Http::pool 的 Guzzle Promise 会成环持有响应体，自动 GC 触发不及时会导致逐张累积到内存上限。
                gc_collect_cycles();
            }
            if (count($files) >= $limit) {
                break;
            }
        }

        return $files;
    }

    private function trashQuietly(string $driveId, string $fileId): void
    {
        try {
            $token = $this->accounts->accessToken();
            if ($token !== null) {
                $this->authRequest(self::TRASH_PATH, $token, ['drive_id' => $driveId, 'file_id' => $fileId]);
            }
        } catch (Throwable) {
            // 清理失败只留一个中转文件，不影响导入结果。
        }
    }

    /** @param array<string,mixed> $payload @param array<string,string> $extraHeaders */
    private function authRequest(string $path, string $token, array $payload, array $extraHeaders = []): Response
    {
        return Http::withToken($token)->withHeaders([
            'Referer' => 'https://www.alipan.com/',
            'Origin' => 'https://www.alipan.com',
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
            ...$extraHeaders,
        ])->acceptJson()->connectTimeout(5)->timeout(20)->post(self::AUTH_API_BASE.$path, $payload);
    }

    public function extractShareId(string $url): ?string
    {
        if (preg_match('#^https?://(?:www\.)?(?:alipan\.com|aliyundrive\.com)/s/([A-Za-z0-9]{6,32})#i', trim($url), $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }

    private function shareToken(string $shareId, ?string $code): string
    {
        $response = $this->request('/v2/share_link/get_share_token', [
            'share_id' => $shareId,
            'share_pwd' => trim((string) $code),
        ]);
        $token = trim((string) ($response->json('share_token') ?? ''));
        if (! $response->successful() || $token === '') {
            throw $this->failure('获取分享凭证', $response, '链接可能已失效、提取码错误或接口被风控');
        }

        return $token;
    }

    /** @return array<int,array<string,mixed>> */
    private function listFolder(string $shareId, string $shareToken, string $parentFileId): array
    {
        // 实测（2026-12）：share_token 必须放在 x-share-token 请求头，放在 body 会返回 401。
        $response = $this->request('/adrive/v3/file/list', [
            'share_id' => $shareId,
            'parent_file_id' => $parentFileId,
            'limit' => 100,
            'order_by' => 'name',
            'order_direction' => 'ASC',
            'fields' => '*',
        ], ['x-share-token' => $shareToken]);
        if (! $response->successful()) {
            throw $this->failure('读取分享目录', $response, '目录读取失败，请检查分享权限');
        }

        $items = $response->json('items');

        return is_array($items) ? $items : [];
    }

    private function download(string $fileId, string $shareId, string $shareToken, string $directUrl = '', ?int $size = null): ?string
    {
        // 列表里若带 download_url 则优先直连；否则走旧的分享下载接口（目前已对匿名请求关闭）。
        if ($directUrl !== '' && $this->allowedDownloadHost($directUrl)) {
            $step = microtime(true);
            $path = $this->fetchToFile($directUrl, $size);
            MaterialAnalysisTiming::mark('04 直连下载', $step, ['bytes' => $path === null ? 0 : (int) @filesize($path)]);

            return $path;
        }
        $step = microtime(true);
        $response = $this->request('/v2/file/get_share_link_download_url', [
            'share_id' => $shareId,
            'file_id' => $fileId,
            'expire_sec' => 900,
        ], ['x-share-token' => $shareToken]);
        $url = trim((string) ($response->json('url') ?? ''));
        MaterialAnalysisTiming::mark('04 取匿名下载地址', $step, ['status' => $response->status(), 'has_url' => $url !== '']);
        if (! $response->successful() || $url === '' || ! $this->allowedDownloadHost($url)) {
            return null;
        }

        $step = microtime(true);
        $path = $this->fetchToFile($url, $size);
        MaterialAnalysisTiming::mark('04 匿名下载原图', $step, ['bytes' => $path === null ? 0 : (int) @filesize($path)]);

        return $path;
    }

    /**
     * 把远程原图落到临时文件，避免整批图片同时驻留内存（22 张 × 10MB 会直接打爆 128MB）。
     *
     * 阿里云盘 CDN 对单条连接限速约 128KB/s，10MB 原图单连接要约 80 秒，会超过 60 秒超时；
     * 已知文件大小时按 1MB 切片并发下载，把单连接限速摊到多条连接上（实测 8 路约 1MB/s）。
     *
     * @return string|null 临时文件绝对路径，调用方负责在入库后删除
     */
    private function fetchToFile(string $url, ?int $size): ?string
    {
        if ($size !== null && $size > self::CHUNK_DOWNLOAD_MIN_BYTES && $size <= self::MAX_IMAGE_BYTES) {
            $path = $this->fetchChunkedToFile($url, $size);
            if ($path !== null) {
                return $path;
            }
        }

        return $this->fetchSingleToFile($url);
    }

    private function fetchSingleToFile(string $url): ?string
    {
        $path = tempnam(sys_get_temp_dir(), 'material-download-');
        if ($path === false) {
            return null;
        }

        $startedAt = microtime(true);
        try {
            // 实测：OSS 签名包含 x-oss-additional-headers，不带 Referer 会返回 400 AuthorizationArgumentError。
            // sink 让 Guzzle 直接写盘，不再把整张图读进内存。
            $file = Http::withHeaders(['Referer' => 'https://www.alipan.com/'])
                ->withOptions(['sink' => $path])
                ->connectTimeout(5)->timeout(180)->get($url);
        } catch (Throwable) {
            @unlink($path);

            return null;
        }

        // Http::fake 等模拟环境不会真正落盘，用响应体兜底，保证测试与真实链路行为一致。
        if ((int) @filesize($path) === 0 && $file->body() !== '') {
            @file_put_contents($path, $file->body());
        }
        clearstatcache(true, $path);

        $bytes = (int) @filesize($path);
        if (! $file->successful() || $bytes === 0 || $bytes > self::MAX_IMAGE_BYTES) {
            @unlink($path);

            return null;
        }

        MaterialAnalysisTiming::mark('05 单连接下载', $startedAt, ['bytes' => $bytes, 'speed_kbps' => (int) round($bytes / 1024 / max(0.001, microtime(true) - $startedAt))]);

        return $path;
    }

    private function fetchChunkedToFile(string $url, int $size): ?string
    {
        $path = tempnam(sys_get_temp_dir(), 'material-download-');
        if ($path === false) {
            return null;
        }

        $startedAt = microtime(true);
        $chunkCount = min(self::MAX_DOWNLOAD_CONNECTIONS, max(2, (int) ceil($size / self::CHUNK_DOWNLOAD_MIN_BYTES)));
        $chunkSize = (int) ceil($size / $chunkCount);
        $ranges = [];
        for ($index = 0; $index < $chunkCount; $index++) {
            $from = $index * $chunkSize;
            if ($from >= $size) {
                break;
            }
            $ranges[] = [$from, min($size - 1, $from + $chunkSize - 1)];
        }

        // 每个 chunk 写独立临时文件，避免并发响应乱序导致拼接错位。
        $chunkFiles = [];
        foreach ($ranges as $index => $range) {
            $chunkPath = tempnam(sys_get_temp_dir(), 'material-chunk-'.$index.'-');
            $chunkFiles[$index] = $chunkPath;
        }

        try {
            $responses = Http::pool(fn (Pool $pool) => array_map(
                static fn (array $range) => $pool->withHeaders([
                    'Referer' => 'https://www.alipan.com/',
                    'Range' => 'bytes='.$range[0].'-'.$range[1],
                ])->connectTimeout(10)->timeout(90)->get($url),
                $ranges,
            ));
        } catch (Throwable) {
            $responses = [];
        }

        $ok = true;
        foreach ($chunkFiles as $index => $chunkPath) {
            $response = $responses[$index] ?? null;
            if (! $response instanceof Response || ! $response->successful()) {
                $ok = false;

                break;
            }
            $body = $response->body();
            if ($body === '') {
                $ok = false;

                break;
            }
            if (@file_put_contents($chunkPath, $body, LOCK_EX) === false) {
                $ok = false;

                break;
            }
            unset($responses[$index], $body);
        }
        unset($responses);
        gc_collect_cycles();

        if (! $ok) {
            foreach ($chunkFiles as $chunkPath) {
                @unlink($chunkPath);
            }
            @unlink($path);

            return null;
        }

        // 按 chunk 序号严格顺序拼接，不再依赖 Http::pool 返回数组的隐式顺序。
        $handle = fopen($path, 'wb');
        if ($handle === false) {
            foreach ($chunkFiles as $chunkPath) {
                @unlink($chunkPath);
            }
            @unlink($path);

            return null;
        }
        $written = 0;
        foreach ($chunkFiles as $chunkPath) {
            $chunkBytes = (string) @file_get_contents($chunkPath);
            if ($chunkBytes === '') {
                $written = -1;

                break;
            }
            $written += (int) fwrite($handle, $chunkBytes);
            @unlink($chunkPath);
        }
        fclose($handle);
        clearstatcache(true, $path);

        if ($written !== $size) {
            @unlink($path);

            return null;
        }

        // 验证拼接后的文件头是否为合法 JPEG/PNG magic bytes。
        $head = (string) @file_get_contents($path, false, null, 0, 12);
        $validMagic = str_starts_with($head, "\xFF\xD8\xFF")  // JPEG
            || str_starts_with($head, "\x89PNG")               // PNG
            || str_starts_with($head, 'RIFF')                  // WebP
            || str_starts_with($head, 'GIF8');                 // GIF (防护)
        if (! $validMagic) {
            @unlink($path);
            MaterialAnalysisTiming::mark('05 分片乱码', microtime(true), ['size' => $size, 'head_hex' => bin2hex($head)]);

            return null;
        }

        $elapsed = max(0.001, microtime(true) - $startedAt);
        MaterialAnalysisTiming::mark('05 分片并行下载', $startedAt, [
            'size' => $size,
            'connections' => count($ranges),
            'speed_kbps' => (int) round($size / 1024 / $elapsed),
        ]);

        return $path;
    }

    /** @param array<string,mixed> $payload @param array<string,string> $extraHeaders */
    private function request(string $path, array $payload, array $extraHeaders = []): Response
    {
        try {
            return Http::withHeaders([
                'Referer' => 'https://www.alipan.com/',
                'Origin' => 'https://www.alipan.com',
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
                ...$extraHeaders,
            ])->acceptJson()->connectTimeout(5)->timeout(20)->post(self::API_BASE.$path, $payload);
        } catch (Throwable $exception) {
            throw ValidationException::withMessages(['source_url' => ['无法连接阿里云盘接口：'.mb_substr($exception->getMessage(), 0, 120).'，请改用压缩包或批量上传。']]);
        }
    }

    private function failure(string $action, Response $response, string $hint): ValidationException
    {
        return ValidationException::withMessages([
            'source_url' => ["阿里云盘{$action}失败（HTTP {$response->status()}）：{$hint}。请改用压缩包或批量上传图片。"],
        ]);
    }

    private function isImage(string $name): bool
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return in_array($extension, self::IMAGE_EXTENSIONS, true);
    }

    private function allowedDownloadHost(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            return false;
        }
        foreach (['aliyundrive.com', 'alipan.com', 'aliyuncs.com', 'aliyundrive.net'] as $suffix) {
            if ($host === $suffix || str_ends_with($host, '.'.$suffix)) {
                return true;
            }
        }

        return false;
    }
}
