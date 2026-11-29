<?php

namespace App\Modules\Distribution\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Settings\Services\SystemSettingService;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * 分销平台级配置读写。
 *
 * 与模块门禁 module_distribution 的关系：
 * - 门禁决定分销能力是否对某个校区/端开放（发布口径）；
 * - 本配置决定分销业务是否开展、如何开展（业务口径）。
 */
class DistributionSettingService
{
    public const KEY_ENABLED = 'distribution.enabled';

    public const KEY_REQUIRE_REVIEW = 'distribution.require_application_review';

    public const KEY_LEVELS_ENABLED = 'distribution.levels_enabled';

    public const KEY_SHARE_REQUIRES_DISTRIBUTOR = 'distribution.share_requires_distributor';

    public const KEY_INVITE_BIND_REQUIRED = 'distribution.invite_bind_required';

    public const KEY_DEFAULT_L1_BPS = 'distribution.default_l1_bps';

    public const KEY_DEFAULT_L2_BPS = 'distribution.default_l2_bps';

    public const KEY_VALIDITY_DAYS = 'distribution.validity_days';

    /**
     * @var array<string, mixed>
     */
    private const DEFAULTS = [
        self::KEY_ENABLED => true,
        self::KEY_REQUIRE_REVIEW => true,
        self::KEY_LEVELS_ENABLED => true,
        self::KEY_SHARE_REQUIRES_DISTRIBUTOR => false,
        self::KEY_INVITE_BIND_REQUIRED => true,
        self::KEY_DEFAULT_L1_BPS => 1000,
        self::KEY_DEFAULT_L2_BPS => 500,
        self::KEY_VALIDITY_DAYS => 0,
    ];

    /** @var array<string, mixed>|null */
    private ?array $memo = null;

    public function __construct(private readonly SystemSettingService $settings) {}

    /** @return array<string, mixed> */
    public function defaults(): array
    {
        return self::DEFAULTS;
    }

    /**
     * 读取全部配置；配置项未发布或定义缺失时回落默认值，保证计佣链路不中断。
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        if ($this->memo !== null) {
            return $this->memo;
        }
        $values = self::DEFAULTS;
        foreach (self::DEFAULTS as $key => $default) {
            try {
                $reading = $this->settings->read($key);
                if (array_key_exists('value', $reading) && $reading['value'] !== null) {
                    $values[$key] = $reading['value'];
                }
            } catch (Throwable) {
                $values[$key] = $default;
            }
        }

        return $this->memo = $values;
    }

    public function enabled(): bool
    {
        return (bool) ($this->all()[self::KEY_ENABLED] ?? true);
    }

    public function requiresReview(): bool
    {
        return (bool) ($this->all()[self::KEY_REQUIRE_REVIEW] ?? true);
    }

    public function levelsEnabled(): bool
    {
        return (bool) ($this->all()[self::KEY_LEVELS_ENABLED] ?? true);
    }

    public function shareRequiresDistributor(): bool
    {
        return (bool) ($this->all()[self::KEY_SHARE_REQUIRES_DISTRIBUTOR] ?? false);
    }

    public function inviteBindRequired(): bool
    {
        return (bool) ($this->all()[self::KEY_INVITE_BIND_REQUIRED] ?? true);
    }

    public function defaultL1Bps(): int
    {
        return max(0, (int) ($this->all()[self::KEY_DEFAULT_L1_BPS] ?? 0));
    }

    public function defaultL2Bps(): int
    {
        return max(0, (int) ($this->all()[self::KEY_DEFAULT_L2_BPS] ?? 0));
    }

    public function validityDays(): int
    {
        return max(0, (int) ($this->all()[self::KEY_VALIDITY_DAYS] ?? 0));
    }

    /**
     * 保存并发布分销配置。
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function update(array $input, string $reason, AdminUser $actor): array
    {
        $values = [];
        foreach (self::DEFAULTS as $key => $default) {
            $values[$key] = array_key_exists($key, $input) ? $input[$key] : ($this->all()[$key] ?? $default);
        }

        DB::transaction(function () use ($values, $reason, $actor): void {
            foreach ($values as $key => $value) {
                $this->settings->saveDraft($key, $value, $reason, $actor);
                $this->settings->publish($key, $actor);
            }
        });

        $this->memo = null;

        return $this->all();
    }
}
