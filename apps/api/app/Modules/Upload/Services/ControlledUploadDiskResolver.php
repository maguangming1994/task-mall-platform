<?php

namespace App\Modules\Upload\Services;

use App\Models\User;
use App\Modules\Media\Models\AgentMediaStorage;
use App\Modules\Media\Models\MediaStorageProvider;
use App\Modules\Media\Services\AgentMediaStorageResolver;
use App\Modules\Upload\Exceptions\UploadException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

class ControlledUploadDiskResolver
{
    /** 公共桶磁盘前缀，例如 public:tencent_cos。 */
    public const PUBLIC_PREFIX = 'public:';

    private const CLOUD_PROVIDERS = ['tencent_cos', 'qiniu_kodo'];

    public function activeDiskName(): string
    {
        $provider = MediaStorageProvider::query()
            ->where('active', true)
            ->where('enabled', true)
            ->first();

        if ($provider === null) {
            return $this->legacyDiskName();
        }

        if ($provider->provider === 'local') {
            return $this->legacyDiskName();
        }

        if (! in_array($provider->provider, self::CLOUD_PROVIDERS, true)) {
            throw new UploadException('UPLOAD_STORAGE_UNAVAILABLE', '当前启用的存储不支持受控私有上传。', 503);
        }

        $this->cloudConfiguration($provider);

        return $provider->provider;
    }

    public function disk(string $providerName): Filesystem
    {
        if ($this->isPublicDisk($providerName)) {
            return $this->publicDisk($this->publicDiskKey($providerName));
        }

        if (in_array($providerName, ['local', 's3'], true)) {
            return Storage::disk($providerName);
        }

        $agentId = AgentMediaStorage::parseDiskName($providerName);
        $agentStorage = $agentId === null ? null : AgentMediaStorage::query()->find($agentId);
        if ($agentStorage !== null) {
            return Storage::build($this->agentCloudConfiguration($agentStorage));
        }

        $provider = MediaStorageProvider::query()->where('provider', $providerName)->first();
        if ($provider === null || ! in_array($provider->provider, self::CLOUD_PROVIDERS, true)) {
            throw new UploadException('UPLOAD_STORAGE_UNAVAILABLE', '受控私有上传存储不存在。', 503);
        }

        return Storage::build($this->cloudConfiguration($provider));
    }

    public function diskNameForUser(User $user): string
    {
        $agentStorage = app(AgentMediaStorageResolver::class)->forCampus($user->campus_id);
        if ($agentStorage !== null) {
            return $agentStorage->diskName();
        }

        return $this->activeDiskName();
    }

    /**
     * 帖子图片/视频写入公共桶，由 CDN 直链交付；其余用途继续使用私有桶。
     */
    public function diskNameForPurpose(User $user, string $purpose): string
    {
        if ($purpose !== 'community') {
            return $this->diskNameForUser($user);
        }

        $agentStorage = app(AgentMediaStorageResolver::class)->forCampus($user->campus_id);
        if ($agentStorage !== null) {
            return self::PUBLIC_PREFIX.$agentStorage->diskName();
        }

        $provider = MediaStorageProvider::query()->where('active', true)->where('enabled', true)->first();
        if ($provider === null || $provider->provider === 'local') {
            return self::PUBLIC_PREFIX.'local';
        }
        if (! in_array($provider->provider, self::CLOUD_PROVIDERS, true)) {
            throw new UploadException('UPLOAD_STORAGE_UNAVAILABLE', '当前启用的存储不支持帖子公共素材上传。', 503);
        }
        foreach (['bucket', 'public_base_url'] as $required) {
            if (blank($provider->{$required})) {
                throw new UploadException('UPLOAD_STORAGE_UNAVAILABLE', '当前启用的云存储公共桶配置不完整。', 503);
            }
        }
        $this->cloudConfiguration($provider);

        return self::PUBLIC_PREFIX.$provider->provider;
    }

    public function isPublicDisk(string $diskName): bool
    {
        return str_starts_with($diskName, self::PUBLIC_PREFIX);
    }

    public function isLocalDisk(string $diskName): bool
    {
        return $diskName === 'local' || ($this->isPublicDisk($diskName) && $this->publicDiskKey($diskName) === 'local');
    }

    public function supportsTemporaryUpload(string $diskName): bool
    {
        if ($this->isPublicDisk($diskName)) {
            return $this->publicDiskKey($diskName) !== 'local';
        }

        return $diskName !== 'local';
    }

    public function publicUrlForDisk(string $diskName, string $path): string
    {
        $key = $this->publicDiskKey($diskName);
        if ($key === 'local') {
            $provider = MediaStorageProvider::query()->where('provider', 'local')->first();
            $base = filled($provider?->public_base_url)
                ? (string) $provider->public_base_url
                : rtrim((string) config('app.url'), '/').'/storage';

            return rtrim($base, '/').'/'.ltrim($path, '/');
        }
        if ($key === 's3') {
            return rtrim((string) config('filesystems.disks.s3.url'), '/').'/'.ltrim($path, '/');
        }

        $agentId = AgentMediaStorage::parseDiskName($key);
        $agentStorage = $agentId === null ? null : AgentMediaStorage::query()->find($agentId);
        if ($agentStorage !== null) {
            return $agentStorage->publicUrl($path);
        }

        $provider = MediaStorageProvider::query()->where('provider', $key)->first();
        if ($provider === null || blank($provider->public_base_url)) {
            throw new UploadException('UPLOAD_STORAGE_UNAVAILABLE', '公共素材访问域名未配置。', 503);
        }

        return rtrim((string) $provider->public_base_url, '/').'/'.ltrim($path, '/');
    }

