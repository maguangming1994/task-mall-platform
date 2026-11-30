<?php

namespace App\Modules\Media\Models;

use App\Modules\Admin\Models\AdminUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentMediaStorage extends Model
{
    public const DISK_PREFIX = 'agent_cos:';

    protected $fillable = [
        'admin_user_id', 'provider', 'enabled', 'endpoint', 'region', 'bucket', 'private_bucket',
        'public_base_url', 'access_key', 'secret_key', 'last_tested_at', 'last_test_status', 'last_test_message',
    ];

    protected $hidden = ['access_key', 'secret_key'];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'access_key' => 'encrypted',
            'secret_key' => 'encrypted',
            'last_tested_at' => 'datetime',
        ];
    }

    public function adminUser(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class);
    }

    public function diskName(): string
    {
        return self::DISK_PREFIX.$this->getKey();
    }

    public static function parseDiskName(?string $diskName): ?int
    {
        if ($diskName === null || ! str_starts_with($diskName, self::DISK_PREFIX)) {
            return null;
        }
        $id = substr($diskName, strlen(self::DISK_PREFIX));

        return ctype_digit($id) ? (int) $id : null;
    }

    public function isConfigured(): bool
    {
        foreach (['endpoint', 'region', 'bucket', 'private_bucket', 'public_base_url', 'access_key', 'secret_key'] as $field) {
            if (blank($this->{$field})) {
                return false;
            }
        }

        return true;
    }

    public function publicUrl(string $path): string
    {
        return rtrim((string) $this->public_base_url, '/').'/'.ltrim($path, '/');
    }
}
