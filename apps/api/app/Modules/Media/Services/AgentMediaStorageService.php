<?php

namespace App\Modules\Media\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Media\Models\AgentMediaStorage;
use App\Modules\Upload\Models\UploadedFile as ControlledUploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class AgentMediaStorageService
{
    public function __construct(private readonly MediaStorageService $media) {}

    /** @return array<string,mixed> */
    public function present(AdminUser $agent, ?AgentMediaStorage $storage): array
    {
        return [
            'agent_id' => $agent->public_id,
            'provider' => $storage?->provider ?? 'tencent_cos',
            'enabled' => (bool) $storage?->enabled,
            'configured' => (bool) $storage?->isConfigured(),
            'endpoint' => $storage?->endpoint,
            'region' => $storage?->region,
            'bucket' => $storage?->bucket,
            'private_bucket' => $storage?->private_bucket,
            'public_base_url' => $storage?->public_base_url,
            'access_key_configured' => filled($storage?->access_key),
            'access_key_masked' => $this->mask($storage?->access_key),
            'secret_key_configured' => filled($storage?->secret_key),
            'last_tested_at' => $storage?->last_tested_at?->toIso8601String(),
            'last_test_status' => $storage?->last_test_status,
            'last_test_message' => $storage?->last_test_message,
        ];
    }

    /** @param array<string,mixed> $data */
    public function configure(AdminUser $agent, array $data): AgentMediaStorage
    {
        $storage = AgentMediaStorage::query()->firstOrNew(['admin_user_id' => $agent->id]);
        foreach (['access_key', 'secret_key'] as $credential) {
            if (blank($data[$credential] ?? null)) {
                unset($data[$credential]);
            } else {
                $data[$credential] = trim((string) $data[$credential]);
            }
        }

        $data = $this->normalize($data);
        $data['provider'] = 'tencent_cos';
        $data['enabled'] = (bool) ($data['enabled'] ?? false);

        // 即使本次是“停用”，也不允许改掉仍被历史私有文件引用的端点/区域/私有桶，否则存量文件将无法读取。
        $this->assertPrivateTopologyChangeAllowed($storage, $data);

        if ($data['enabled']) {
            $candidate = $storage->exists ? $storage->replicate() : new AgentMediaStorage;
            $candidate->forceFill($data);
            $this->assertComplete($candidate);
            $enabling = ! $storage->exists || ! $storage->enabled;
            if ($enabling || $this->configurationChanged($storage, $data)) {
                try {
                    $message = $this->media->probeAgent($candidate);
                } catch (Throwable $exception) {
                    report($exception);
                    throw ValidationException::withMessages(['provider' => '候选配置连通性测试失败，原配置已保留：'.Str::limit($exception->getMessage(), 350)]);
                }
                $data['last_tested_at'] = now();
                $data['last_test_status'] = 'success';
                $data['last_test_message'] = $message;
            }
        }

        $storage->fill($data)->save();

        return $storage->fresh();
    }

    /** @return array{ok:bool,message:string} */
    public function test(AdminUser $agent): array
    {
        $storage = AgentMediaStorage::query()->where('admin_user_id', $agent->id)->first();
        if ($storage === null || ! $storage->enabled) {
            throw ValidationException::withMessages(['enabled' => '请先启用并保存该代理的 COS 存储配置。']);
        }
        $this->assertComplete($storage);
        try {
            $message = $this->media->probeAgent($storage);
            $storage->update(['last_tested_at' => now(), 'last_test_status' => 'success', 'last_test_message' => $message]);

            return ['ok' => true, 'message' => $message];
        } catch (Throwable $exception) {
            report($exception);
            $message = Str::limit($exception->getMessage(), 450);
            $storage->update(['last_tested_at' => now(), 'last_test_status' => 'failed', 'last_test_message' => $message]);
            throw ValidationException::withMessages(['provider' => '代理 COS 连通性测试失败：'.$message]);
        }
    }

    /**
     * 返回代理 COS 明文凭据供超级管理员核对并复制到本地环境。
     * 仅供 AdminSecretRevealController 调用，禁止进入普通快照与审计载荷。
     *
     * @return array<string, array{value: ?string, source: string}>
     */
    public function revealSecrets(AdminUser $agent): array
    {
        $storage = AgentMediaStorage::query()->where('admin_user_id', $agent->id)->first();
        $fields = [];
        foreach (['access_key', 'secret_key'] as $field) {
            $value = $storage?->{$field};
            $fields[$field] = [
                'value' => filled($value) ? (string) $value : null,
                'source' => filled($value) ? 'backend' : 'none',
            ];
        }
        foreach (['endpoint', 'region', 'bucket', 'private_bucket', 'public_base_url'] as $field) {
            $fields[$field] = ['value' => $storage?->{$field}, 'source' => 'configuration'];
        }

        return $fields;
    }

    /** @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function normalize(array $data): array
    {
        foreach (['endpoint', 'region', 'bucket', 'private_bucket', 'public_base_url'] as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }
            $value = trim((string) ($data[$field] ?? ''));
            $data[$field] = $value === '' ? null : (in_array($field, ['endpoint', 'public_base_url'], true) ? rtrim($value, '/') : $value);
        }

        return $data;
    }

    private function assertComplete(AgentMediaStorage $storage): void
    {
        foreach (['endpoint', 'region', 'bucket', 'private_bucket', 'public_base_url', 'access_key', 'secret_key'] as $field) {
            if (blank($storage->{$field})) {
                throw ValidationException::withMessages([$field => '启用代理 COS 存储前必须填写 '.$field.'。']);
            }
        }
        foreach (['endpoint', 'public_base_url'] as $field) {
            $parts = parse_url((string) $storage->{$field});
            if (strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || blank($parts['host'] ?? null) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
                throw ValidationException::withMessages([$field => $field.' 必须是不含账号、查询参数和片段的 HTTPS 地址。']);
            }
        }
        $endpointPath = (string) (parse_url((string) $storage->endpoint, PHP_URL_PATH) ?? '');
        if ($endpointPath !== '' && $endpointPath !== '/') {
            throw ValidationException::withMessages(['endpoint' => 'S3 兼容端点不能包含路径。']);
        }
        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9-]{0,79}$/', (string) $storage->region)) {
            throw ValidationException::withMessages(['region' => 'Region 格式不正确。']);
        }
        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9.-]{0,118}[A-Za-z0-9]$/', (string) $storage->bucket)) {
            throw ValidationException::withMessages(['bucket' => '存储桶或空间名称格式不正确。']);
        }
        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9.-]{0,118}[A-Za-z0-9]$/', (string) $storage->private_bucket)) {
            throw ValidationException::withMessages(['private_bucket' => '私有存储桶或空间名称格式不正确。']);
        }
        if ($storage->bucket === $storage->private_bucket) {
            throw ValidationException::withMessages(['private_bucket' => '私有文件与公共素材必须使用不同的存储桶或空间。']);
        }
    }

    /** @param array<string,mixed> $data */
    private function assertPrivateTopologyChangeAllowed(AgentMediaStorage $storage, array $data): void
    {
        if (! $storage->exists) {
            return;
        }
        $referenced = ControlledUploadedFile::query()->where('disk', $storage->diskName())->exists();
        if (! $referenced) {
            return;
        }
        foreach (['endpoint', 'region', 'private_bucket'] as $field) {
            if (array_key_exists($field, $data) && (string) ($data[$field] ?? '') !== (string) ($storage->{$field} ?? '')) {
                $label = $field === 'private_bucket' ? '私有桶' : $field;
                throw ValidationException::withMessages([$field => '该代理仍有私有文件引用此存储，不能直接更换 '.$label.'；请先迁移文件或保留原配置。']);
            }
        }
    }

    /** @param array<string,mixed> $data */
    private function configurationChanged(AgentMediaStorage $storage, array $data): bool
    {
        return collect(['endpoint', 'region', 'bucket', 'private_bucket', 'public_base_url', 'access_key', 'secret_key'])
            ->contains(fn (string $field): bool => array_key_exists($field, $data) && (string) ($data[$field] ?? '') !== (string) ($storage->{$field} ?? ''));
    }

    private function mask(?string $value): ?string
    {
        return filled($value) ? str_repeat('*', max(4, strlen($value) - 4)).substr($value, -4) : null;
    }
}
