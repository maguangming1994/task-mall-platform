<?php

namespace App\Modules\Auth\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserIdentity extends Model
{
    public const WECHAT_PROVIDERS = [
        'wechat_mini',
        'wechat_oa',
        'wechat_miniprogram',
        'wechat_official_account',
    ];

    protected $fillable = [
        'user_id',
        'provider',
        'provider_user_id',
        'provider_user_value',
        'union_id',
        'union_value',
        'metadata',
        'last_login_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'provider_user_value' => 'encrypted',
            'union_value' => 'encrypted',
            'last_login_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isWechat(): bool
    {
        return in_array($this->provider, self::WECHAT_PROVIDERS, true);
    }

    /**
     * 需要真实 openid 的微信接口（支付下单、内容安全检测等）使用的身份。
     *
     * 同一用户可能残留多条历史身份（旧小程序、本地开发模拟数据），
     * 盲目取第一条会把 mini-dev- 占位 openid 发给微信导致下单失败，
     * 因此跳过模拟值，并优先取最近登录的一条。
     */
    public static function forWechatApi(int $userId, string $provider): ?self
    {
        return self::query()
            ->where('user_id', $userId)
            ->where('provider', $provider)
            ->orderByDesc('last_login_at')
            ->orderByDesc('id')
            ->get()
            ->first(fn (self $identity): bool => ! str_starts_with((string) $identity->provider_user_value, 'mini-dev-'));
    }
}
