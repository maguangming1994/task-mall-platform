<?php

namespace App\Modules\Store\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Campus\Models\Campus;
use App\Modules\ExpressPickup\Printers\PrinterManager;
use App\Modules\ExpressPickup\Services\ReceiptTemplateService;
use App\Modules\ExpressPickup\Support\ReceiptTemplateRenderer;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StorePrinter;
use App\Modules\Store\Models\StorePrinterPrintJob;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class StoreReceiptPrintService
{
    public const BUSINESS_TYPE = 'store_order';

    private const PRINTABLE_STATUSES = ['pending_fulfillment', 'fulfilled', 'completed', 'partially_refunded'];

    public function __construct(
        private readonly PrinterManager $printers,
        private readonly ReceiptTemplateRenderer $renderer,
        private readonly ReceiptTemplateService $templates,
    ) {}

    public function defaultTemplate(): string
    {
        return implode("\n", [
            '<C><B>${store_name}</B></C>',
            '${divider}',
            '订单号：${order_no}',
            '下单时间：${created_at}',
            '类型：${order_type}',
            '顾客：${buyer_name} ${buyer_phone}',
            '地址：${delivery_address}',
            '${divider}',
            '${items_text}',
            '${divider}',
            '商品金额：￥${goods_amount}',
            '配送费：￥${shipping_amount}',
            '包装/打包费：￥${package_fee_amount}',
            '优惠：-￥${discount_amount}',
            '<B>实付：￥${payable_amount}</B>',
            '支付方式：${payment_method}',
            '备注：${remark}',
            '${divider}',
            '<C><QR>${order_no}</QR></C>',
        ]);
    }

    /**
     * @return array{eligible: bool, reason: ?string, store_id: ?int, has_printer: bool}
     */
    public function eligibility(Order $order, ?bool $hasPrinter = null): array
    {
        $order->loadMissing(['items.store', 'user']);

        $items = $order->items;
        $storeIds = $items->pluck('store_id')->filter()->unique()->values();
        $hasNonStoreItem = $items->contains(fn (OrderItem $item): bool => $item->store_id === null);

        if ($items->isEmpty() || $storeIds->isEmpty()) {
            return $this->ineligible('no_store_items');
        }
        if ($hasNonStoreItem) {
            return $this->ineligible('mixed_items');
        }
        if ($storeIds->count() > 1) {
            return $this->ineligible('multi_store');
        }
        if (! in_array($order->status, self::PRINTABLE_STATUSES, true) || $order->paid_at === null) {
            return $this->ineligible('unpaid');
        }

        $storeId = (int) $storeIds->first();
        $hasPrinter ??= StorePrinter::withoutGlobalScope('campus_context')
            ->where('store_id', $storeId)
            ->where('status', 'enabled')
            ->exists();

        if (! $hasPrinter) {
            return [
                'eligible' => false,
                'reason' => 'no_printer',
                'store_id' => $storeId,
                'has_printer' => false,
            ];
        }

        return [
            'eligible' => true,
            'reason' => null,
            'store_id' => $storeId,
            'has_printer' => true,
        ];
    }

    public function printOrder(Order $order, ?int $storeId = null, string $source = 'auto', ?AdminUser $actor = null): ?StorePrinterPrintJob
    {
        $eligibility = $this->eligibility($order);
        if (! $eligibility['eligible']) {
            if ($source === 'manual') {
                throw ValidationException::withMessages(['order' => $this->reasonText($eligibility['reason'])]);
            }
            Log::info('门店小票自动打印跳过', [
                'order' => $order->public_id,
                'reason' => $eligibility['reason'],
            ]);

            return null;
        }

        $targetStoreId = (int) $eligibility['store_id'];
        if ($storeId !== null && $storeId !== $targetStoreId) {
            if ($source === 'manual') {
                throw ValidationException::withMessages(['store_id' => ['该订单不属于所选门店，无法打印。']]);
            }

            return null;
        }

        $printer = $this->selectPrinter($targetStoreId, (int) $order->campus_id);
        if ($printer === null) {
            if ($source === 'manual') {
                throw ValidationException::withMessages(['store_id' => ['该门店还没有启用中的小票机，请先配置。']]);
            }
            Log::info('门店小票自动打印跳过：未配置打印机', ['order' => $order->public_id]);

            return null;
        }

        $dedupeKey = $source === 'auto'
            ? hash('sha256', 'store_order:auto:'.$order->public_id.':'.$targetStoreId.':'.$printer->id)
            : null;
        $job = $dedupeKey === null ? null : StorePrinterPrintJob::query()->where('dedupe_key', $dedupeKey)->first();
        if ($job !== null && $job->status === 'printed') {
            return $job;
        }

        $content = $job?->content ?? $this->renderOrder($printer, $order, $targetStoreId);
        if ($job === null) {
            $job = StorePrinterPrintJob::query()->create([
                'store_id' => $targetStoreId,
                'printer_id' => $printer->id,
                'campus_id' => $order->campus_id,
                'order_id' => $order->id,
                'business_type' => self::BUSINESS_TYPE,
                'business_id' => $order->public_id,
                'source' => $source,
                'dedupe_key' => $dedupeKey,
                'content' => $content,
                'status' => 'pending',
                'created_by_admin_id' => $actor?->id,
            ]);
        }

        return $this->attempt($job, $printer);
    }

    public function reprintJob(StorePrinterPrintJob $job, AdminUser $actor): StorePrinterPrintJob
    {
        $printer = $job->printer;
        if ($printer === null || $printer->status !== 'enabled') {
            throw ValidationException::withMessages(['printer' => ['原小票机不存在或已停用，请先启用后再重打。']]);
        }

        $copy = StorePrinterPrintJob::query()->create([
            'store_id' => $job->store_id,
            'printer_id' => $job->printer_id,
            'campus_id' => $job->campus_id,
            'order_id' => $job->order_id,
            'business_type' => self::BUSINESS_TYPE,
            'business_id' => $job->business_id,
            'source' => 'manual',
            'dedupe_key' => null,
            'content' => $job->content,
            'status' => 'pending',
            'created_by_admin_id' => $actor->id,
        ]);

        return $this->attempt($copy, $printer);
    }

    public function retryFailed(int $limit = 50): int
    {
        $count = 0;
        StorePrinterPrintJob::withoutGlobalScope('campus_context')
            ->where('business_type', self::BUSINESS_TYPE)
            ->where('status', 'failed')
            ->where('attempts', '<', 3)
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->each(function (StorePrinterPrintJob $job) use (&$count): void {
                try {
                    $result = $this->printJob($job, false);
                    if ($result->status === 'printed') {
                        $count++;
                    }
                } catch (Throwable $exception) {
                    Log::warning('门店小票重试失败', [
                        'job' => $job->public_id,
                        'error' => $exception->getMessage(),
                    ]);
                }
            });

        return $count;
    }

    public function printJob(StorePrinterPrintJob $job, bool $throw = true): StorePrinterPrintJob
    {
        $printer = $job->printer;
        if ($printer === null || $printer->status !== 'enabled') {
            $job->forceFill([
                'status' => 'failed',
                'attempts' => $job->attempts + 1,
                'error_message' => '小票机不存在或已停用，暂不能打印。',
            ])->save();
            if ($throw) {
                throw ValidationException::withMessages(['printer' => ['小票机不存在或已停用，暂不能打印。']]);
            }

            return $job->fresh();
        }

        try {
            $this->attempt($job, $printer);

            return $job->fresh();
        } catch (Throwable $exception) {
            if ($throw) {
                throw $exception;
            }

            return $job->fresh();
        }
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function testPrinter(StorePrinter $printer): array
    {
        $result = $this->printers->driver($printer->vendor())->test($printer);
        $printer->forceFill([
            'last_test_at' => now(),
            'last_test_status' => $result['ok'] ? 'success' : 'failed',
            'last_test_message' => mb_substr($result['message'], 0, 290),
        ])->save();

        return $result;
    }

    public function preview(?string $template, int $paperWidth, int $storeId): string
    {
        return $this->renderer->render(
            $template ?: $this->defaultTemplate(),
            $this->sampleVariables($storeId),
            $paperWidth,
        );
    }

    private function attempt(StorePrinterPrintJob $job, StorePrinter $printer): StorePrinterPrintJob
    {
        try {
            $this->printers->driver($printer->vendor())->print($printer, $job->content);
            $job->forceFill([
                'status' => 'printed',
                'attempts' => $job->attempts + 1,
                'error_message' => null,
                'printed_at' => now(),
            ])->save();

            return $job->fresh();
        } catch (Throwable $exception) {
            $job->forceFill([
                'status' => 'failed',
                'attempts' => $job->attempts + 1,
                'error_message' => mb_substr($exception->getMessage(), 0, 480),
            ])->save();

            throw $exception;
        }
    }

    private function selectPrinter(int $storeId, ?int $campusId): ?StorePrinter
    {
        return StorePrinter::withoutGlobalScope('campus_context')
            ->where('store_id', $storeId)
            ->where('status', 'enabled')
            ->when($campusId !== null, fn ($query) => $query->where(function ($inner) use ($campusId): void {
                $inner->whereNull('campus_id')->orWhere('campus_id', $campusId);
            }))
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->first();
    }

    private function renderOrder(StorePrinter $printer, Order $order, int $storeId): string
    {
        $variables = $this->orderVariables($order, $storeId);
        $compiled = $this->templates->compiledForScene('store_order', $variables, $order->campus_id);
        if ($compiled !== null) {
            return $compiled;
        }

        return $this->renderer->render(
            $printer->template ?: $this->defaultTemplate(),
            $variables,
            $printer->paperWidth(),
        );
    }

    /**
     * @return array<string, string>
     */
    private function orderVariables(Order $order, int $storeId): array
    {
        $order->loadMissing(['items.store', 'user']);
        $store = Store::withoutGlobalScope('campus_context')->with('campus')->find($storeId);
        $items = $order->items->where('store_id', $storeId);

        $itemsText = $items->map(function (OrderItem $item): string {
            $name = (string) $item->product_name;
            if ($item->sku_name) {
                $name .= '（'.$item->sku_name.'）';
            }

            return $name.' x'.$item->quantity.' ￥'.number_format(($item->paid_cash_amount ?: ($item->unit_cash_amount * $item->quantity - $item->cash_discount_allocated)) / 100, 2, '.', '');
        })->implode("\n");

        $address = is_array($order->address_snapshot) ? $order->address_snapshot : [];
        $addressText = trim(implode(' ', array_filter([
            (string) ($address['province'] ?? ''),
            (string) ($address['city'] ?? ''),
            (string) ($address['district'] ?? ''),
            (string) ($address['detail'] ?? ''),
        ])));
        $isPickup = $order->store_fulfillment_mode === 'pickup';

        return [
            'order_no' => (string) $order->order_no,
            'store_name' => (string) ($store?->name ?? $items->first()?->store_name ?? '门店'),
            'store_phone' => (string) ($store?->contact_phone ?: $store?->service_phone ?: ''),
            'store_address' => (string) ($store?->address ?? ''),
            'campus_name' => (string) ($store?->campus?->name ?? Campus::query()->whereKey($order->campus_id)->value('name') ?? ''),
            'order_type' => $isPickup ? '到店自提' : '配送到校',
            'buyer_name' => (string) ($order->user?->nickname ?? ''),
            'buyer_phone' => (string) ($order->user?->phone ?? ''),
            'delivery_address' => $isPickup ? (string) ($store?->address ?? '') : $addressText,
            'items_text' => $itemsText,
            'item_count' => (string) $items->sum('quantity'),
            'goods_amount' => number_format($items->sum('paid_cash_amount') / 100, 2, '.', ''),
            'shipping_amount' => number_format(((int) $order->shipping_amount) / 100, 2, '.', ''),
            'package_fee_amount' => number_format((((int) $order->package_fee_amount) + ((int) $order->packing_fee_amount)) / 100, 2, '.', ''),
            'packing_fee_amount' => number_format(((int) $order->packing_fee_amount) / 100, 2, '.', ''),
            'discount_amount' => number_format((((int) $order->cash_discount_amount) + ((int) $order->fee_discount_amount)) / 100, 2, '.', ''),
            'payable_amount' => number_format(((int) $order->payable_cash_amount) / 100, 2, '.', ''),
            'paid_amount' => number_format((((int) $order->paid_wallet_amount) + ((int) $order->paid_external_amount)) / 100, 2, '.', ''),
            'payment_method' => $this->paymentMethodText((string) $order->cash_payment_method),
            'remark' => (string) ($order->remark ?? ''),
            'created_at' => $order->created_at?->format('Y-m-d H:i') ?? '',
            'paid_at' => $order->paid_at?->format('Y-m-d H:i') ?? '',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function sampleVariables(int $storeId): array
    {
        $store = Store::withoutGlobalScope('campus_context')->with('campus')->find($storeId);

        return [
            'order_no' => 'ST20260101120000ABCDEF',
            'store_name' => (string) ($store?->name ?? '示例门店'),
            'store_phone' => (string) ($store?->contact_phone ?: $store?->service_phone ?: '13800001234'),
            'store_address' => (string) ($store?->address ?? '示例校区商业街 1 号'),
            'campus_name' => (string) ($store?->campus?->name ?? '示例校区'),
            'order_type' => '配送到校',
            'buyer_name' => '张同学',
            'buyer_phone' => '13800001234',
            'delivery_address' => '学生公寓 3 号楼 412',
            'items_text' => "示例商品（大杯） x1 ￥9.90\n示例商品（加料） x2 ￥6.00",
            'item_count' => '3',
            'goods_amount' => '15.90',
            'shipping_amount' => '2.00',
            'package_fee_amount' => '1.00',
            'packing_fee_amount' => '0.50',
            'discount_amount' => '1.00',
            'payable_amount' => '18.90',
            'paid_amount' => '18.90',
            'payment_method' => '微信支付',
            'remark' => '少辣，谢谢',
            'created_at' => now()->format('Y-m-d H:i'),
            'paid_at' => now()->format('Y-m-d H:i'),
        ];
    }

    private function paymentMethodText(string $method): string
    {
        return match ($method) {
            'wallet' => '余额支付',
            'wechat' => '微信支付',
            'saobei' => '扫呗支付',
            default => '无需支付',
        };
    }

    /**
     * @return array{eligible: false, reason: string, store_id: null, has_printer: false}
     */
    private function ineligible(string $reason): array
    {
        return [
            'eligible' => false,
            'reason' => $reason,
            'store_id' => null,
            'has_printer' => false,
        ];
    }

    private function reasonText(?string $reason): string
    {
        return match ($reason) {
            'no_store_items' => '该订单没有门店商品，无法打印门店小票。',
            'mixed_items' => '该订单包含非门店商品，暂不支持门店小票。',
            'multi_store' => '该订单包含多个门店商品，暂不支持自动打印。',
            'unpaid' => '订单尚未支付，不能打印小票。',
            'no_printer' => '该门店还没有启用中的小票机，请先配置。',
            default => '当前订单暂不支持打印门店小票。',
        };
    }
}
