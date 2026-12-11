<?php

namespace App\Modules\Cps\Services;

use App\Modules\Cps\Models\CpsCallbackLog;
use App\Modules\Cps\Models\CpsOrder;
use App\Modules\Cps\Models\CpsSettlement;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

class CpsCallbackService
{
    private const MAX_CALLBACK_AGE_SECONDS = 300;

    private const MAX_AMOUNT_YUAN = 100000000;

    public function __construct(private readonly CpsSettingsService $settings) {}

    /** @param array<string, mixed> $payload
     * @return array{ok: bool, duplicate: bool, message: string, status?: int}
     */
    public function handle(array $payload, ?string $signature = null, ?string $timestamp = null): array
    {
        try {
            $this->assertSignature($payload, $signature, $timestamp);
        } catch (Throwable) {
            return ['ok' => false, 'duplicate' => false, 'status' => 401, 'message' => '回调签名校验失败。'];
        }

        $businessPayload = $payload;
        unset($businessPayload['sign'], $businessPayload['timestamp']);
        $hash = hash('sha256', json_encode($businessPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) ?: '');
        try {
            $log = CpsCallbackLog::query()->firstOrCreate(
                ['event_hash' => $hash],
                [
                    'event_id' => $payload['event_id'] ?? $payload['id'] ?? null,
                    'business' => $payload['biz'] ?? $payload['business'] ?? null,
                    'event_type' => $payload['event_type'] ?? $payload['type'] ?? $payload['event'] ?? null,
                    'status' => 'received',
                    'payload' => $payload,
                    'received_at' => now(),
                ],
            );
        } catch (QueryException $exception) {
            // 并发回调下唯一键冲突：另一请求已写入同一事件，按重复回调幂等忽略，避免返回 500。
            if (! $this->isUniqueViolation($exception)) {
                throw $exception;
            }
            $log = CpsCallbackLog::query()->where('event_hash', $hash)->first();
            if ($log === null) {
                throw $exception;
            }
            $log->increment('retry_count');

            return ['ok' => true, 'duplicate' => true, 'message' => '重复回调已忽略。'];
        }
        if (! $log->wasRecentlyCreated) {
            $log->increment('retry_count');

            return ['ok' => true, 'duplicate' => true, 'message' => '重复回调已忽略。'];
        }

        try {
            DB::transaction(function () use ($payload, $log): void {
                $this->apply($payload);
                $log->update(['status' => 'processed', 'processed_at' => now()]);
            });

            return ['ok' => true, 'duplicate' => false, 'message' => '回调已处理。'];
        } catch (Throwable $exception) {
            $log->update(['status' => 'failed', 'message' => mb_substr($exception->getMessage(), 0, 500)]);

            return ['ok' => false, 'duplicate' => false, 'message' => '回调处理失败。'];
        }
    }

    /** @param array<string, mixed> $payload */
    private function assertSignature(array $payload, ?string $headerSignature, ?string $headerTimestamp): void
    {
        $settings = $this->settings->effective();
        $secret = (string) $settings['app_secret'];

        // 模拟模式且未配置密钥时允许本地联调；真实模式必须验签。
        if ($secret === '') {
            if ($settings['mode'] === 'live') {
                throw new InvalidArgumentException('CPS 回调密钥未配置。');
            }

            return;
        }

        $signature = trim((string) ($headerSignature ?: ($payload['sign'] ?? '')));
        $timestamp = (string) ($payload['timestamp'] ?? $headerTimestamp ?? '');
        if ($signature === '' || $timestamp === '' || ! ctype_digit($timestamp)) {
            throw new InvalidArgumentException('CPS 回调缺少签名或时间戳。');
        }
        if (abs(time() - (int) $timestamp) > self::MAX_CALLBACK_AGE_SECONDS) {
            throw new InvalidArgumentException('CPS 回调时间戳已过期。');
        }

        $params = $payload;
        unset($params['sign']);
        if (! array_key_exists('timestamp', $params)) {
            $params['timestamp'] = (int) $timestamp;
        }
        $expected = CpsClient::sign($params, $secret);
        if (! hash_equals($expected, strtolower($signature))) {
            throw new InvalidArgumentException('CPS 回调签名不匹配。');
        }
    }

    /** @param array<string, mixed> $payload */
    private function apply(array $payload): void
    {
        $orderNo = $payload['order_no'] ?? $payload['order_id'] ?? $payload['platform_order_no'] ?? null;
        if (is_scalar($orderNo) && (string) $orderNo !== '') {
            $order = CpsOrder::query()->where('platform_order_no', (string) $orderNo)->lockForUpdate()->first();
            if ($order !== null) {
                $order->fill(array_filter([
                    'settle_status' => $this->normalizeStatus($payload['settle_status'] ?? $payload['settlement_status'] ?? null),
                    'status' => $this->normalizeStatus($payload['status'] ?? $payload['order_status'] ?? null),
                ], static fn (?string $value) => $value !== null));
                if (array_key_exists('commission', $payload)) {
                    $order->commission_cents = $this->amountCents($payload['commission']);
                }
                if (isset($payload['settle_time']) || isset($payload['settled_at'])) {
                    $order->settled_at = $this->toTime($payload['settle_time'] ?? $payload['settled_at']);
                }
                $order->synced_at = now();
                $order->save();
            }
        }

        $settleNo = $payload['settlement_no'] ?? $payload['settle_no'] ?? null;
        if (is_scalar($settleNo) && (string) $settleNo !== '') {
            $settlement = CpsSettlement::query()->where('settlement_no', (string) $settleNo)->lockForUpdate()->first();
            if ($settlement !== null) {
                $settlement->fill(array_filter([
                    'status' => $this->normalizeStatus($payload['status'] ?? $payload['settle_status'] ?? null),
                ], static fn (?string $value) => $value !== null));
                if (array_key_exists('amount', $payload)) {
                    $settlement->amount_cents = $this->amountCents($payload['amount']);
                }
                $settlement->synced_at = now();
                $settlement->save();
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

    private function normalizeStatus(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_scalar($value)) {
            throw new InvalidArgumentException('CPS 回调状态格式不合法。');
        }
        $status = strtolower(trim((string) $value));
        if (! preg_match('/^[a-z][a-z0-9_\-]{0,31}$/', $status)) {
            throw new InvalidArgumentException('CPS 回调状态格式不合法。');
        }

        return $status;
    }

    private function amountCents(mixed $value): int
    {
        if (! is_numeric($value)) {
            throw new InvalidArgumentException('CPS 回调金额格式不合法。');
        }
        $amount = (float) $value;
        if (! is_finite($amount) || $amount < 0 || $amount > self::MAX_AMOUNT_YUAN) {
            throw new InvalidArgumentException('CPS 回调金额超出允许范围。');
        }

        return (int) round($amount * 100);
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
}
