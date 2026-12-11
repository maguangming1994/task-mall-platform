<?php

namespace App\Modules\Cps\Services;

use App\Modules\Cps\Models\CpsBusiness;
use App\Modules\Cps\Models\CpsLink;
use App\Modules\Cps\Models\CpsOrder;
use App\Modules\Cps\Models\CpsProxyGoods;
use App\Modules\Cps\Models\CpsProxyOrder;
use App\Modules\Cps\Models\CpsSettlement;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

class CpsService
{
    public function __construct(private readonly CpsClient $client) {}

    public function syncBusinesses(): int
    {
        $items = $this->client->items($this->client->businessList());
        $synced = 0;
        foreach ($items as $item) {
            $code = $this->pick($item, ['id', 'platform_code', 'code', 'biz', 'platform']);
            if ($code === null) {
                continue;
            }
            CpsBusiness::query()->updateOrCreate(
                ['platform_code' => (string) $code],
                [
                    'name' => (string) $this->pick($item, ['name', 'platform_name', 'title']) ?? (string) $code,
                    'type' => $this->pick($item, ['type', 'business_type']),
                    'group' => $this->pick($item, ['group', 'category', 'business_group']),
                    'status' => (string) ($this->pick($item, ['status', 'state']) ?? 'active'),
                    'raw_payload' => $item,
                    'synced_at' => now(),
                ],
            );
            $synced++;
        }

        return $synced;
    }

    /** @param array<string, mixed> $data */
    public function createLink(array $data, ?int $adminId): CpsLink
    {
        $settings = app(CpsSettingsService::class)->effective();
        $params = [
            'biz' => $data['biz'] ?? null,
            'promotion_id' => $data['promotion_id'] ?? $settings['promotion_id'],
            'origin_url' => $data['origin_url'],
            'link_type' => $data['link_type'] ?? 'h5',
            'title' => $data['title'] ?? null,
            'item_id' => $data['item_id'] ?? null,
        ];
        $response = $this->client->promotionLink(array_filter($params, static fn ($value) => $value !== null && $value !== ''));
        $payload = is_array($response['data'] ?? null) ? $response['data'] : [];
        $promotionUrl = (string) ($payload['promotion_url'] ?? $payload['url'] ?? $payload['link'] ?? '');
        if ($promotionUrl === '') {
            throw new \RuntimeException('云瞻未返回推广链接。');
        }

        return CpsLink::query()->create([
            'promotion_id' => $params['promotion_id'],
            'biz' => $params['biz'],
            'link_type' => $params['link_type'],
            'title' => $params['title'],
            'item_id' => $params['item_id'],
            'origin_url' => (string) $params['origin_url'],
            'promotion_url' => $promotionUrl,
            'created_by_admin_id' => $adminId,
            'raw_payload' => $payload,
        ]);
    }

    /** @param array<string, mixed> $params */
    public function syncOrders(array $params = []): int
    {
        $items = $this->client->items($this->client->orderList($params));
        $synced = 0;
        foreach ($items as $item) {
            $orderNo = $this->pick($item, ['order_no', 'order_id', 'platform_order_no', 'order_sn', 'trade_no']);
            if ($orderNo === null) {
                continue;
            }
            $this->updateOrCreateSafely(CpsOrder::class,
                ['platform_order_no' => (string) $orderNo],
                [
                    'biz' => $this->pick($item, ['biz', 'business_type', 'business']),
                    'platform' => $this->pick($item, ['platform', 'platform_name', 'source']),
                    'title' => $this->pick($item, ['title', 'goods_name', 'item_title', 'product_name']),
                    'paid_amount_cents' => $this->toCents($this->pick($item, ['paid_amount', 'amount', 'pay_amount', 'order_amount', 'payment'])),
                    'commission_cents' => $this->toCents($this->pick($item, ['commission', 'commission_amount', 'predict_commission', 'estimate_commission'])),
                    'settle_status' => (string) ($this->pick($item, ['settle_status', 'settlement_status', 'settleStatus']) ?? 'pending'),
                    'status' => (string) ($this->pick($item, ['status', 'order_status']) ?? 'paid'),
                    'ordered_at' => $this->toTime($this->pick($item, ['order_time', 'ordered_at', 'create_time', 'paid_at'])),
                    'settled_at' => $this->toTime($this->pick($item, ['settle_time', 'settled_at'])),
                    'synced_at' => now(),
                    'raw_payload' => $item,
                ],
            );
            $synced++;
        }

        return $synced;
    }

