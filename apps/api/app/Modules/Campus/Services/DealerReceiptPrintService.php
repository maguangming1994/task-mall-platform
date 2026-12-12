<?php

namespace App\Modules\Campus\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Campus\Models\DealerPrinter;
use App\Modules\Campus\Models\DealerPrinterPrintJob;
use App\Modules\Campus\Models\DealerPurchaseOrder;
use App\Modules\Campus\Models\DealerPurchaseOrderItem;
use App\Modules\ExpressPickup\Printers\PrinterManager;
use App\Modules\ExpressPickup\Services\ReceiptTemplateService;
use App\Modules\ExpressPickup\Support\ReceiptTemplateRenderer;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * 经销商发货小票：平台仓库统一小票机，发货后自动打印拣货/发货小票。
 */
class DealerReceiptPrintService
{
    public const BUSINESS_TYPE = 'dealer_order';

    private const PRINTABLE_STATUSES = ['paid', 'shipped'];

    private const LEVELS = ['province' => '省级', 'city' => '市级', 'district' => '区县级'];

    public function __construct(
        private readonly PrinterManager $printers,
        private readonly ReceiptTemplateRenderer $renderer,
        private readonly ReceiptTemplateService $templates,
    ) {}

    public function defaultTemplate(): string
    {
        return implode("\n", [
            '<C><B>经销商发货单</B></C>',
            '${divider}',
            '经销商：${dealer_name}（${dealer_level}）',
            '账号：${dealer_account}',
            '进货单号：${order_no}',
            '付款时间：${paid_at}',
            '${divider}',
            '收货人：${recipient_name} ${recipient_phone}',
            '地址：${shipping_address}',
            '${divider}',
            '${items_text}',
            '${divider}',
            '件数：${item_count}',
            '<B>进货金额：￥${purchase_amount}</B>',
            '零售合计：￥${retail_amount}',
            '物流公司：${carrier_name}',
            '运单号：${tracking_no}',
            '发货时间：${shipped_at}',
            '转账流水：${payment_reference}',
            '备注：${remark}',
            '${divider}',
            '<C><QR>${order_no}</QR></C>',
        ]);
    }

    /**
     * @return array{eligible: bool, reason: ?string, has_printer: bool}
     */
    public function eligibility(DealerPurchaseOrder $order, ?bool $hasPrinter = null): array
    {
        if (! in_array($order->status, self::PRINTABLE_STATUSES, true)) {
            return ['eligible' => false, 'reason' => 'unpaid', 'has_printer' => false];
        }

        $hasPrinter ??= DealerPrinter::query()->where('status', 'enabled')->exists();
        if (! $hasPrinter) {
            return ['eligible' => false, 'reason' => 'no_printer', 'has_printer' => false];
        }

        return ['eligible' => true, 'reason' => null, 'has_printer' => true];
    }

