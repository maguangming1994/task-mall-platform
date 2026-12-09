<?php

namespace App\Modules\Store\Models;

use App\Models\User;
use App\Modules\Campus\Models\Campus;
use App\Modules\Campus\Models\Concerns\BelongsToCampus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class Store extends Model
{
    use BelongsToCampus;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_CLOSED = 'closed';

    protected $fillable = [
        'public_id', 'owner_user_id', 'campus_id', 'chain_brand_id', 'catering_company_id', 'name', 'logo_url', 'description',
        'contact_phone', 'address', 'business_hours', 'status', 'reject_reason',
        'commission_rate_bps', 'shipping_fee_amount', 'free_shipping_threshold',
        'tags', 'is_recommended', 'is_visible', 'is_pinned', 'is_good_store', 'heat', 'sort_weight', 'business_status', 'announcement',
        'min_order_amount', 'package_fee_amount', 'delivery_minutes', 'delivery_radius_meters',
        'support_delivery', 'support_pickup', 'service_phone', 'license_no', 'license_expire_at',
        'food_license_no', 'food_license_expire_at', 'rating_avg', 'rating_count',
        'business_license_url', 'food_license_url', 'environment_images', 'credentials_updated_at',
        'applied_at', 'reviewed_at', 'reviewed_by_admin_id', 'lock_version', 'latitude', 'longitude', 'low_stock_threshold', 'home_sections',
    ];

    protected $attributes = ['status' => self::STATUS_PENDING, 'commission_rate_bps' => 500, 'lock_version' => 1];

    protected static function booted(): void
    {
        static::creating(fn (self $store) => $store->public_id ??= (string) Str::ulid());
        // 主校区默认开通，后续由平台在后台追加/停用其他校区
        static::created(function (self $store): void {
            if ($store->campus_id !== null) {
                StoreCampus::query()->firstOrCreate(['store_id' => $store->id, 'campus_id' => $store->campus_id]);
            }
        });
    }

    /**
     * 门店校区可见性：消费者浏览与后台校区视角按「开通校区」过滤；
     * 店主「我的门店」与门店工作台按成员归属读取，不做校区限制。
     */
    public static function bootBelongsToCampus(): void
    {
        static::addGlobalScope('campus_context', function (Builder $builder): void {
            if (! app()->bound('request')) {
                return;
            }
            $request = request();
            if ($request->is('api/v1/me/stores*', 'api/v1/store-manager*')) {
                return;
            }
            $campusId = $request->attributes->get('campus_database_id');
            if (! is_int($campusId)) {
                if ($request->attributes->get('campus_strict', false)) {
                    $builder->whereRaw('1 = 0');
                }

                return;
            }
            $builder->whereHas('campuses', fn (Builder $query) => $query->where('campus_id', $campusId)->where('status', StoreCampus::STATUS_ACTIVE));
        });

        static::creating(function ($model): void {
            if ($model->campus_id !== null || ! app()->bound('request')) {
                return;
            }
            $campusId = request()->attributes->get('campus_database_id');
            if (is_int($campusId)) {
                $model->campus_id = $campusId;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'commission_rate_bps' => 'integer',
            'shipping_fee_amount' => 'integer',
            'free_shipping_threshold' => 'integer',
            'tags' => 'array',
            'home_sections' => 'array',
            'is_recommended' => 'boolean',
            'is_visible' => 'boolean',
            'is_pinned' => 'boolean',
            'is_good_store' => 'boolean',
            'heat' => 'integer',
            'sort_weight' => 'integer',
            'min_order_amount' => 'integer',
            'package_fee_amount' => 'integer',
            'delivery_minutes' => 'integer',
            'delivery_radius_meters' => 'integer',
            'low_stock_threshold' => 'integer',
            'support_delivery' => 'boolean',
            'support_pickup' => 'boolean',
            'license_expire_at' => 'date',
            'food_license_expire_at' => 'date',
            'environment_images' => 'array',
            'credentials_updated_at' => 'datetime',
            'rating_avg' => 'decimal:1',
            'rating_count' => 'integer',
            'lock_version' => 'integer',
            'applied_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function chainBrand(): BelongsTo
    {
        return $this->belongsTo(ChainBrand::class);
    }

    public function cateringCompany(): BelongsTo
    {
        return $this->belongsTo(CateringCompany::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(StoreMember::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(StoreCategory::class);
    }

    public function campuses(): HasMany
    {
        return $this->hasMany(StoreCampus::class);
    }

    public function activeCampuses(): HasMany
    {
        return $this->hasMany(StoreCampus::class)->where('status', StoreCampus::STATUS_ACTIVE);
    }

    public function products(): HasMany
    {
        return $this->hasMany(StoreProduct::class);
    }

    public function printers(): HasMany
    {
        return $this->hasMany(StorePrinter::class);
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(StoreSettlement::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(StoreReview::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(StoreActivity::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * 解析营业时间，返回按分钟计的 [开始, 结束] 区间；未配置或格式不合法返回空数组。
     *
     * @return array<int, array{0:int, 1:int}>
     */
    public function businessHourRanges(): array
    {
        $hours = trim((string) $this->business_hours);
        if ($hours === '' || ! preg_match_all('/(\d{1,2}):(\d{2})\s*[-~至]\s*(\d{1,2}):(\d{2})/u', $hours, $matches, PREG_SET_ORDER)) {
            return [];
        }

        return array_map(fn (array $match): array => [
            (int) $match[1] * 60 + (int) $match[2],
            (int) $match[3] * 60 + (int) $match[4],
        ], $matches);
    }

    /** 当前是否处于营业时间；手动休息或不在任何营业区间内均为 false。 */
    public function isOpenNow(?Carbon $now = null): bool
    {
        if ($this->business_status === 'resting') {
            return false;
        }
        $ranges = $this->businessHourRanges();
        if ($ranges === []) {
            return true;
        }
        $now ??= Carbon::now();
        $minute = (int) $now->format('H') * 60 + (int) $now->format('i');
        foreach ($ranges as [$start, $end]) {
            $inside = $start <= $end
                ? $minute >= $start && $minute <= $end
                : $minute >= $start || $minute <= $end;
            if ($inside) {
                return true;
            }
        }

        return false;
    }

    /** 下一次开始营业的时间；手动休息或未配置营业时间时返回 null。 */
    public function nextOpenAt(?Carbon $now = null): ?Carbon
    {
        if ($this->business_status === 'resting') {
            return null;
        }
        $ranges = $this->businessHourRanges();
        if ($ranges === []) {
            return null;
        }
        $now ??= Carbon::now();
        $day = $now->copy()->startOfDay();
        for ($offset = 0; $offset <= 7; $offset++) {
            foreach ($ranges as [$start]) {
                $candidate = $day->copy()->addDays($offset)->addMinutes($start);
                if ($candidate->greaterThan($now)) {
                    return $candidate;
                }
            }
        }

        return null;
    }
}
