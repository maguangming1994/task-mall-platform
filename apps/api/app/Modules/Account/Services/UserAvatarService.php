<?php

namespace App\Modules\Account\Services;

use App\Models\User;
use App\Modules\Auth\Models\UserIdentity;
use App\Modules\Upload\Models\UploadedFile;
use Illuminate\Support\Collection;

/**
 * 后台展示用户头像的唯一解析入口。
 *
 * 优先级：本人上传且通过安全扫描的头像 > 最近登录的社交身份头像 > null（前端展示昵称首字）。
 * 上传头像地址带文件更新时间版本号，头像替换后所有后台页面会立即拿到新地址。
 */
class UserAvatarService
{
    /**
     * @param  Collection<int, UploadedFile>|null  $avatarFiles  avatar_file_id => UploadedFile
     */
    public function urlFor(User $user, ?Collection $avatarFiles = null): ?string
    {
        $file = $this->uploadedAvatar($user, $avatarFiles);
        if ($file !== null) {
            $url = rtrim((string) config('app.url'), '/')
                .route('user-avatars.show', ['file' => $file], false);

            return $file->updated_at === null ? $url : $url.'?v='.$file->updated_at->timestamp;
        }

        return $this->socialAvatar($user);
    }

    /**
     * @param  Collection<int, UploadedFile>|null  $avatarFiles
     */
    private function uploadedAvatar(User $user, ?Collection $avatarFiles): ?UploadedFile
    {
        if ($user->avatar_file_id === null) {
            return null;
        }

        $file = $avatarFiles?->get($user->avatar_file_id)
            ?? UploadedFile::query()->find($user->avatar_file_id);

        if (
            $file === null
            || $file->purpose !== 'avatar'
            || $file->status !== 'clean'
            || (int) $file->owner_user_id !== (int) $user->id
        ) {
            return null;
        }

        return $file;
    }

    private function socialAvatar(User $user): ?string
    {
        $identities = $user->relationLoaded('identities')
            ? $user->identities
            : UserIdentity::query()->where('user_id', $user->id)->get();

        return $identities
            ->sortByDesc(fn (UserIdentity $identity): int => $identity->last_login_at?->timestamp
                ?? $identity->created_at?->timestamp
                ?? 0)
            ->map(fn (UserIdentity $identity): ?string => $this->identityAvatar($identity))
            ->first(fn (?string $url): bool => $url !== null);
    }

    private function identityAvatar(UserIdentity $identity): ?string
    {
        $metadata = is_array($identity->metadata) ? $identity->metadata : [];
        $wechatProfile = is_array($metadata['wechat_profile'] ?? null) ? $metadata['wechat_profile'] : [];
        $profile = is_array($metadata['profile'] ?? null) ? $metadata['profile'] : [];

        foreach ([
            $wechatProfile['headimgurl'] ?? null,
            $metadata['avatar_url'] ?? null,
            $metadata['headimgurl'] ?? null,
            $profile['avatar_url'] ?? null,
        ] as $url) {
            if (is_string($url) && filter_var($url, FILTER_VALIDATE_URL) !== false) {
                return $url;
            }
        }

        return null;
    }
}