    public function printOrder(DealerPurchaseOrder $order, string $source = 'auto', ?AdminUser $actor = null): ?DealerPrinterPrintJob
    {
        $eligibility = $this->eligibility($order);
        if (! $eligibility['eligible']) {
            if ($source === 'manual') {
                throw ValidationException::withMessages(['order' => $this->reasonText($eligibility['reason'])]);
            }
            Log::info('经销商小票自动打印跳过', [
                'order' => $order->public_id,
                'reason' => $eligibility['reason'],
            ]);

            return null;
        }

        $printer = $this->selectPrinter();
        if ($printer === null) {
            if ($source === 'manual') {
                throw ValidationException::withMessages(['printer' => ['还没有启用中的经销商小票机，请先配置。']]);
            }
            Log::info('经销商小票自动打印跳过：未配置打印机', ['order' => $order->public_id]);

            return null;
        }

        $dedupeKey = $source === 'auto'
            ? hash('sha256', 'dealer_order:auto:'.$order->public_id.':'.$printer->id)
            : null;
        $job = $dedupeKey === null ? null : DealerPrinterPrintJob::query()->where('dedupe_key', $dedupeKey)->first();
        if ($job !== null && $job->status === 'printed') {
            return $job;
        }

        $content = $job?->content ?? $this->renderOrder($printer, $order);
        if ($job === null) {
            $job = DealerPrinterPrintJob::query()->create([
                'printer_id' => $printer->id,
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

    public function reprintJob(DealerPrinterPrintJob $job, AdminUser $actor): DealerPrinterPrintJob
    {
        $printer = $job->printer;
        if ($printer === null || $printer->status !== 'enabled') {
            throw ValidationException::withMessages(['printer' => ['原小票机不存在或已停用，请先启用后再重打。']]);
        }

        $copy = DealerPrinterPrintJob::query()->create([
            'printer_id' => $job->printer_id,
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
        DealerPrinterPrintJob::query()
            ->where('business_type', self::BUSINESS_TYPE)
            ->where('status', 'failed')
            ->where('attempts', '<', 3)
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->each(function (DealerPrinterPrintJob $job) use (&$count): void {
                try {
                    $result = $this->printJob($job, false);
                    if ($result->status === 'printed') {
                        $count++;
                    }
                } catch (Throwable $exception) {
                    Log::warning('经销商小票重试失败', [
                        'job' => $job->public_id,
                        'error' => $exception->getMessage(),
                    ]);
                }
            });

        return $count;
    }

    public function printJob(DealerPrinterPrintJob $job, bool $throw = true): DealerPrinterPrintJob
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
    public function testPrinter(DealerPrinter $printer): array
    {
        $result = $this->printers->driver($printer->vendor())->test($printer);
        $printer->forceFill([
            'last_test_at' => now(),
            'last_test_status' => $result['ok'] ? 'success' : 'failed',
            'last_test_message' => mb_substr($result['message'], 0, 290),
        ])->save();

        return $result;
    }

    public function preview(?string $template, int $paperWidth): string
    {
        return $this->renderer->render(
            $template ?: $this->defaultTemplate(),
            $this->sampleVariables(),
            $paperWidth,
        );
    }

    private function attempt(DealerPrinterPrintJob $job, DealerPrinter $printer): DealerPrinterPrintJob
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

    private function selectPrinter(): ?DealerPrinter
    {
        return DealerPrinter::query()
            ->where('status', 'enabled')
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->first();
    }

    private function renderOrder(DealerPrinter $printer, DealerPurchaseOrder $order): string
    {
        $variables = $this->orderVariables($order);
        $compiled = $this->templates->compiledForScene('dealer_order', $variables, null, null, (int) $order->dealer_admin_user_id, $printer->vendor());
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
    private function orderVariables(DealerPurchaseOrder $order): array
    {
        $order->loadMissing(['items', 'dealer']);

        $itemsText = $order->items->map(function (DealerPurchaseOrderItem $item): string {
            $name = (string) $item->product_name;
            if ($item->sku_name) {
                $name .= '（'.$item->sku_name.'）';
            }

            return $name.' x'.$item->quantity.' ￥'.number_format($item->purchase_unit_amount / 100, 2, '.', '');
        })->implode("\n");

        return [
            'order_no' => (string) $order->order_no,
            'dealer_name' => (string) ($order->dealer?->display_name ?? ''),
            'dealer_account' => (string) ($order->dealer?->account ?? ''),
            'dealer_level' => self::LEVELS[$order->dealer_level] ?? (string) $order->dealer_level,
            'recipient_name' => (string) $order->recipient_name,
            'recipient_phone' => (string) $order->recipient_phone,
            'shipping_address' => (string) $order->shipping_address,
            'items_text' => $itemsText,
            'item_count' => (string) $order->items->sum('quantity'),
            'retail_amount' => number_format($order->retail_amount / 100, 2, '.', ''),
            'purchase_amount' => number_format($order->purchase_amount / 100, 2, '.', ''),
            'remark' => (string) ($order->remark ?? ''),
            'payment_reference' => (string) ($order->payment_reference ?? ''),
            'paid_at' => $order->paid_at?->format('Y-m-d H:i') ?? '',
            'carrier_name' => (string) ($order->carrier_name ?? ''),
            'tracking_no' => (string) ($order->tracking_no ?? ''),
            'shipped_at' => $order->shipped_at?->format('Y-m-d H:i') ?? '',
            'qrcode' => (string) $order->order_no,
            'divider' => str_repeat('-', 32),
            'blank' => ' ',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function sampleVariables(): array
    {
        return [
            'order_no' => 'DP20260101120000ABCDEF',
            'dealer_name' => '示例经销商',
            'dealer_account' => 'dealer_demo',
            'dealer_level' => '省级',
            'recipient_name' => '李老板',
            'recipient_phone' => '13800001234',
            'shipping_address' => '示例市示例区示例路 1 号仓库',
            'items_text' => "示例商品（大杯） x10 ￥9.90\n示例商品（加料） x20 ￥6.00",
            'item_count' => '30',
            'retail_amount' => '159.00',
            'purchase_amount' => '143.10',
            'remark' => '整箱发货',
            'payment_reference' => 'BANK202601010001',
            'paid_at' => now()->format('Y-m-d H:i'),
            'carrier_name' => '顺丰速运',
            'tracking_no' => 'SF1234567890',
            'shipped_at' => now()->format('Y-m-d H:i'),
            'qrcode' => 'DP20260101120000ABCDEF',
            'divider' => str_repeat('-', 32),
            'blank' => ' ',
        ];
    }

    private function reasonText(?string $reason): string
    {
        return match ($reason) {
            'unpaid' => '只有已付款或已发货的进货单可以打印小票。',
            'no_printer' => '还没有启用中的经销商小票机，请先配置。',
            default => '当前进货单暂不支持打印小票。',
        };
    }
}