    /** @return array<string,mixed> */
    private function cloudConfiguration(MediaStorageProvider $provider): array
    {
        foreach (['endpoint', 'region', 'access_key', 'secret_key'] as $required) {
            if (blank($provider->{$required})) {
                throw new UploadException('UPLOAD_STORAGE_UNAVAILABLE', '当前启用的云存储配置不完整。', 503);
            }
        }

        // 单桶模式：私有桶留空即与公共素材同桶，对象 ACL 仍为私有，匿名不可读。
        $privateBucket = $provider->private_bucket ?: $provider->bucket;
        if (blank($privateBucket)) {
            throw new UploadException('UPLOAD_STORAGE_UNAVAILABLE', '当前启用的云存储配置不完整。', 503);
        }
        // 强制双桶：必须是独立私有桶，否则私有文件会落在公共素材桶里。
        if ($provider->require_private_bucket && $privateBucket === $provider->bucket) {
            throw new UploadException('UPLOAD_STORAGE_UNAVAILABLE', '受控私有上传要求使用独立的私有存储桶。', 503);
        }

        if (strtolower((string) parse_url((string) $provider->endpoint, PHP_URL_SCHEME)) !== 'https') {
            throw new UploadException('UPLOAD_STORAGE_UNAVAILABLE', '受控私有上传只允许使用 HTTPS 云存储端点。', 503);
        }

        return [
            'driver' => 's3',
            'key' => $provider->access_key,
            'secret' => $provider->secret_key,
            'region' => $provider->region,
            'bucket' => $privateBucket,
            'endpoint' => $provider->endpoint,
            'use_path_style_endpoint' => false,
            'throw' => true,
        ];
    }

    /** @return array<string,mixed> */
    private function agentCloudConfiguration(AgentMediaStorage $storage): array
    {
        if (! $storage->isConfigured()) {
            throw new UploadException('UPLOAD_STORAGE_UNAVAILABLE', '该代理的私有存储配置不完整。', 503);
        }

        if (strtolower((string) parse_url((string) $storage->endpoint, PHP_URL_SCHEME)) !== 'https') {
            throw new UploadException('UPLOAD_STORAGE_UNAVAILABLE', '受控私有上传只允许使用 HTTPS 云存储端点。', 503);
        }

        return [
            'driver' => 's3',
            'key' => $storage->access_key,
            'secret' => $storage->secret_key,
            'region' => $storage->region,
            'bucket' => $storage->private_bucket,
            'endpoint' => $storage->endpoint,
            'use_path_style_endpoint' => false,
            'throw' => true,
        ];
    }

    private function publicDiskKey(string $diskName): string
    {
        if (! $this->isPublicDisk($diskName)) {
            throw new UploadException('UPLOAD_STORAGE_UNAVAILABLE', '公共素材磁盘标识无效。', 503);
        }

        return substr($diskName, strlen(self::PUBLIC_PREFIX));
    }

    private function publicDisk(string $key): Filesystem
    {
        if ($key === 'local') {
            return Storage::disk('public');
        }
        if ($key === 's3') {
            return Storage::disk('s3');
        }

        $agentId = AgentMediaStorage::parseDiskName($key);
        $agentStorage = $agentId === null ? null : AgentMediaStorage::query()->find($agentId);
        if ($agentStorage !== null) {
            if (! $agentStorage->isConfigured()) {
                throw new UploadException('UPLOAD_STORAGE_UNAVAILABLE', '该代理的 COS 公共桶配置不完整。', 503);
            }

            return Storage::build([
                'driver' => 's3',
                'key' => $agentStorage->access_key,
                'secret' => $agentStorage->secret_key,
                'region' => $agentStorage->region,
                'bucket' => $agentStorage->bucket,
                'endpoint' => $agentStorage->endpoint,
                'url' => rtrim((string) $agentStorage->public_base_url, '/'),
                'use_path_style_endpoint' => false,
                'throw' => true,
            ]);
        }

        $provider = MediaStorageProvider::query()->where('provider', $key)->first();
        if ($provider === null || ! in_array($provider->provider, self::CLOUD_PROVIDERS, true)) {
            throw new UploadException('UPLOAD_STORAGE_UNAVAILABLE', '公共素材存储不存在。', 503);
        }
        foreach (['endpoint', 'region', 'bucket', 'public_base_url', 'access_key', 'secret_key'] as $required) {
            if (blank($provider->{$required})) {
                throw new UploadException('UPLOAD_STORAGE_UNAVAILABLE', '当前启用的云存储公共桶配置不完整。', 503);
            }
        }

        return Storage::build([
            'driver' => 's3',
            'key' => $provider->access_key,
            'secret' => $provider->secret_key,
            'region' => $provider->region,
            'bucket' => $provider->bucket,
            'endpoint' => $provider->endpoint,
            'url' => rtrim((string) $provider->public_base_url, '/'),
            'use_path_style_endpoint' => false,
            'throw' => true,
        ]);
    }

    private function legacyDiskName(): string
    {
        $disk = (string) config('uploads.disk', 'local');
        if (! in_array($disk, ['local', 's3'], true)) {
            throw new UploadException('UPLOAD_STORAGE_UNAVAILABLE', '旧版受控上传磁盘配置无效。', 503);
        }

        return $disk;
    }
}