    /** @param array<string, mixed> $params */
    public function syncSettlements(array $params = []): int
    {
        $items = $this->client->items($this->client->settlementList($params));
        $synced = 0;
        foreach ($items as $item) {
            $settlementNo = $this->pick($item, ['settlement_no', 'settle_no', 'id', 'bill_no']);
            if ($settlementNo === null) {
                continue;
            }
            $this->updateOrCreateSafely(CpsSettlement::class,
                ['settlement_no' => (string) $settlementNo],
                [
                    'platform' => $this->pick($item, ['platform', 'platform_name', 'source']),
                    'order_count' => (int) ($this->pick($item, ['order_count', 'order_num', 'count']) ?? 0),
                    'amount_cents' => $this->toCents($this->pick($item, ['amount', 'settle_amount', 'settlement_amount'])),
                    'status' => (string) ($this->pick($item, ['status', 'settle_status']) ?? 'pending'),
                    'settled_at' => $this->toTime($this->pick($item, ['settled_at', 'settle_time', 'settlement_time'])),
                    'synced_at' => now(),
                    'raw_payload' => $item,
                ],
            );
            $synced++;
        }

        return $synced;
    }

    /** @return array<string, mixed> */
    public function overview(): array
    {
        $today = now()->startOfDay();
        $todayOrders = CpsOrder::query()->where('ordered_at', '>=', $today);

        return [
            'today_order_count' => (clone $todayOrders)->count(),
            'today_paid_amount_cents' => (int) (clone $todayOrders)->sum('paid_amount_cents'),
            'today_commission_cents' => (int) (clone $todayOrders)->sum('commission_cents'),
            'pending_settlement_cents' => (int) CpsOrder::query()->where('settle_status', '!=', 'settled')->sum('commission_cents'),
            'total_order_count' => CpsOrder::query()->count(),
            'total_commission_cents' => (int) CpsOrder::query()->sum('commission_cents'),
            'business_count' => CpsBusiness::query()->count(),
            'link_count' => CpsLink::query()->count(),
            'settlement_count' => CpsSettlement::query()->count(),
            'proxy_order_count' => CpsProxyOrder::query()->count(),
            'proxy_goods_count' => CpsProxyGoods::query()->count(),
            'callback_count' => DB::table('cps_callback_logs')->count(),
        ];
    }

    /** @param array<string, mixed> $item */
    private function pick(array $item, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $item) && $item[$key] !== null && $item[$key] !== '') {
                return $item[$key];
            }
        }

        return null;
    }

    private function toCents(mixed $value): int
    {
        if (! is_numeric($value)) {
            return 0;
        }

        return (int) round(((float) $value) * 100);
    }

    private function toTime(mixed $value): ?Carbon
    {
        if (! is_scalar($value) || (string) $value === '') {
            return null;
        }
        try {
            return Carbon::parse((string) $value);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * updateOrCreate 的并发安全版本：唯一键冲突时回退为更新现有行，
     * 避免同步任务并发执行时 SELECT-then-INSERT 竞态导致整批同步中断。
     *
     * @param  class-string<Model>  $modelClass
     * @param  array<string,mixed>  $attributes
     * @param  array<string,mixed>  $values
     */
    private function updateOrCreateSafely(string $modelClass, array $attributes, array $values): void
    {
        try {
            $modelClass::query()->updateOrCreate($attributes, $values);
        } catch (QueryException $exception) {
            if (! $this->isUniqueViolation($exception)) {
                throw $exception;
            }
            $existing = $modelClass::query()->where($attributes)->first();
            if ($existing !== null) {
                $existing->fill($values)->save();
            }
        }
    }

    /** 是否为唯一键冲突（MySQL 1062 / SQLite 19 / SQLSTATE 23000、23505）。 */
    private function isUniqueViolation(QueryException $exception): bool
    {
        if (in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
            return true;
        }
        $driverCode = $exception->errorInfo[1] ?? null;

        return in_array($driverCode, [1062, 19], true);
    }
}
